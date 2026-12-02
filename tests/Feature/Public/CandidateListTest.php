<?php

namespace Tests\Feature\Public;

use App\Enums\ElectionStatus;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\User;
use App\Services\Files\PrivateFileStore;
use App\Support\Elections\CandidateList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsNominations;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 15 (SRS §9.3, §15): the public candidate list shows published
 * candidates and only permitted information (BD-09).
 */
class CandidateListTest extends TestCase
{
    use BuildsElections, BuildsNominations, CreatesAdmins, RefreshDatabase;

    private Election $election;

    private ElectionPosition $president;

    private User $maker;

    private User $checker;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $admin = $this->superAdmin();
        $this->election = $this->inStatus($this->draftElection(['code' => 'NEC-2027', 'name_en' => 'National 2027', 'name_hi' => 'राष्ट्रीय 2027']), ElectionStatus::Scrutiny);
        $this->president = $this->election->positions()->orderBy('id')->first();
        $this->maker = $this->officerOf($this->election, $admin);
        $this->checker = $this->officerOf($this->election, $admin);
        $this->travelTo($this->election->scrutiny_at);
    }

    private function candidate(string $name, array $attributes = []): Candidate
    {
        return $this->approvedCandidate($this->president, $name, $this->maker, $attributes);
    }

    private function publish(): void
    {
        $this->election = $this->readyForFinalList($this->election, $this->maker);
        $this->election = $this->publishFinalList($this->election, $this->maker, $this->checker);
    }

    private function photoFor(Candidate $candidate): void
    {
        $upload = app(PrivateFileStore::class)->store(UploadedFile::fake()->image('me.jpg', 300, 400), 'profile_photo', null, ['image/jpeg'], []);
        $candidate->nomination->forceFill(['snapshot_photo_file_upload_id' => $upload->id])->save();
    }

    public function test_nothing_is_public_before_the_final_list_is_published(): void
    {
        $this->candidate('Asha Verma');
        foreach (ElectionStatus::cases() as $status) {
            $this->inStatus($this->election, $status);
            $published = $status->reached(ElectionStatus::FinalCandidatesPublished);
            $response = $this->get('/candidates/NEC-2027');
            $published ? $response->assertOk() : $response->assertNotFound();
            $index = $this->get('/candidates')->assertOk();
            $published ? $index->assertSee('National 2027') : $index->assertDontSee('National 2027');
            // Never published as a candidate, so never shown either.
            $response->assertDontSee('Asha Verma');
        }
        $this->get('/candidates/UNKNOWN')->assertNotFound();
        $this->inStatus($this->election, ElectionStatus::Scrutiny);
        $this->get('/elections/NEC-2027')->assertOk()->assertDontSee(route('candidates.show', 'NEC-2027'));

        $this->publish();
        $this->get('/candidates/NEC-2027')->assertOk()->assertSee('Asha Verma')->assertSee('President post')->assertSee(__('candidates.public.none'));
        $this->get('/elections/NEC-2027')->assertOk()->assertSee(route('candidates.show', 'NEC-2027'));
        $this->get('/')->assertOk()->assertSee(route('candidates.index'));
    }

    public function test_only_permitted_information_is_shown(): void
    {
        $candidate = $this->candidate('Asha Verma', ['manifesto' => '<p>My manifesto</p>']);
        $this->photoFor($candidate);
        $this->documentFor($candidate->nomination);
        $this->publish();
        $shown = fn () => $this->get('/candidates/NEC-2027')->assertOk();

        $optional = ['membership_id' => $candidate->nomination->snapshot_membership_id, 'designation' => 'Lecturer', 'institution' => 'Test School', 'introduction' => 'About the candidate', 'manifesto' => 'My manifesto',
            'photo' => route('candidates.photo', ['NEC-2027', $candidate->id])];
        $never = ['+919000012345', 'private@example.test', 'Private address 7', 'certificate.pdf', $candidate->nomination->nomination_id, $candidate->member->user->email, $candidate->member->registration_reference];

        // Default: name and membership number.
        $this->assertSame(['name', 'membership_id'], CandidateList::publicFields());
        $response = $shown()->assertSee('Asha Verma')->assertSee($optional['membership_id']);
        foreach (['designation', 'institution', 'introduction', 'manifesto', 'photo'] as $field) {
            $response->assertDontSee($optional[$field]);
        }

        foreach ($optional as $field => $text) {
            config(['elections.public_candidate_fields' => [$field]]);
            $response = $shown()->assertSee('Asha Verma')->assertSee($text);
            foreach (array_diff_key($optional, [$field => true]) as $other) {
                $response->assertDontSee($other);
            }
        }

        // Nothing outside the fixed set can be switched on.
        config(['elections.public_candidate_fields' => ['name', 'mobile', 'email', 'address', 'documents', 'snapshot_mobile', 'nomination_id', '*', ...array_keys($optional)]]);
        $this->assertSame(CandidateList::FIELDS, CandidateList::publicFields());
        $response = $shown();
        foreach ($never as $secret) {
            $this->assertNotSame('', (string) $secret);
            $response->assertDontSee((string) $secret);
        }
        config(['elections.public_candidate_fields' => []]);
        $shown()->assertSee('Asha Verma')->assertDontSee($optional['membership_id']);
    }

    public function test_photos_only_if_permitted_and_only_of_published_candidates(): void
    {
        $asha = $this->candidate('Asha');
        $bina = $this->candidate('Bina');
        $gone = $this->candidate('Gone');
        foreach ([$asha, $gone] as $candidate) {
            $this->photoFor($candidate);
        }
        $url = fn (Candidate $c, string $code = 'NEC-2027'): string => "/candidates/{$code}/{$c->id}/photo";
        config(['elections.public_candidate_fields' => ['photo']]);
        $this->get($url($asha))->assertNotFound();
        app(\App\Services\Nominations\NominationService::class)->withdraw($gone->nomination, null, $gone->member->user);
        $this->publish();

        $this->get($url($asha))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($url($bina))->assertNotFound();
        $this->get($url($gone))->assertNotFound();
        $this->inStatus($this->draftElection(['code' => 'OTHER-1']), ElectionStatus::FinalCandidatesPublished);
        $this->get($url($asha, 'OTHER-1'))->assertNotFound();
        config(['elections.public_candidate_fields' => ['name']]);
        $this->get($url($asha))->assertNotFound();
    }

    public function test_texts_are_safe(): void
    {
        config(['elections.public_candidate_fields' => CandidateList::FIELDS]);
        $this->candidate('<b>Asha</b>', ['manifesto' => '<p>Goals</p><script>evil()</script><img src=x onerror=evil()>', 'candidate_introduction' => '<script>evil2()</script>', 'snapshot_institution_name' => '<i>School</i>']);
        $this->publish();
        $this->get('/candidates/NEC-2027')->assertOk()->assertSee('<p>Goals</p>', false)->assertDontSee('evil()', false)
            ->assertSee('&lt;script&gt;evil2()', false)->assertSee('&lt;b&gt;Asha&lt;/b&gt;', false)->assertSee('&lt;i&gt;School', false);
    }

    public function test_order_language_and_member_link(): void
    {
        foreach (['Zeba', 'Asha', 'Meera'] as $name) {
            $this->candidate($name);
        }
        $this->publish();
        $this->get('/candidates/NEC-2027')->assertOk()->assertSeeInOrder(['Asha', 'Meera', 'Zeba']);
        // The order is the ballot's, whatever it is.
        foreach (\App\Models\BallotOption::query()->orderBy('display_order')->get() as $i => $option) {
            \Illuminate\Support\Facades\DB::table('ballot_options')->where('id', $option->id)->update(['display_order' => 100 - $i]);
        }
        $this->get('/candidates/NEC-2027')->assertOk()->assertSeeInOrder(['Zeba', 'Meera', 'Asha']);

        $member = \App\Models\Member::factory()->approved()->create();
        $member->user->forceFill(['locale' => 'hi'])->save();
        $this->actingAs($member->user->fresh(), 'web')->get('/member/elections')->assertOk()->assertSee(route('candidates.show', 'NEC-2027'))->assertSee(__('candidates.public.title', [], 'hi'));
        $this->withSession(['locale' => 'hi'])->get('/candidates/NEC-2027')->assertOk()->assertSee('राष्ट्रीय 2027')->assertSee('अध्यक्ष पद')->assertDontSee('candidates.public');
    }
}
