<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\OtpCodeRequest;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Otp\OtpException;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Services\Voting\Padding;
use App\Services\Voting\Voter\VotingSessionService;
use App\Services\Voting\VotingDenied;
use App\Services\Voting\VotingFlow;
use App\Support\ApiResponse;
use App\Support\Elections\CandidateList;
use App\Support\Elections\MemberElections;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/voting — online voting for the future Android app (SRS §11, §24).
 * The same steps and rules as the website (VotingFlow), including the
 * confirmation. Choices are in request bodies and the confirmation answer
 * only; no answer ever says what was chosen after the vote.
 */
class VotingController extends Controller
{
    /** Request header with the token of the voting session. */
    public const HEADER = 'X-Voting-Session';

    public function __construct(private readonly VotingFlow $voting, private readonly VotingSessionService $sessions) {}

    /**
     * Elections this member can vote in now, with the contests voted on.
     */
    public function elections(Request $request): JsonResponse
    {
        $member = MembershipApplicationService::forUser($this->user($request));
        $contests = $member === null ? collect() : MemberElections::voting($member);

        return ApiResponse::success(($member === null ? collect() : MemberElections::toVote($member))->map(fn (Election $election): array => [
            'code' => $election->code,
            'name' => (string) $election->localized('name'),
            'voting_ends_at' => $election->voting_ends_at?->toIso8601ZuluString(),
            'contests' => $contests->filter(fn (array $row): bool => $row['election']->is($election))->map(fn (array $row): array => [
                'id' => $row['position']->getKey(), 'post' => (string) $row['position']->position?->localized('name'), 'voted' => $row['voted'],
            ])->values()->all(),
        ])->values()->all());
    }

    public function sendCode(Request $request, string $code): JsonResponse
    {
        return $this->answer($request, $code, function (User $user, Member $member, Election $election): JsonResponse {
            return ApiResponse::success(['otp' => $this->voting->sendCode($user, $member, $election)->toArray()], __('api.auth.otp_sent'), 202);
        });
    }

    public function openSession(OtpCodeRequest $request, string $code): JsonResponse
    {
        return $this->answer($request, $code, function (User $user, Member $member, Election $election) use ($request): JsonResponse {
            ['session' => $session, 'token' => $token] = $this->voting->openSession($user, $member, $election, $request->validated('code'), $request->ip(), $request->userAgent());

            return ApiResponse::success([
                'voting_session' => $token,
                'expires_at' => $session->expires_at->toIso8601ZuluString(),
                'idle_seconds' => $this->sessions->secondsLeft($session),
            ], __('voting.session_opened'), 201);
        });
    }

    public function ballot(Request $request, string $code): JsonResponse
    {
        return $this->answer($request, $code, function (User $user, Member $member, Election $election) use ($request): JsonResponse {
            return ApiResponse::success($this->voting->ballot($user, $member, $election, $this->token($request))->map(fn (array $row): array => [
                'contest_id' => $row['contest']->getKey(),
                'post' => (string) $row['contest']->position?->localized('name'),
                'candidates' => $row['candidates']->map(fn (Candidate $candidate): array => $this->candidate($candidate))->values()->all(),
            ])->all());
        });
    }

    public function confirm(Request $request, string $code): JsonResponse
    {
        return $this->answer($request, $code, function (User $user, Member $member, Election $election) use ($request): JsonResponse {
            $page = $this->voting->confirm($user, $member, $election, $this->token($request), $this->choices($request));

            return ApiResponse::success([
                'chosen' => array_map(fn (array $row): array => $this->contest($row['contest']) + ['candidate' => $this->candidate($row['candidate'])], $page['chosen']),
                'skipped' => array_map(fn (ElectionPosition $contest): array => $this->contest($contest), $page['skipped']),
                'confirmation' => $page['confirmation'],
                'padding' => Padding::random(),
            ], __('voting.confirm.warning'));
        });
    }

