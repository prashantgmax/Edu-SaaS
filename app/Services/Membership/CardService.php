<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MemberMembership;
use App\Models\MembershipCard;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Support\Cards\QrCode;
use App\Support\DateTimeDisplay;
use App\Support\Organization;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * Digital membership card and QR verification (SRS §5.1, §15; roadmap Phase 9).
 *
 *  - Generated only for Approved members; one active card per member.
 *  - The QR points to a public URL with a 256-bit random token — never the
 *    membership number or an id.
 *  - Card and verification read the member's CURRENT data and status, so a
 *    card downloaded earlier stops verifying the moment the member is
 *    suspended, expires, or the card is replaced / revoked.
 *  - Verification shows only the configured allow-list (BD-09).
 *  - No Hindi text in the PDF until C-08 is decided: if any card text cannot
 *    be printed, no PDF is produced (the web card shows everything).
 */
final class CardService
{
    public const ACTIVE = 'active';

    public const SUPERSEDED = 'superseded';

    public const REVOKED = 'revoked';

    public const TOKEN_PATTERN = '[a-f0-9]{64}';

    /** Fields that may ever be shown publicly; the allow-list picks from these. */
    public const PUBLIC_FIELDS = ['name', 'membership_id', 'designation', 'institution', 'status', 'validity'];

    private const PDF_PHOTO_WIDTH = 300;

    public function __construct(private readonly AuditLogger $audit, private readonly PdfRenderer $pdf) {}

