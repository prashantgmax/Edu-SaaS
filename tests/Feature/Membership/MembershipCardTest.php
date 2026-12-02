<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipCard;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\Membership\CardService;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\VerificationService;
use App\Support\Cards\QrCode;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 9: card on approval, required contents, not for others, QR,
 * permitted fields only, live status, invalid token, rate limit, Hindi.
 */
class MembershipCardTest extends TestCase
{
    use BuildsApplications, CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin();
    }

    private function submitted(?int $months = 12): Member
    {
        $user = $this->applicant();
        $member = $this->completeDraft($user, MembershipPlan::factory()->free()->create(['validity_months' => $months]));

        return app(MembershipApplicationService::class)->submit($member, $user)->fresh();
    }

    private function approved(?int $months = 12): Member
    {
        $member = $this->submitted($months);
        $service = app(VerificationService::class);
        $service->startVerification($member, $this->admin);
        foreach ([MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF] as $type) {
            $service->reviewDocument($member, $member->currentDocument($type), true, null, $this->admin);
        }
        $service->approve($member, $this->admin);

        return $member->fresh();
    }

    private function card(Member $member): MembershipCard
    {
        return CardService::current($member) ?? $this->fail('No active card.');
    }

    private function token(Member $member): string
    {
        return $this->card($member)->verification_token;
    }

    private function asMember(Member $member): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($member->user->fresh(), 'web');
    }

    private function asAdmin(User $admin): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin');
    }

    private function setStatus(Member $member, MembershipStatus $status): void
    {
        // Suspend / expire actions arrive in Phase 10; only the result matters here.
        $member->forceFill(['status' => $status])->save();
    }

    public function test_card_is_generated_on_approval_with_a_random_token(): void
    {
        $member = $this->approved();
        $card = $this->card($member);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $card->verification_token);
        $this->assertStringNotContainsString(strtolower($member->membership_id), $card->verification_token);
        $this->assertSame($member->memberships()->sole()->id, $card->member_membership_id);
        $this->assertSame($member->memberships()->sole()->expires_on->toDateString(), $card->valid_until->toDateString());
        $this->assertSame($this->admin->id, $card->generated_by_user_id);
        $this->assertNotSame($card->verification_token, $this->token($this->approved()));

        $log = AdminActivityLog::query()->where('action', 'card.generated')->orderBy('id')->firstOrFail();
        $this->assertSame($member->membership_id, $log->new_value['membership_id']);
        foreach (AdminActivityLog::query()->get() as $entry) {
            $this->assertStringNotContainsString($card->verification_token, json_encode($entry->getAttributes()));
        }
        $this->assertArrayNotHasKey('verification_token', $card->toArray());
    }

    public function test_card_shows_all_eight_required_contents(): void
    {
        $member = $this->approved();
        $card = $this->card($member);
        $photo = $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO);

        $this->asMember($member)->get('/member/card')->assertOk()
            ->assertSee(__('cards.logo'))                                                  // 1 logo (placeholder until S-01)
            ->assertSee(route('member.application.documents.file', $photo), false)         // 2 photograph
            ->assertSee('Asha Kumari Verma')                                               // 3 name
            ->assertSee($member->membership_id)                                            // 4 membership number
            ->assertSee('Test designation')                                                // 5 designation
            ->assertSee('Government Higher Secondary School')                              // 6 institution
            ->assertSee($card->valid_until->format('d-m-Y'))                               // 7 validity
            ->assertSee(CardService::verificationUrl($card))                               // 8 QR verification URL
            ->assertSee(QrCode::svg(CardService::verificationUrl($card)), false);
        $this->get(route('member.application.documents.file', $photo))->assertOk();

        // The PDF carries the same eight and is a real PDF.
        $data = app(CardService::class)->pdfData($member, $card);
        $html = view('pdf.card', $data)->render();
        foreach (['Asha Kumari Verma', $member->membership_id, 'Test designation', 'Government Higher Secondary School', $card->valid_until->format('d-m-Y'), CardService::verificationUrl($card), $data['qr'], Organization::shortName()] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringStartsWith('data:image/jpeg;base64,', $data['photo']);

        $pdf = $this->get('/member/card.pdf')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('membership-card-MEM-000001.pdf', (string) $pdf->headers->get('Content-Disposition'));
    }

    public function test_card_is_not_available_to_anyone_who_is_not_currently_approved(): void
    {
        $unapproved = $this->submitted();
        $this->assertNull(CardService::current($unapproved));
        foreach (['/member/card', '/member/card.pdf'] as $path) {
            $this->asMember($unapproved)->get($path)->assertRedirect(route('member.application.show'))->assertSessionHas('error', __('cards.errors.unavailable'));
        }

        $member = $this->approved();
        foreach ([MembershipStatus::Suspended, MembershipStatus::Expired] as $status) {
            $this->setStatus($member, $status);
            $this->asMember($member)->get('/member/card')->assertRedirect(route('member.application.show'));
            $this->get('/member/card.pdf')->assertRedirect(route('member.application.show'));
        }

        $noApplication = $this->applicant();
        $this->app['auth']->forgetGuards();
        $this->actingAs($noApplication, 'web')->get('/member/card')->assertRedirect(route('member.application.show'));
        $this->app['auth']->forgetGuards();
        $this->get('/member/card')->assertRedirect(route('login'));

        $this->expectExceptionObject(new \App\Services\Admin\AdminActionDenied('cards.errors.not_approved'));
        app(CardService::class)->regenerate($unapproved, $this->admin);
    }

    public function test_qr_resolves_to_the_right_member(): void
    {
        $first = $this->approved();
        $second = $this->approved();
        $second->forceFill(['full_name' => 'Second Person'])->save();

        $this->get(CardService::verificationUrl($this->card($first)))->assertOk()
            ->assertSee(__('cards.verify.valid'))->assertSee($first->membership_id)->assertSee('Asha Kumari Verma')->assertDontSee('Second Person');
        $this->get(CardService::verificationUrl($this->card($second)))->assertOk()->assertSee('Second Person')->assertDontSee($first->membership_id);
    }

    public function test_only_permitted_fields_are_shown_and_pages_are_not_indexed(): void
    {
        $member = $this->approved();
        $private = [$member->user->email, $member->user->mobile, 'Ramesh Verma', 'Test Colony', '462001', '15-07-1985', $member->registration_reference, 'Test qualification'];

        $response = $this->get('/verify/'.$this->token($member))->assertOk()
            ->assertSee('Asha Kumari Verma')->assertSee($member->membership_id)->assertSee(MembershipStatus::Approved->label())
            ->assertDontSee('Test designation')->assertDontSee('Government Higher Secondary School')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        foreach ($private as $value) {
            $response->assertDontSee($value);
        }
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));

        // The organization narrows or widens the list — only within the fixed set.
        config(['eams.card.verification_fields' => ['institution', 'email', 'mobile', 'date_of_birth', 'address']]);
        $narrow = $this->get('/verify/'.$this->token($member))->assertOk()->assertSee('Government Higher Secondary School')->assertDontSee('Asha Kumari Verma');
        foreach ($private as $value) {
            $narrow->assertDontSee($value);
        }

        config(['eams.card.verification_fields' => []]);
        $this->get('/verify/'.$this->token($member))->assertOk()->assertSee(__('cards.verify.valid'))->assertDontSee($member->membership_id);
    }

    public function test_verification_shows_the_live_status(): void
    {
        $member = $this->approved();
        $url = '/verify/'.$this->token($member);

        foreach ([MembershipStatus::Suspended, MembershipStatus::Expired] as $status) {
            $this->setStatus($member, $status);
            $this->get($url)->assertOk()->assertSee(__('cards.verify.not_valid'))->assertSee($status->label())->assertDontSee(__('cards.verify.valid'));
        }

        $this->setStatus($member, MembershipStatus::Approved);
        $this->get($url)->assertSee(__('cards.verify.valid'));
    }

    public function test_card_is_valid_through_its_last_day_in_india(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-10 06:00', 'UTC'));
        $member = $this->approved(12); // last valid day 2027-01-09
        $url = '/verify/'.$this->token($member);

        $this->travelTo(CarbonImmutable::parse('2027-01-09 18:29', 'UTC')); // 23:59 on 9 January in India
        $this->get($url)->assertSee(__('cards.verify.valid'));
        $this->asMember($member)->get('/member/card')->assertOk();

        $this->travelTo(CarbonImmutable::parse('2027-01-09 18:31', 'UTC')); // 00:01 on 10 January in India
        $this->get($url)->assertSee(__('cards.verify.validity_ended'))->assertDontSee(__('cards.verify.valid'));
        $this->asMember($member)->get('/member/card')->assertRedirect(route('member.application.show'));

        $lifetime = $this->approved(null);
        $this->travelTo(CarbonImmutable::parse('2090-01-01', 'UTC'));
        $this->get('/verify/'.$this->token($lifetime))->assertSee(__('cards.verify.valid'))->assertSee(__('cards.no_expiry'));
    }

    public function test_invalid_tokens_are_handled_alike_and_numbers_cannot_be_looked_up(): void
    {
        $member = $this->approved();
        $token = $this->token($member);

        foreach ([str_repeat('0', 64), strtoupper($token), substr($token, 0, 63), $token.'0', $token."\n", 'x', $member->membership_id, (string) $member->id, '%25', "' OR 1=1 --"] as $bad) {
            $this->get('/verify/'.rawurlencode($bad))->assertNotFound()
                ->assertSee(__('cards.verify.unknown'))->assertDontSee('Asha Kumari Verma')->assertDontSee($member->membership_id.'<', false);
        }
        $this->get('/verify')->assertNotFound();
    }

    public function test_verification_is_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get('/verify/'.str_repeat('0', 64))->assertNotFound();
        }
        $this->get('/verify/'.str_repeat('0', 64))->assertStatus(429);
        $this->get('/verify/'.$this->token($this->approved()))->assertStatus(429);
    }

    public function test_regenerated_and_revoked_cards_stop_verifying_and_show_nothing(): void
    {
        $member = $this->approved();
        $old = $this->token($member);

        $this->asAdmin($this->admin)->get("/admin/verification/{$member->id}")->assertOk()->assertSee(__('cards.admin.regenerate'))->assertDontSee($old);
        $this->post("/admin/members/{$member->id}/card/regenerate")->assertSessionHas('status', __('cards.admin.regenerated'));
        $new = $this->token($member);
        $this->assertNotSame($old, $new);
        $this->assertSame(1, MembershipCard::query()->where('member_id', $member->id)->where('status', CardService::ACTIVE)->count());

        $this->get("/verify/{$old}")->assertOk()->assertSee(__('cards.verify.card_withdrawn'))->assertDontSee('Asha Kumari Verma')->assertDontSee($member->membership_id);
        $this->get("/verify/{$new}")->assertSee(__('cards.verify.valid'));

        $this->post("/admin/members/{$member->id}/card/revoke", ['revoke_reason' => ''])->assertSessionHasErrors('revoke_reason');
        $this->post("/admin/members/{$member->id}/card/revoke", ['revoke_reason' => 'Reported lost'])->assertSessionHas('status', __('cards.admin.revoked'));
        $this->get("/verify/{$new}")->assertSee(__('cards.verify.card_withdrawn'))->assertDontSee('Asha Kumari Verma');
        $this->asMember($member)->get('/member/card')->assertRedirect(route('member.application.show'));
        $this->asAdmin($this->admin)->post("/admin/members/{$member->id}/card/revoke", ['revoke_reason' => 'again'])->assertSessionHas('error', __('cards.errors.no_card'));

        $this->assertSame('Reported lost', AdminActivityLog::query()->where('action', 'card.revoked')->sole()->reason);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'card.regenerated')->count());
    }

    public function test_officers_and_members_cannot_manage_cards(): void
    {
        $member = $this->approved();
        $token = $this->token($member);

        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->asAdmin($officer)->post("/admin/members/{$member->id}/card/regenerate")->assertForbidden();
            $this->post("/admin/members/{$member->id}/card/revoke", ['revoke_reason' => 'x'])->assertForbidden();
        }
        $this->asMember($member)->post("/admin/members/{$member->id}/card/regenerate")->assertRedirect(route('admin.login'));

        $this->assertSame($token, $this->token($member));
    }

    public function test_card_follows_profile_corrections(): void
    {
        $member = $this->approved();
        $url = '/verify/'.$this->token($member);
        $member->forceFill(['full_name' => 'Asha K. Verma-Singh'])->save();

        $this->get($url)->assertSee('Asha K. Verma-Singh')->assertDontSee('Asha Kumari Verma');
        $this->asMember($member)->get('/member/card')->assertSee('Asha K. Verma-Singh');
    }

    public function test_other_designation_text_is_used(): void
    {
        $member = $this->approved();
        $member->forceFill(['designation_option_id' => $this->options['designation_other']->id, 'designation_other' => 'Guest Lecturer'])->save();

        $this->asMember($member)->get('/member/card')->assertSee('Guest Lecturer');
    }

    public function test_hindi_is_rendered_on_the_web_card_and_never_in_a_pdf(): void
    {
        $member = $this->approved();
        $member->forceFill(['full_name' => 'श्रीमती आशा वर्मा', 'institution_name' => 'राजकीय विद्यालय'])->save();
        $member->user->forceFill(['locale' => 'hi'])->save();
        MasterOption::query()->whereKey($member->designation_option_id)->update(['name_hi' => 'प्राचार्य']);

        $this->asMember($member)->get('/member/card')->assertOk()
            ->assertSee('श्रीमती आशा वर्मा')->assertSee('राजकीय विद्यालय')->assertSee('प्राचार्य')
            ->assertSee('सदस्यता संख्या')->assertSee(Organization::name('hi'))
            ->assertSee(__('cards.pdf_not_available', [], 'hi'))->assertDontSee(route('member.card.pdf'));

        $this->get('/member/card.pdf')->assertRedirect(route('member.card.show'))->assertSessionHas('error', __('cards.pdf_not_available', [], 'hi'));

        try {
            app(CardService::class)->pdf($member->fresh(), $this->card($member));
            $this->fail('A PDF with Hindi text must be refused (C-08).');
        } catch (LogicException $e) {
            $this->assertStringContainsString('C-08', $e->getMessage());
        }

        // A Hindi-speaking member whose card texts are Latin still gets an English PDF.
        $member->forceFill(['full_name' => 'Asha Verma', 'institution_name' => 'Government School'])->save();
        $html = view('pdf.card', app(CardService::class)->pdfData($member->fresh(), $this->card($member)))->render();
        $this->assertDoesNotMatchRegularExpression('/\p{Devanagari}/u', $html);
        $this->get('/member/card.pdf')->assertOk();
    }

    public function test_logo_can_only_come_from_the_public_folder(): void
    {
        foreach (['', '../.env', '../composer.json', 'index.php', 'missing.png', '/etc/passwd'] as $path) {
            config(['eams.organization.logo' => $path]);
            $this->assertNull(Organization::logoUrl(), $path);
            $this->assertNull(Organization::logoDataUri(), $path);
        }

        $file = public_path('test-logo-'.uniqid().'.png');
        imagepng(imagecreatetruecolor(20, 20), $file);
        try {
            config(['eams.organization.logo' => basename($file)]);
            $this->assertStringEndsWith('/'.basename($file), (string) Organization::logoUrl());
            $this->assertStringStartsWith('data:image/png;base64,', (string) Organization::logoDataUri());
        } finally {
            unlink($file);
        }
    }
}