    public function cast(Request $request, string $code): JsonResponse
    {
        return $this->answer($request, $code, function (User $user, Member $member, Election $election) use ($request): JsonResponse {
            $confirmation = $request->input('confirmation');
            $receipt = $this->voting->cast($user, $member, $election, $this->token($request), $this->choices($request), is_string($confirmation) ? $confirmation : '');
            $contests = $election->positions()->with('position')->get()->keyBy('id');

            return ApiResponse::success([
                'references' => array_map(fn (int $id, string $reference): array => $this->contest($contests[$id]) + ['reference' => $reference], array_keys($receipt->references), $receipt->references),
            ], __('voting.done.title'), $receipt->repeated ? 200 : 201);
        });
    }

    /**
     * @param  Closure(User, Member, Election): JsonResponse  $step
     */
    private function answer(Request $request, string $code, Closure $step): JsonResponse
    {
        $user = $this->user($request);
        $member = MembershipApplicationService::forUser($user);
        $election = MemberElections::available()->where('code', $code)->firstOrFail();
        abort_if($member === null, 404);

        try {
            return $step($user, $member, $election);
        } catch (VotingDenied $e) {
            return $this->denied($e);
        } catch (OtpException $e) {
            $limited = in_array($e->reason, [OtpException::COOLDOWN, OtpException::DAILY_LIMIT], true);

            return ApiResponse::error($limited ? $e->userMessage() : __('api.validation_failed'), $limited ? 429 : 422, ['code' => [$e->userMessage()]],
                $e->reason === OtpException::COOLDOWN ? ['Retry-After' => (string) $e->retryAfterSeconds] : []);
        } catch (BallotStoreFailed $e) {
            report($e);

            return ApiResponse::error(__('voting.errors.not_stored'), 503, ['reason' => ['not_stored']]);
        }
    }

    private function denied(VotingDenied $denied): JsonResponse
    {
        $reason = substr($denied->messageKey, strlen('voting.errors.'));
        $status = match ($reason) {
            'not_eligible', 'step_up', 'session' => 403,
            'not_open', 'already_voted', 'nothing_left' => 409,
            default => 422,
        };

        return ApiResponse::error($denied->userMessage(), $status, ['reason' => [$reason]]);
    }

    /**
     * [{"contest_id": 1, "option_id": 2}, …]; anything else is no choice.
     *
     * @return array<int|string, mixed>
     *
     * @throws VotingDenied
     */
    private function choices(Request $request): array
    {
        $choices = $request->input('choices');
        $map = [];
        foreach (is_array($choices) ? $choices : [] as $choice) {
            $contest = is_array($choice) ? ($choice['contest_id'] ?? null) : null;
            if (! is_int($contest) || isset($map[$contest])) {
                throw new VotingDenied('voting.errors.invalid_choice');
            }
            $map[$contest] = $choice['option_id'] ?? '';
        }

        return $map;
    }

    /**
     * @return array{contest_id: int, post: string}
     */
    private function contest(ElectionPosition $contest): array
    {
        return ['contest_id' => $contest->getKey(), 'post' => (string) $contest->position?->localized('name')];
    }

    /**
     * The name and the short fields of the public candidate list (BD-09).
     *
     * @return array<string, mixed>
     */
    private function candidate(Candidate $candidate): array
    {
        $fields = CandidateList::publicFields();
        $data = ['option_id' => $candidate->ballotOption?->getKey(), 'number' => $candidate->ballotOption?->display_order, 'name' => (string) $candidate->nomination?->snapshot_member_name];
        foreach (['membership_id' => 'snapshot_membership_id', 'designation' => 'snapshot_designation', 'institution' => 'snapshot_institution_name'] as $field => $column) {
            if (in_array($field, $fields, true)) {
                $data[$field] = $candidate->nomination?->{$column};
            }
        }

        return $data;
    }

    private function token(Request $request): string
    {
        return (string) $request->header(self::HEADER, '');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('sanctum');

        return $user;
    }
}