    /**
     * Issue the card for a membership period, replacing any earlier one.
     * Runs inside the caller's transaction, which holds the member row lock.
     */
    public function issue(Member $member, MemberMembership $membership, ?User $by, string $action = 'card.generated'): MembershipCard
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('CardService::issue() must run inside a database transaction.');
        }

        if ($member->status !== MembershipStatus::Approved) {
            throw new AdminActionDenied('cards.errors.not_approved');
        }

        MembershipCard::query()
            ->where('member_id', $member->getKey())
            ->where('status', self::ACTIVE)
            ->update(['status' => self::SUPERSEDED, 'updated_at' => now()]);

        $card = (new MembershipCard)->forceFill([
            'member_id' => $member->getKey(),
            'member_membership_id' => $membership->getKey(),
            'verification_token' => bin2hex(random_bytes(32)),
            'status' => self::ACTIVE,
            'valid_until' => $membership->expires_on?->toDateString(),
            'generated_at' => now(),
            'generated_by_user_id' => $by?->getKey(),
        ]);
        $card->save();

        // The token is never audited or logged.
        $this->audit->record('cards', $action, $card, new: [
            'member_id' => $member->getKey(),
            'membership_id' => $member->membership_id,
            'valid_until' => $membership->expires_on?->toDateString(),
        ], actor: $by);

        return $card;
    }

    /**
     * New card with a new token; the old QR stops verifying.
     *
     * @throws AdminActionDenied
     */
    public function regenerate(Member $member, User $by): MembershipCard
    {
        return DB::transaction(function () use ($member, $by): MembershipCard {
            $locked = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $membership = $locked->memberships()->where('status', 'active')->latest('id')->first();

            if ($locked->status !== MembershipStatus::Approved || $membership === null) {
                throw new AdminActionDenied('cards.errors.not_approved');
            }

            return $this->issue($locked, $membership, $by, 'card.regenerated');
        });
    }

    /**
     * @throws AdminActionDenied
     */
    public function revoke(Member $member, string $reason, User $by): void
    {
        DB::transaction(function () use ($member, $reason, $by): void {
            Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $card = self::current($member) ?? throw new AdminActionDenied('cards.errors.no_card');

            $card->forceFill(['status' => self::REVOKED, 'revoked_at' => now(), 'revoke_reason' => $reason])->save();

            $this->audit->record('cards', 'card.revoked', $card,
                old: ['status' => self::ACTIVE], new: ['status' => self::REVOKED, 'member_id' => $member->getKey()],
                reason: $reason, actor: $by);
        });
    }

    public static function current(Member $member): ?MembershipCard
    {
        return MembershipCard::query()
            ->where('member_id', $member->getKey())
            ->where('status', self::ACTIVE)
            ->latest('id')
            ->first();
    }

    /**
     * The card the member may see and download right now, or null.
     */
    public function usable(Member $member): ?MembershipCard
    {
        $card = self::current($member);

        return $card !== null && $member->status === MembershipStatus::Approved && ! self::validityEnded($card) ? $card : null;
    }

    public function verify(string $token): CardVerification
    {
        $card = preg_match('/^'.self::TOKEN_PATTERN.'$/D', $token) === 1
            ? MembershipCard::query()->with(['member.designation'])->where('verification_token', $token)->first()
            : null;

        if ($card === null || $card->member === null) {
            return new CardVerification(CardVerification::UNKNOWN);
        }

        if ($card->status !== self::ACTIVE) {
            return new CardVerification(CardVerification::CARD_WITHDRAWN);
        }

        $result = match (true) {
            $card->member->status !== MembershipStatus::Approved => CardVerification::NOT_VALID,
            self::validityEnded($card) => CardVerification::VALIDITY_ENDED,
            default => CardVerification::VALID,
        };

        return new CardVerification($result, $this->publicFields($card->member, $card));
    }

    public static function verificationUrl(MembershipCard $card): string
    {
        return route('card.verify', ['token' => $card->verification_token]);
    }

    /**
     * The SRS §5.1 card texts (logo, photo and QR are images).
     *
     * @return array{name: string, membership_id: string, designation: string, institution: string, validity: string}
     */
    public function content(Member $member, MembershipCard $card, string $locale): array
    {
        return [
            'name' => (string) $member->full_name,
            'membership_id' => (string) $member->membership_id,
            'designation' => self::designation($member, $locale),
            'institution' => (string) $member->institution_name,
            'validity' => self::validity($card, $locale),
        ];
    }

    /**
     * False when any text on the card is in a script the PDF engine cannot
     * print (C-08): the card must never be issued with parts missing.
     */
    public function pdfAvailable(Member $member, MembershipCard $card): bool
    {
        foreach ([...array_values($this->content($member, $card, 'en')), Organization::name('en')] as $text) {
            if (! PdfText::printable($text)) {
                return false;
            }
        }

        return true;
    }

    public function pdf(Member $member, MembershipCard $card): string
    {
        if (! $this->pdfAvailable($member, $card)) {
            throw new LogicException('The card contains text the PDF engine cannot print (C-08).');
        }

        return $this->pdf->render('pdf.card', $this->pdfData($member, $card));
    }

    /**
     * @return array<string, mixed>
     */
    public function pdfData(Member $member, MembershipCard $card): array
    {
        return [
            'card' => $this->content($member, $card, 'en'),
            'organization' => Organization::name('en'),
            'logo' => Organization::logoDataUri(),
            'photo' => $this->photoDataUri($member),
            'qr' => QrCode::png(self::verificationUrl($card)),
            'url' => self::verificationUrl($card),
        ];
    }

    private static function validityEnded(MembershipCard $card): bool
    {
        return $card->valid_until !== null
            && $card->valid_until->toDateString() < CarbonImmutable::now(DateTimeDisplay::timezone())->toDateString();
    }

    private static function validity(MembershipCard $card, string $locale): string
    {
        return $card->valid_until?->format((string) config('eams.formats.date', 'd-m-Y'))
            ?? __('cards.no_expiry', [], $locale);
    }

    private static function designation(Member $member, string $locale): string
    {
        return $member->designation?->code === 'other' && filled($member->designation_other)
            ? (string) $member->designation_other
            : (string) $member->designation?->localized('name', $locale);
    }

    /**
     * @return array<string, string>
     */
    private function publicFields(Member $member, MembershipCard $card): array
    {
        $values = $this->content($member, $card, app()->getLocale()) + ['status' => $member->status->label()];
        $allowed = array_intersect(self::PUBLIC_FIELDS, (array) config('eams.card.verification_fields', []));

        return array_filter(array_replace(array_fill_keys($allowed, ''), array_intersect_key($values, array_flip($allowed))), 'filled');
    }

    /**
     * A small JPEG of the profile photo for the PDF, or null.
     */
    private function photoDataUri(Member $member): ?string
    {
        $file = $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)?->fileUpload;
        if ($file === null || ! Storage::disk($file->disk)->exists($file->path)) {
            return null;
        }

        $image = @imagecreatefromstring((string) Storage::disk($file->disk)->get($file->path));
        $small = $image === false ? false : imagescale($image, self::PDF_PHOTO_WIDTH);
        if ($small === false) {
            return null;
        }

        ob_start();
        imagejpeg($small, null, 88);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }
}
