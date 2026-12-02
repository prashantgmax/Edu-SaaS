<?php

namespace Tests\Feature\Nominations;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Models\AdminActivityLog;
use App\Models\CommunicationConsent;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\FileUpload;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\NominationDocument;
use App\Models\NominationStatusHistory;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Nominations\NominationSubmitted;
use App\Services\Elections\ElectionService;
use App\Services\Nominations\InvalidNominationTransition;
use App\Services\Nominations\NominationDenied;
use App\Services\Nominations\NominationService;
use App\Services\Nominations\NominationStatusMachine;
use App\Support\NominationNumber;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 14 (SRS §9): who may nominate, the six fields, automatic
 * details, window, duplicates, Nomination ID, files, XSS, own data only.
 */
class NominationTest extends TestCase
{
    use ApprovesMembers, BuildsApplications, BuildsElections, CreatesAdmins, RefreshDatabase {
        BuildsElections::asAdmin insteadof ApprovesMembers;
    }

    private User $admin;

    private Election $election;

    private ElectionPosition $president;

    private ElectionPosition $secretary;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin();
        $this->travelTo(CarbonImmutable::parse('2027-01-15 06:00:00', 'UTC')); // inside the window
        $this->election = $this->inStatus($this->draftElection(['code' => 'NEC-2027', 'name_en' => 'National 2027']), ElectionStatus::NominationOpen);
        [$this->president, $this->secretary] = $this->election->positions()->orderBy('id')->get()->all();
        $this->member = $this->approvedMember($this->admin);
        Notification::fake();
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return array_replace([
            'election_id' => $this->election->id, 'election_position_id' => $this->president->id,
            'manifesto' => '<p>My <strong>goals</strong></p>', 'candidate_introduction' => "Teacher\nfor 12 years", 'documents' => [$this->identityPdf('certificate.pdf')],
        ], $overrides);
    }

    private function nominate(array $overrides = [], ?Member $as = null): TestResponse
    {
        return $this->asMember($as ?? $this->member)->post('/member/nominations', $this->form($overrides));
    }

    // ---- The form ----------------------------------------------------------------

    public function test_the_form_has_exactly_the_six_srs_fields(): void
    {
        $html = $this->asMember($this->member)->get('/member/nominations/create')->assertOk()->getContent();
        $form = substr($html, strpos($html, 'action="'.route('member.nominations.store').'"'));
        $form = substr($form, 0, strpos($form, '</form>'));
        preg_match_all('/name="([^"]+)"/', $form, $names);

        // The sixth field, the fee, is a payment and not an input.
        $this->assertSame(['_token', 'election_id', 'election_position_id', 'manifesto', 'candidate_introduction', 'documents[]'], array_values(array_unique($names[1])));
        foreach (['Election Name', 'Applying For Post', 'Manifesto', 'Candidate Introduction', 'Supporting Documents', 'Nomination Fee'] as $label) {
            $this->assertStringContainsString($label, $form);
        }
    }

    public function test_the_members_details_are_fetched_and_not_asked(): void
    {
        $this->asMember($this->member)->get('/member/nominations/create')->assertOk()
            ->assertSee('Asha Kumari Verma')->assertSee($this->member->membership_id)->assertSee($this->member->user->mobile)->assertSee($this->member->user->email)
            ->assertSee('House 12, Test Colony')->assertSee('462001')->assertSee('Government Higher Secondary School')->assertSee('Test designation');

        $this->nominate(['snapshot_member_name' => 'Somebody Else', 'snapshot_membership_id' => 'MEM-999999', 'snapshot_mobile' => '+910000000000', 'member_id' => 999, 'status' => 'approved', 'fee_amount' => '1', 'nomination_id' => 'NOM-MINE'])->assertSessionHasNoErrors();
        $nomination = Nomination::query()->sole();
        $this->assertSame([
            'Asha Kumari Verma', $this->member->membership_id, $this->member->user->mobile, $this->member->user->email, "House 12, Test Colony\nTest City\n462001",
            'Government Higher Secondary School', 'Test designation', $this->member->currentDocument('profile_photo')->file_upload_id, $this->member->id, NominationStatus::Submitted,
        ], [
            $nomination->snapshot_member_name, $nomination->snapshot_membership_id, $nomination->snapshot_mobile, $nomination->snapshot_email, $nomination->snapshot_address,
            $nomination->snapshot_institution_name, $nomination->snapshot_designation, $nomination->snapshot_photo_file_upload_id, $nomination->member_id, $nomination->status,
        ]);
        $this->assertNotSame('NOM-MINE', $nomination->nomination_id);

        // Frozen: later profile changes do not reach it.
        $this->member->forceFill(['full_name' => 'New Name', 'institution_name' => 'New School'])->save();
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertSee('Asha Kumari Verma')->assertDontSee('New School');
    }

    public function test_a_free_text_designation_is_copied(): void
    {
        $this->member->forceFill(['designation_option_id' => $this->options['designation_other']->id, 'designation_other' => 'Librarian'])->save();
        $this->nominate();
        $this->assertSame('Librarian', Nomination::query()->sole()->snapshot_designation);
        $this->assertInstanceOf(MasterOption::class, $this->options['designation_other']);
    }

    // ---- Submission --------------------------------------------------------------------

    public function test_an_eligible_member_nominates_without_a_fee(): void
    {
        $response = $this->nominate();
        $nomination = Nomination::query()->sole();
        $response->assertRedirect(route('member.nominations.show', $nomination))->assertSessionHas('status', __('nominations.submitted', ['number' => $nomination->nomination_id]));

        $this->assertSame([NominationStatus::Submitted, $this->election->id, $this->president->id], [$nomination->status, $nomination->election_id, $nomination->election_position_id]);
        $this->assertMatchesRegularExpression('/^NOM-[0-9A-HJKMNP-TV-Z]{10}$/', $nomination->nomination_id);
        $this->assertSame(['<p>My <strong>goals</strong></p>', "Teacher\nfor 12 years", '0.00'], [$nomination->manifesto, $nomination->candidate_introduction, $nomination->fee_amount]);
        $this->assertNotNull($nomination->submitted_at);

        $history = NominationStatusHistory::query()->sole();
        $this->assertSame([null, NominationStatus::Submitted, $this->member->user_id], [$history->from_status, $history->to_status, $history->changed_by_user_id]);
        $log = AdminActivityLog::query()->where('action', 'nomination.submitted')->sole();
        $this->assertSame([$this->election->id, $nomination->nomination_id], [$log->election_id, $log->new_value['nomination_number']]);
        Notification::assertSentToTimes($this->member->user, NominationSubmitted::class, 1);

        $this->get('/member/nominations')->assertOk()->assertSee($nomination->nomination_id)->assertSee('President post');
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertSee('<strong>goals</strong>', false)->assertSee('certificate.pdf')->assertSee(NominationStatus::Submitted->label());
    }

    public function test_every_field_is_required_unless_decided_otherwise(): void
    {
        foreach (['election_id' => '', 'election_position_id' => '', 'manifesto' => '', 'candidate_introduction' => '   ', 'documents' => []] as $field => $empty) {
            $this->nominate([$field => $empty])->assertSessionHasErrors($field);
        }
        foreach (['<p><br></p>', '<script>alert(1)</script>', '&nbsp;'] as $nothing) {
            $this->nominate(['manifesto' => $nothing])->assertSessionHasErrors('manifesto');
        }
        $this->assertSame(0, Nomination::query()->count());

        config(['elections.nomination.required_fields' => []]);
        $this->nominate(['manifesto' => '', 'candidate_introduction' => '', 'documents' => []])->assertSessionHasNoErrors();
        $this->assertSame(1, Nomination::query()->count());
    }

    public function test_limits_are_enforced(): void
    {
        $this->nominate(['manifesto' => '<p>'.str_repeat('x', 10001).'</p>'])->assertSessionHasErrors('manifesto');
        $this->nominate(['candidate_introduction' => str_repeat('x', 2001)])->assertSessionHasErrors('candidate_introduction');
        $this->nominate(['candidate_introduction' => "bell\x07"])->assertSessionHasErrors('candidate_introduction');
        $this->nominate(['documents' => array_map(fn (int $i) => $this->identityPdf("d{$i}.pdf"), range(1, 6))])->assertSessionHasErrors('documents');
        $this->nominate(['documents' => [UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')]])->assertSessionHasErrors('documents.0');
        $this->assertSame(0, Nomination::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('nomination_document'));
    }

    public function test_what_was_typed_is_shown_again_after_an_error_but_cleaned(): void
    {
        $this->asMember($this->member)->from('/member/nominations/create')->followingRedirects()
            ->post('/member/nominations', $this->form(['candidate_introduction' => '', 'manifesto' => '<p>Kept</p><img src=x onerror=alert(1)><script>evil()</script>']))
            ->assertOk()->assertSee('Kept')->assertDontSee('onerror')->assertDontSee('evil()');

        // Values that are not text at all.
        foreach (['manifesto', 'candidate_introduction', 'election_id', 'election_position_id'] as $field) {
            $this->from('/member/nominations/create')->followingRedirects()->post('/member/nominations', $this->form([$field => ['x' => ['y']]]))->assertOk()->assertSee(__('nominations.create'));
        }
        $this->followingRedirects()->from('/member/nominations/create')->post('/member/nominations', $this->form(['documents' => 'text']))->assertOk();
        $this->assertSame(0, Nomination::query()->count());
    }

    public function test_submitting_is_limited_per_member(): void
    {
        foreach (range(1, 10) as $i) {
            $this->nominate(['manifesto' => ''])->assertSessionHasErrors('manifesto');
        }
        $this->nominate()->assertStatus(429);
        $this->assertSame(0, Nomination::query()->count());
    }

    public function test_text_without_the_editor_keeps_its_lines(): void
    {
        $this->nominate(['manifesto' => "Line one & two\nLine < three"]);
        $this->assertSame('Line one &amp; two<br />Line &lt; three', str_replace("\n", '', Nomination::query()->sole()->manifesto));
    }

    public function test_manifesto_scripts_never_reach_the_page(): void
    {
        $this->nominate(['manifesto' => '<p onclick="evil()">Text</p><script>evil()</script><a href="javascript:evil()">link</a>', 'candidate_introduction' => '<script>evil()</script>'])->assertSessionHasNoErrors();
        $nomination = Nomination::query()->sole();
        $this->assertSame('<p>Text</p>link', $nomination->manifesto);

        // Even if something dangerous reached the database another way.
        $nomination->forceFill(['manifesto' => '<p>Text</p><img src=x onerror=evil()><script>evil2()</script>'])->save();
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertDontSee('onerror', false)->assertDontSee('<script>evil', false)->assertSee('&lt;script&gt;evil()', false);
    }

    public function test_the_service_checks_again_whatever_the_caller_sent(): void
    {
        $service = app(NominationService::class);
        $nomination = $service->submit($this->member, $this->election, $this->president, '<p onclick="evil()">Text</p><script>evil()</script>', 'x', [$this->identityPdf()], $this->member->user);
        $this->assertSame('<p>Text</p>', $nomination->fresh()->manifesto);

        // Money for a nomination that does not wait for money changes nothing.
        foreach ([NominationStatus::Submitted, NominationStatus::UnderReview, NominationStatus::Approved, NominationStatus::Rejected, NominationStatus::Withdrawn] as $status) {
            $nomination->forceFill(['status' => $status])->save();
            $this->assertSame('nomination_not_waiting', $service->confirmPayment($nomination, true));
            $this->assertSame($status, $nomination->fresh()->status);
        }
    }

    // ---- Who, when, what ------------------------------------------------------------------

    public function test_only_approved_members_can_nominate(): void
    {
        foreach ([MembershipStatus::PendingVerification, MembershipStatus::Suspended, MembershipStatus::Expired, MembershipStatus::Rejected, MembershipStatus::Submitted] as $status) {
            $this->member->forceFill(['status' => $status])->save();
            $this->asMember($this->member)->get('/member/nominations/create')->assertRedirect(route('member.nominations.index'))->assertSessionHas('error', __('nominations.errors.none_available'));
            $this->nominate()->assertSessionHas('error', __('nominations.errors.not_eligible'));
            $this->get('/member/nominations')->assertOk()->assertDontSee(route('member.nominations.create'));
        }

        $this->app['auth']->forgetGuards();
        $newcomer = $this->applicant();
        $this->actingAs($newcomer, 'web')->get('/member/nominations/create')->assertRedirect(route('member.nominations.index'));
        $this->post('/member/nominations', $this->form())->assertSessionHas('error', __('nominations.errors.not_eligible'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'web')->post('/member/nominations', $this->form())->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();
        $this->post('/member/nominations', $this->form())->assertRedirect(route('login'));

        $this->assertSame(0, Nomination::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('nomination_document'), 'No file is kept for a refused nomination.');
    }

    public function test_only_inside_the_nomination_window_by_server_time(): void
    {
        foreach ([$this->election->nomination_starts_at->subSecond(), $this->election->nomination_ends_at, $this->election->nomination_ends_at->addDay()] as $at) {
            $this->travelTo($at);
            $this->nominate()->assertSessionHas('error', __('nominations.errors.not_open'));
        }
        $this->assertSame(0, Nomination::query()->count());

        $this->travelTo($this->election->nomination_ends_at->subSecond());
        $this->nominate()->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(1, Nomination::query()->count());
    }

    public function test_the_status_matters_as_well_as_the_time(): void
    {
        foreach (ElectionStatus::cases() as $status) {
            if (in_array($status, [ElectionStatus::Published, ElectionStatus::NominationOpen], true)) {
                continue;
            }
            $this->inStatus($this->election, $status);
            $this->withoutMiddleware(ThrottleRequests::class)->nominate()->assertSessionHas('error', __('nominations.errors.not_open'));
        }
        // Published and inside the window: the scheduler is only late.
        $this->inStatus($this->election, ElectionStatus::Published);
        $this->nominate()->assertSessionHas('status');
    }

    public function test_only_eligible_elections_and_posts_are_shown(): void
    {
        $closed = $this->inStatus($this->draftElection(['name_en' => 'Closed election']), ElectionStatus::NominationClosed);
        $this->draftElection(['name_en' => 'Draft election']);
        $this->secretary->load('position')->position->forceFill(['is_active' => false])->save();

        $this->asMember($this->member)->get('/member/nominations/create')->assertOk()
            ->assertSee('National 2027')->assertSee('President post')->assertDontSee('Closed election')->assertDontSee('Draft election')->assertDontSee('Secretary post');

        $this->nominate(['election_position_id' => $this->secretary->id])->assertSessionHas('error', __('nominations.errors.post_unavailable'));
        $this->nominate(['election_id' => $closed->id, 'election_position_id' => $closed->positions()->first()->id])->assertSessionHas('error', __('nominations.errors.not_open'));
        // A post of another election.
        $this->nominate(['election_position_id' => $closed->positions()->first()->id])->assertSessionHasErrors('election_position_id');
        $this->nominate(['election_id' => $closed->id])->assertSessionHasErrors('election_position_id');
        $this->nominate(['election_id' => 99999, 'election_position_id' => 99999])->assertSessionHasErrors('election_position_id');
        $this->assertSame(0, Nomination::query()->count());
    }

    public function test_the_eligibility_text_is_shown_to_applicants(): void
    {
        $service = app(ElectionService::class);
        $service->setRule($this->inStatus($this->election, ElectionStatus::Draft), 'candidate_eligibility', ['en' => 'General criteria', 'hi' => null], null, $this->admin);
        $service->setRule($this->election->fresh(), 'candidate_eligibility', ['en' => 'President criteria', 'hi' => null], $this->president, $this->admin);
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $this->asMember($this->member)->get('/member/nominations/create')->assertOk()->assertSee('General criteria')->assertSee('President criteria');
    }

    // ---- Duplicates and several posts ---------------------------------------------------------

    public function test_the_same_post_is_refused_twice_whatever_happened_to_the_first(): void
    {
        $this->nominate();
        $this->nominate()->assertSessionHas('error', __('nominations.errors.duplicate'));
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (NominationStatus::cases() as $status) {
            Nomination::query()->sole()->forceFill(['status' => $status])->save();
            $this->nominate()->assertSessionHas('error', __('nominations.errors.duplicate'));
        }
        $this->assertSame(1, Nomination::query()->count());
        $this->assertCount(1, Storage::disk('private')->allFiles('nomination_document'));
    }

    public function test_one_post_per_election_unless_the_rule_allows_more(): void
    {
        $this->nominate();
        $this->nominate(['election_position_id' => $this->secretary->id])->assertSessionHas('error', __('nominations.errors.one_post'));
        $this->get('/member/nominations/create')->assertRedirect(route('member.nominations.index'));

        // A rejected or withdrawn nomination no longer counts.
        foreach ([NominationStatus::Rejected, NominationStatus::Withdrawn] as $ended) {
            Nomination::query()->where('election_position_id', $this->president->id)->sole()->forceFill(['status' => $ended])->save();
            $this->get('/member/nominations/create')->assertOk()->assertSee('Secretary post')->assertDontSee('President post');
        }
        Nomination::query()->sole()->forceFill(['status' => NominationStatus::Submitted])->save();

        // BD-14: allowed by the election's rule.
        \App\Models\ElectionRule::query()->getQuery()->insert(['election_id' => $this->election->id, 'rule_key' => 'allow_multiple_posts', 'value' => 'true', 'created_at' => now(), 'updated_at' => now()]);
        $this->nominate(['election_position_id' => $this->secretary->id])->assertSessionHas('status');
        $this->assertSame(2, Nomination::query()->count());

        // Another election is another matter.
        \App\Models\ElectionRule::query()->delete();
        $second = $this->inStatus($this->draftElection(), ElectionStatus::NominationOpen);
        $this->nominate(['election_id' => $second->id, 'election_position_id' => $second->positions()->first()->id])->assertSessionHas('status');
    }

    public function test_a_double_click_that_passes_every_check_is_stopped_by_the_database(): void
    {
        $service = app(NominationService::class);
        $submit = fn () => $service->submit($this->member->fresh(), $this->election, $this->president->fresh(), '<p>x</p>', 'x', [$this->identityPdf()], $this->member->user);
        $submit();

        // The check finds nothing (as in a race); the unique key decides.
        Nomination::addGlobalScope('race', fn ($query) => $query->whereRaw('1 = 0'));
        try {
            $submit();
            $this->fail('Must be refused.');
        } catch (NominationDenied $e) {
            $this->assertSame('nominations.errors.duplicate', $e->messageKey);
        } finally {
            $scopes = Nomination::getAllGlobalScopes();
            unset($scopes[Nomination::class]['race']);
            Nomination::setAllGlobalScopes($scopes);
        }
        $this->assertSame(1, Nomination::query()->count());
        $this->assertCount(1, Storage::disk('private')->allFiles('nomination_document'));
        $this->assertSame(1, FileUpload::query()->where('purpose', 'nomination_document')->count());
    }

    public function test_nobody_nominates_for_somebody_else(): void
    {
        $this->expectExceptionObject(new NominationDenied('nominations.errors.not_yours'));
        app(NominationService::class)->submit($this->member, $this->election, $this->president, '<p>x</p>', 'x', [], $this->applicant());
    }

    // ---- Documents ------------------------------------------------------------------------------

    public function test_documents_are_private_checked_by_content_and_in_order(): void
    {
        $this->nominate(['documents' => [$this->identityPdf('first.pdf'), $this->photo('second.jpg'), $this->identityPdf('third.pdf')]])->assertSessionHasNoErrors();
        $documents = NominationDocument::query()->with('fileUpload')->orderBy('sort_order')->get();
        $this->assertSame(['first.pdf', 'second.jpg', 'third.pdf'], $documents->map(fn ($d) => $d->fileUpload->original_name)->all());
        foreach ($documents as $document) {
            $this->assertSame('private', $document->fileUpload->disk);
            Storage::disk('private')->assertExists($document->fileUpload->path);
            $this->get(route('member.nominations.documents.show', [$document->nomination_id, $document->id]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_disguised_files_are_refused_and_nothing_is_left_behind(): void
    {
        foreach ([
            UploadedFile::fake()->createWithContent('evil.pdf', '<?php system($_GET["c"]);'), UploadedFile::fake()->createWithContent('page.pdf', '<html><script>alert(1)</script></html>'),
            UploadedFile::fake()->createWithContent('run.exe', 'MZ'), UploadedFile::fake()->createWithContent('image.svg', '<svg onload="alert(1)"/>'), UploadedFile::fake()->createWithContent('sheet.xlsx', 'PK'),
        ] as $bad) {
            $this->nominate(['documents' => [$this->identityPdf('good.pdf'), $bad]])->assertSessionHasErrors();
        }
        $this->assertSame(0, Nomination::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('nomination_document'));
        $this->assertSame(0, FileUpload::query()->where('purpose', 'nomination_document')->count());
    }

    // ---- Own data only -----------------------------------------------------------------------------

    public function test_other_members_nominations_do_not_exist(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        $document = NominationDocument::query()->sole();
        $other = $this->approvedMember($this->admin);

        foreach ([$other->user, $this->applicant()] as $user) {
            $this->app['auth']->forgetGuards();
            foreach (["/member/nominations/{$nomination->id}", "/member/nominations/{$nomination->id}/photo", "/member/nominations/{$nomination->id}/documents/{$document->id}"] as $path) {
                $this->actingAs($user->fresh(), 'web')->get($path)->assertNotFound();
            }
            $this->post("/member/nominations/{$nomination->id}/pay")->assertNotFound();
            $this->get('/member/nominations')->assertOk()->assertDontSee($nomination->nomination_id);
        }

        // A document of another nomination through one's own.
        $this->nominate([], $other);
        $own = Nomination::query()->where('member_id', $other->id)->sole();
        $this->get("/member/nominations/{$own->id}/documents/{$document->id}")->assertNotFound();
        $this->get("/member/nominations/{$own->id}/photo")->assertOk();
    }

    public function test_nothing_can_be_edited_after_submission(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        foreach (['put', 'patch', 'delete'] as $method) {
            $this->{$method}("/member/nominations/{$nomination->id}", ['manifesto' => 'Changed'])->assertStatus(405);
        }
        $this->assertSame('<p>My <strong>goals</strong></p>', $nomination->fresh()->manifesto);
    }

    // ---- Nomination ID, status, notification -------------------------------------------------------

    public function test_nomination_ids_are_unique_random_and_configurable(): void
    {
        $numbers = array_map(fn () => NominationNumber::generate(), range(1, 500));
        $this->assertCount(500, array_unique($numbers));
        config(['elections.nomination.id_prefix' => 'abc', 'elections.nomination.id_random_length' => 3]);
        $this->assertMatchesRegularExpression('/^ABC-[0-9A-Z]{8}$/', NominationNumber::generate(), 'Never shorter than 8 random characters.');
    }

    public function test_statuses_change_only_along_the_rules(): void
    {
        $machine = app(NominationStatusMachine::class);
        $moves = 0;
        foreach (NominationStatus::cases() as $from) {
            foreach (NominationStatus::cases() as $to) {
                $nomination = Nomination::factory()->create(['status' => $from]);
                try {
                    $machine->transition($nomination, $to, $this->admin);
                    $this->assertContains("{$from->value} {$to->value}", [
                        'payment_pending submitted', 'submitted under_review', 'under_review approved', 'under_review rejected',
                        'payment_pending withdrawn', 'submitted withdrawn', 'under_review withdrawn', 'approved withdrawn',
                    ]);
                    $moves++;
                } catch (InvalidNominationTransition) {
                    $this->assertSame($from, $nomination->fresh()->status);
                }
            }
            if (! in_array($from, [NominationStatus::Submitted, NominationStatus::PaymentPending], true)) {
                try {
                    $machine->create(new Nomination, $from, $this->admin);
                    $this->fail("A new nomination cannot be {$from->value}.");
                } catch (InvalidNominationTransition) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->assertSame(8, $moves);
    }

    public function test_notification_channels_and_language(): void
    {
        $this->nominate();
        $notification = new NominationSubmitted(Nomination::query()->sole());
        $user = $this->member->user;
        $this->assertSame(['mail'], $notification->via($user));

        (new CommunicationConsent)->forceFill(['user_id' => $user->id, 'channel' => 'whatsapp', 'status' => CommunicationConsent::OPTED_IN, 'source' => 'test', 'consented_at' => now()])->save();
        config(['elections.nomination.submitted_whatsapp_template' => 'nomination_submitted']);
        $this->assertSame(['mail'], $notification->via($user), 'The test driver does not deliver real messages.');
        $driver = \Mockery::mock(\App\Notifications\WhatsApp\WhatsAppDriver::class);
        $driver->shouldReceive('deliversRealMessages')->andReturn(true);
        $manager = \Mockery::mock(\App\Notifications\WhatsApp\WhatsAppManager::class);
        $manager->shouldReceive('driver')->andReturn($driver);
        $this->app->instance(\App\Notifications\WhatsApp\WhatsAppManager::class, $manager);
        $this->assertSame(['mail', WhatsAppChannel::class], $notification->via($user));
        $this->assertSame(['mail'], $notification->via($this->applicant()), 'No consent, no WhatsApp.');

        $mail = $notification->toMail($user);
        $this->assertStringContainsString(Nomination::query()->sole()->nomination_id, implode(' ', $mail->introLines));
        app()->setLocale('hi');
        $this->assertStringContainsString('अध्यक्ष पद', implode(' ', (new NominationSubmitted(Nomination::query()->sole()))->toMail($user)->introLines));
    }

    public function test_screens_in_hindi(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        $second = $this->inStatus($this->draftElection(['name_hi' => 'दूसरा चुनाव']), ElectionStatus::NominationOpen);
        $this->member->user->forceFill(['locale' => 'hi'])->save();
        foreach (['/member/nominations', '/member/nominations/create', "/member/nominations/{$nomination->id}"] as $path) {
            $this->asMember($this->member->fresh())->get($path)->assertOk()->assertDontSee('nominations.fields')->assertDontSee('nominations.details')->assertSee(__('member.menu.nominations', [], 'hi'));
        }
        $this->get('/member/elections')->assertOk()->assertSee(__('nominations.apply', [], 'hi'))->assertSee('दूसरा चुनाव');

        // No "apply" where this member cannot apply (any more).
        $this->nominate(['election_id' => $second->id, 'election_position_id' => $second->positions()->first()->id])->assertSessionHas('status');
        $this->get('/member/elections')->assertOk()->assertSee('दूसरा चुनाव')->assertDontSee(__('nominations.apply', [], 'hi'));
    }
}
