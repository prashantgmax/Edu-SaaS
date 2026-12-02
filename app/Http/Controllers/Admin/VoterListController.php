<?php

namespace App\Http\Controllers\Admin;

use App\Exports\VoterListExport;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateVoterList;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\FileUpload;
use App\Models\Member;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Voters\AmendVoterListAction;
use App\Services\Voters\ApproveVoterListAction;
use App\Services\Voters\FreezeVoterListAction;
use App\Services\Voters\PublishVoterListAction;
use App\Services\Voters\VoterEligibilityCheck;
use App\Services\Voters\VoterListExportService;
use App\Services\Voters\VoterListService;
use App\Support\Elections\ElectionRules;
use App\Support\Elections\VoterLists;
use App\Support\Elections\VoterRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Voter lists of one election (SRS §10, §14). ElectionPolicy (permission +
 * assignment) via route middleware; every list must belong to the election.
 */
class VoterListController extends Controller
{
    /** step => [action, policy ability] */
    public const STEPS = [
        'approve' => [ApproveVoterListAction::class, 'approveVoters'],
        'publish' => [PublishVoterListAction::class, 'publishVoters'],
        'freeze' => [FreezeVoterListAction::class, 'freezeVoters'],
    ];

    /** Status a version must have for the step. */
    private const NEXT = [
        VoterListVersion::STATUS_DRAFT => 'approve',
        VoterListVersion::STATUS_APPROVED => 'publish',
        VoterListVersion::STATUS_PUBLISHED => 'freeze',
    ];

    public function index(Election $election): View
    {
        $problem = Cache::get(GenerateVoterList::problemKey($election->getKey()));

        return view('admin.voters.index', [
            'election' => $election,
            'versions' => VoterListVersion::query()->where('election_id', $election->getKey())->orderByDesc('version_number')->get(),
            'blockers' => VoterListService::generationBlockers($election),
            'rules' => collect([...VoterRules::REQUIRED, ElectionRules::CANDIDATES_MAY_VOTE])->mapWithKeys(fn (string $key): array => [$key => ['value' => ElectionRules::value($election, $key), 'decided' => ElectionRules::isDecided($election, $key)]])->all(),
            'running' => Cache::has(GenerateVoterList::runningKey($election->getKey())),
            'problem' => is_string($problem) ? $problem : null,
        ]);
    }

    public function generate(Request $request, Election $election, VoterListService $lists): RedirectResponse
    {
        $back = redirect()->route('admin.elections.voters.index', $election);
        $blockers = VoterListService::generationBlockers($election);
        if ($blockers !== []) {
            return $back->with('error', $this->blockerText($blockers[0]));
        }

        if (Member::query()->whereNotNull('membership_id')->count() > (int) config('elections.voter_list.generate_sync_max_members', 2000)) {
            if (! Cache::add(GenerateVoterList::runningKey($election->getKey()), true, 1800)) {
                return $back->with('error', __('voters.errors.already_generating'));
            }
            GenerateVoterList::dispatch($election->getKey(), $request->user()->getKey());

            return $back->with('status', __('voters.generation_queued'));
        }

        try {
            $version = $lists->generate($election, $request->user());
        } catch (AdminActionDenied $e) {
            return $back->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.voters.show', [$election, $version])->with('status', __('voters.generated', ['number' => $version->version_number]));
    }

    public function show(Request $request, Election $election, VoterListVersion $version): View
    {
        $this->assertOwn($election, $version);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'show' => ['nullable', 'string', Rule::in(['eligible', 'excluded', 'flagged'])],
            'reason' => ['nullable', 'string', Rule::in(VoterEligibilityCheck::REASONS)],
        ]);

        $entries = ($filters['show'] ?? null) === 'flagged' ? VoterLists::noLongerApprovedQuery($version)
            : VoterEligibility::query()->where('voter_list_version_id', $version->getKey())
                ->when(filled($filters['show'] ?? null), fn (Builder $q) => $q->where('is_eligible', $filters['show'] === 'eligible'));
        if (filled($filters['reason'] ?? null)) {
            $entries->where('exclusion_reason', $filters['reason']);
        }
        if (filled($filters['q'] ?? null)) {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $entries->where(fn (Builder $b) => $b->where('snapshot_member_name', 'like', $like)->orWhere('snapshot_membership_id', 'like', $like));
        }

        $step = VoterLists::isLatest($version) ? (self::NEXT[$version->status] ?? null) : null;
        /** @var User $user */
        $user = $request->user();

