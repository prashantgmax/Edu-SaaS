<?php

namespace App\Support\Elections;

use App\Enums\MembershipStatus;
use App\Models\Election;
use App\Models\Member;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Approvals\Fingerprint;
use App\Support\DateTimeDisplay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Questions about voter list versions. VOTER SIDE ONLY: nothing here knows
 * the ballot box.
 */
final class VoterLists
{
    /** Versions a member's own entry is shown from (BD-21). */
    private const VISIBLE = [VoterListVersion::STATUS_PUBLISHED, VoterListVersion::STATUS_FROZEN];

    public static function isLatest(VoterListVersion $version): bool
    {
        return ! VoterListVersion::query()->where('election_id', $version->election_id)->where('version_number', '>', $version->version_number)->exists();
    }

    /**
     * The rules decided now are the ones the list was made with.
     */
    public static function rulesUnchanged(VoterListVersion $version, Election $election): bool
    {
        return VoterRules::missing($election) === []
            && hash_equals(Fingerprint::of((array) $version->rules_snapshot), Fingerprint::of(VoterRules::of($election)->toArray()));
    }

    /**
     * @return array<string, int> exclusion reason => entries
     */
    public static function reasonCounts(VoterListVersion $version): array
    {
        return VoterEligibility::query()->where('voter_list_version_id', $version->getKey())->where('is_eligible', false)
            ->selectRaw('exclusion_reason, count(*) as total')->groupBy('exclusion_reason')->orderBy('exclusion_reason')
            ->toBase()->get()->mapWithKeys(fn ($row): array => [(string) $row->exclusion_reason => (int) $row->total])->all();
    }

    /**
     * Listed as eligible, but the membership is not Approved any more (BD-63:
     * shown, not removed).
     */
    public static function noLongerApproved(VoterListVersion $version): int
    {
        return self::noLongerApprovedQuery($version)->count();
    }

    /**
     * @return Builder<VoterEligibility>
     */
    public static function noLongerApprovedQuery(VoterListVersion $version): Builder
    {
        return VoterEligibility::query()->where('voter_list_version_id', $version->getKey())->where('is_eligible', true)
            ->whereIn('member_id', Member::query()->where('status', '!=', MembershipStatus::Approved)->select('id'));
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, string> name => value
     */
    public static function readableRules(array $rules): array
    {
        $readable = [];
        foreach ([...VoterRules::REQUIRED, ElectionRules::CANDIDATES_MAY_VOTE] as $key) {
            if (! array_key_exists($key, $rules)) {
                continue;
            }
            $readable[__('elections.rules.'.$key)] = match (ElectionRules::CATALOG[$key]['type']) {
                'bool' => __($rules[$key] ? 'elections.rules.yes' : 'elections.rules.no'),
                'choice' => ElectionRules::optionLabel($key, (string) $rules[$key]),
                'datetime' => DateTimeDisplay::format(CarbonImmutable::parse((string) $rules[$key])),
                default => (string) $rules[$key],
            };
        }

        return $readable;
    }

    /**
     * @return array<string, mixed>
     */
    public static function headline(VoterListVersion $version): array
    {
        return ['version' => $version->version_number, 'eligible' => $version->eligible_count, 'excluded' => $version->excluded_count, 'content_hash' => $version->content_hash];
    }

    /**
     * The member's own place on the published or frozen lists of these
     * elections. Elections without such a list are missing.
     *
     * @param  iterable<Election>  $elections
     * @return array<int, array{final: bool, eligible: bool, reason: ?string}>
     */
    public static function ownStatus(Member $member, iterable $elections): array
    {
        $ids = collect($elections)->map(fn (Election $election): int => $election->getKey())->all();
        $versions = VoterListVersion::query()->whereIn('election_id', $ids)->whereIn('status', self::VISIBLE)->orderBy('version_number')->get()
            ->groupBy('election_id')
            ->map(fn ($own): VoterListVersion => $own->firstWhere('status', VoterListVersion::STATUS_FROZEN) ?? $own->last());
        $entries = VoterEligibility::query()->whereIn('voter_list_version_id', $versions->pluck('id'))->where('member_id', $member->getKey())->get()->keyBy('voter_list_version_id');

        return $versions->map(function (VoterListVersion $version) use ($entries): array {
            $entry = $entries->get($version->getKey());

            return ['final' => $version->status === VoterListVersion::STATUS_FROZEN, 'eligible' => (bool) $entry?->is_eligible, 'reason' => $entry?->exclusion_reason];
        })->all();
    }

    /**
     * What changed between two versions: who may vote now and could not
     * before, and the other way round.
     *
     * @return array{added: Builder<VoterEligibility>, removed: Builder<VoterEligibility>}
     */
    public static function difference(VoterListVersion $from, VoterListVersion $to): array
    {
        $only = fn (VoterListVersion $here, VoterListVersion $there): Builder => VoterEligibility::query()
            ->where('voter_list_version_id', $here->getKey())->where('is_eligible', true)
            ->whereNotIn('member_id', VoterEligibility::query()->where('voter_list_version_id', $there->getKey())->where('is_eligible', true)->select('member_id'));

        return ['added' => $only($to, $from), 'removed' => $only($from, $to)];
    }
}
