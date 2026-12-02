<?php

namespace Tests\Concerns;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Position;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\PublishElectionAction;
use App\Support\Elections\ElectionSchedule;
use Carbon\CarbonImmutable;

/**
 * Elections for tests. All dates are derived from one base day (UTC).
 * Values are test data — real ones are the organization's.
 */
trait BuildsElections
{
    /**
     * @return array<string, CarbonImmutable> field => instant (UTC)
     */
    protected function schedule(string $base = '2027-01-10'): array
    {
        $day = CarbonImmutable::parse($base.' 04:30:00', 'UTC'); // 10:00 in India

        return array_combine(array_keys(ElectionSchedule::FIELDS), array_map(fn (int $days) => $day->addDays($days), [0, 10, 12, 15, 17, 30, 32, 33]));
    }

    protected function draftElection(array $attributes = [], bool $withPosts = true): Election
    {
        $election = Election::factory()->create($attributes + $this->schedule() + [
            'description_en' => 'Test description', 'description_hi' => 'परीक्षण विवरण',
            'rules_en' => 'Test rules', 'rules_hi' => 'परीक्षण नियम',
            'nomination_fee' => '0.00',
        ]);
        if ($withPosts) {
            foreach (['President post' => 'अध्यक्ष पद', 'Secretary post' => 'सचिव पद'] as $en => $hi) {
                ElectionPosition::factory()->create(['election_id' => $election->id, 'position_id' => Position::factory()->create(['name_en' => $en, 'name_hi' => $hi])]);
            }
        }

        return $election->fresh();
    }

    /**
     * Published through the real two-person approval.
     */
    protected function publishedElection(User $maker, User $checker, array $attributes = []): Election
    {
        $election = $this->draftElection($attributes);
        $approvals = app(ApprovalService::class);
        $approvals->approve($approvals->submit(PublishElectionAction::KEY, $election, [], 'Committee decision', $maker), $checker, 'Checked');

        return $election->fresh();
    }

    protected function inStatus(Election $election, ElectionStatus $status): Election
    {
        $election->forceFill(['status' => $status])->save();

        return $election->fresh();
    }

    protected function asAdmin(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->fresh(), 'admin');
    }

    /**
     * Form values in Indian time, as the browser sends them.
     *
     * @return array<string, mixed>
     */
    protected function electionForm(array $overrides = []): array
    {
        $form = [
            'code' => 'NEC-2027', 'name_en' => 'National Election 2027', 'name_hi' => 'राष्ट्रीय चुनाव 2027',
            'election_level_id' => \App\Models\ElectionLevel::query()->where('code', 'national')->value('id'),
            'description_en' => 'About', 'description_hi' => 'विवरण', 'rules_en' => "Rule 1\nRule 2", 'rules_hi' => 'नियम',
        ];
        foreach ($this->schedule() as $field => $instant) {
            $form[$field] = $instant->setTimezone('Asia/Kolkata')->format('Y-m-d\TH:i');
        }

        return array_replace($form, $overrides);
    }
}