        return view('admin.voters.show', [
            'election' => $election,
            'version' => $version,
            'entries' => $entries->orderBy('snapshot_membership_id')->orderBy('id')->paginate(50)->withQueryString(),
            'filters' => $filters,
            'reasons' => VoterLists::reasonCounts($version),
            'rules' => VoterLists::readableRules((array) $version->rules_snapshot),
            'flagged' => VoterLists::noLongerApproved($version),
            'people' => User::query()->whereIn('id', array_filter([$version->generated_by_user_id, $version->approved_by_user_id, $version->published_by_user_id, $version->frozen_by_user_id]))->pluck('name', 'id'),
            'parent' => $version->parentVersion()->first(),
            'others' => VoterListVersion::query()->where('election_id', $election->getKey())->whereKeyNot($version->getKey())->orderByDesc('version_number')->get(),
            'step' => $step !== null && $user->can(self::STEPS[$step][1], $election) ? $step : null,
            'blockers' => $step === null ? [] : self::STEPS[$step][0]::blockers($version),
            'amendable' => $version->status === VoterListVersion::STATUS_FROZEN && $user->can('amendVoters', $election),
            'amendBlockers' => AmendVoterListAction::blockers($version),
            'pending' => ApprovalRequest::query()->where('subject_type', $version->getMorphClass())->where('subject_id', $version->getKey())
                ->where('status', ApprovalRequest::STATUS_PENDING)->latest('id')->first(),
            'scopes' => VoterListExport::SCOPES,
            'formats' => VoterListExportService::FORMATS,
            'files' => $user->can('exportVoters', $election) ? FileUpload::query()->where('purpose', VoterListExportService::PURPOSE)
                ->where('uploaded_by_user_id', $user->getKey())->where('metadata->voter_list_version_id', $version->getKey())->latest('id')->get() : collect(),
        ]);
    }

    public function compare(Election $election, VoterListVersion $version, VoterListVersion $other): View
    {
        $this->assertOwn($election, $version);
        $this->assertOwn($election, $other);
        // Always from the older to the newer version.
        [$from, $to] = $version->version_number < $other->version_number ? [$version, $other] : [$other, $version];
        $difference = VoterLists::difference($from, $to);

        return view('admin.voters.compare', [
            'election' => $election,
            'from' => $from,
            'to' => $to,
            'added' => $difference['added']->orderBy('snapshot_membership_id')->paginate(50, ['*'], 'added')->withQueryString(),
            'removed' => $difference['removed']->orderBy('snapshot_membership_id')->paginate(50, ['*'], 'removed')->withQueryString(),
        ]);
    }

    /**
     * Ask for approval, publication or freeze: a second person decides.
     */
    public function step(Request $request, Election $election, VoterListVersion $version, string $step, ApprovalService $approvals): RedirectResponse
    {
        $this->assertOwn($election, $version);
        [$action, $ability] = self::STEPS[$step];
        Gate::authorize($ability, $election);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [], ['reason' => __('approvals.reason')]);

        return $this->submit($election, $version, fn () => $approvals->submit($action::KEY, $version, [], $data['reason'], $request->user()));
    }

    /**
     * Ask for an amendment of the frozen list.
     */
    public function amend(Request $request, Election $election, VoterListVersion $version, ApprovalService $approvals): RedirectResponse
    {
        $this->assertOwn($election, $version);
        $data = $request->validate([
            'add' => ['nullable', 'string', 'max:10000'],
            'remove' => ['nullable', 'string', 'max:10000'],
            'reason' => ['required', 'string', 'max:2000'],
        ], [], ['add' => __('voters.amend.add'), 'remove' => __('voters.amend.remove'), 'reason' => __('approvals.reason')]);

        $proposed = ['add' => $this->memberIds('add', $data['add'] ?? null), 'remove' => $this->memberIds('remove', $data['remove'] ?? null)];

        return $this->submit($election, $version, fn () => $approvals->submit(AmendVoterListAction::KEY, $version, $proposed, $data['reason'], $request->user()));
    }

    private function submit(Election $election, VoterListVersion $version, callable $submit): RedirectResponse
    {
        $back = redirect()->route('admin.elections.voters.show', [$election, $version]);

        try {
            $approval = $submit();
        } catch (AdminActionDenied $e) {
            return $back->withInput()->with('error', $e->userMessage());
        }

        return $back->with('status', __($approval === null ? 'voters.done' : 'voters.requested'));
    }

    /**
     * Membership numbers, separated by spaces, commas or lines.
     *
     * @return list<int>
     */
    private function memberIds(string $field, ?string $text): array
    {
        $numbers = array_values(array_unique(array_filter(preg_split('/[\s,;]+/u', (string) $text) ?: [], fn (string $n): bool => $n !== '')));
        if (count($numbers) > AmendVoterListAction::MAX_MEMBERS) {
            throw ValidationException::withMessages([$field => __('voters.errors.too_many', ['max' => AmendVoterListAction::MAX_MEMBERS])]);
        }

        $found = Member::query()->whereIn('membership_id', $numbers)->pluck('id', 'membership_id');
        $unknown = array_values(array_filter($numbers, fn (string $n): bool => ! $found->has($n)));
        if ($unknown !== []) {
            throw ValidationException::withMessages([$field => __('voters.errors.unknown_numbers', ['numbers' => mb_substr(implode(', ', $unknown), 0, 300)])]);
        }

        return array_map('intval', $found->values()->all());
    }

    /**
     * @param  array{key: string, params: array<string, string>}  $blocker
     */
    private function blockerText(array $blocker): string
    {
        return __($blocker['key'], array_map(fn (string $value): string => __($value), $blocker['params']));
    }

    private function assertOwn(Election $election, VoterListVersion $version): void
    {
        abort_unless((int) $version->election_id === $election->getKey(), 404);
    }
}
