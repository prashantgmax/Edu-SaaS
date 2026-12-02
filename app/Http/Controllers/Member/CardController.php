<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipCard;
use App\Models\User;
use App\Services\Membership\CardService;
use App\Services\Membership\MembershipApplicationService;
use App\Support\Cards\QrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The member's own digital card (SRS §5.1, §6 "Download ID Card").
 */
class CardController extends Controller
{
    public function __construct(private readonly CardService $cards) {}

    public function show(Request $request): View|RedirectResponse
    {
        [$member, $card] = $this->ownCard($request);
        if ($member === null || $card === null) {
            return redirect()->route('member.application.show')->with('error', __('cards.errors.unavailable'));
        }

        return view('member.card.show', [
            'content' => $this->cards->content($member, $card, app()->getLocale()),
            'photo' => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO),
            'qr' => QrCode::svg(CardService::verificationUrl($card)),
            'url' => CardService::verificationUrl($card),
            'pdfAvailable' => $this->cards->pdfAvailable($member, $card),
        ]);
    }

    public function pdf(Request $request): Response|RedirectResponse
    {
        [$member, $card] = $this->ownCard($request);
        if ($member === null || $card === null) {
            return redirect()->route('member.application.show')->with('error', __('cards.errors.unavailable'));
        }
        if (! $this->cards->pdfAvailable($member, $card)) {
            return redirect()->route('member.card.show')->with('error', __('cards.pdf_not_available'));
        }

        return response($this->cards->pdf($member, $card), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="membership-card-'.preg_replace('/[^A-Za-z0-9-]/', '', (string) $member->membership_id).'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * @return array{0: ?Member, 1: ?MembershipCard}
     */
    private function ownCard(Request $request): array
    {
        /** @var User $user */
        $user = $request->user('web');
        $member = MembershipApplicationService::forUser($user);

        return [$member, $member === null ? null : $this->cards->usable($member)];
    }
}
