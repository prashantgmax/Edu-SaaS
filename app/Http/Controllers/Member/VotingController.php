<?php

namespace App\Http\Controllers\Member;

use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\OtpCodeRequest;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Models\VotingSession;
use App\Services\Auth\StepUpVerificationService;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpService;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Services\Voting\Voter\VotingSessionService;
use App\Services\Voting\VotingDenied;
use App\Services\Voting\VotingFlow;
use App\Support\Elections\CandidateList;
use App\Support\Elections\MemberElections;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

/**
 * Online voting (SRS §11.1): code → ballot → confirmation → submission.
 *
 * The choices exist only in the bodies of the two POST requests and in the
 * pages that answer them: never in a URL, a session, a cookie or a log. The
 * confirmation page and the page with the references are answers to a POST on
 * purpose — nothing has to be kept for a redirect.
 */
class VotingController extends Controller
{
    /** Holds the voting session token; encrypted, HttpOnly, SameSite=Strict, voting pages only. */
    public const COOKIE = 'eams_voting';

    public function __construct(private readonly VotingFlow $voting, private readonly VotingSessionService $sessions) {}

    /**
     * Step-up verification (SRS §11.1 step 1), or why voting is not possible.
     */
    public function show(Request $request, string $code, OtpService $otp): View
    {
        [$user, $member, $election] = $this->context($request, $code);
        $challenge = $otp->activeChallenge(OtpPurpose::VotingStepUp, StepUpVerificationService::identifier($user));
        $forThis = $challenge !== null && (string) ($challenge->context['scope_id'] ?? '') === (string) $election->getKey();

        return view('member.voting.show', [
            'election' => $election,
            'obstacle' => $this->voting->obstacle($user, $member, $election),
            'session' => $this->running($request, $user, $member, $election),
            'destination' => $forThis ? (string) $challenge->destination_masked : null,
        ]);
    }

    public function sendCode(Request $request, string $code): RedirectResponse
    {
        [$user, $member, $election] = $this->context($request, $code);

        try {
            $sent = $this->voting->sendCode($user, $member, $election);
        } catch (VotingDenied|OtpException $e) {
            return $this->toStart($election)->with('error', $e->userMessage());
        }

        return $this->toStart($election)->with('status', __('otp.sent', ['channel' => __('otp.channel.'.$sent->channel), 'destination' => $sent->destinationMasked]));
    }

    public function verify(OtpCodeRequest $request, string $code): RedirectResponse
    {
        [$user, $member, $election] = $this->context($request, $code);

        try {
            ['session' => $session, 'token' => $token] = $this->voting->openSession($user, $member, $election, $request->validated('code'), $request->ip(), $request->userAgent());
        } catch (OtpException $e) {
            return $this->toStart($election)->withErrors(['code' => $e->userMessage()]);
        } catch (VotingDenied $e) {
            return $this->toStart($election)->with('error', $e->userMessage());
        }

        $request->session()->regenerate();
        $minutes = max(1, (int) ceil(now()->diffInMinutes($session->expires_at, true)));

        return redirect()->route('member.voting.ballot', $election->code)->withCookie($this->cookie($token, $minutes));
    }

    /**
     * The ballot by post (SRS §11.1 step 3).
     */
    public function ballot(Request $request, string $code): Response|RedirectResponse
    {
        [$user, $member, $election] = $this->context($request, $code);

        try {
            $contests = $this->voting->ballot($user, $member, $election, $this->token($request));
            $session = $this->voting->session($user, $member, $election, $this->token($request));
        } catch (VotingDenied $e) {
            return $this->denied($election, $e);
        }

        return response()->view('member.voting.ballot', [
            'election' => $election, 'contests' => $contests, 'fields' => $this->fields(), 'seconds' => $this->sessions->secondsLeft($session),
        ]);
    }

    /**
     * Confirmation screen (SRS §11.1 step 4).
     */
    public function confirm(Request $request, string $code): Response|RedirectResponse
    {
        [$user, $member, $election] = $this->context($request, $code);

        try {
            $page = $this->voting->confirm($user, $member, $election, $this->token($request), $this->choices($request));
            $session = $this->voting->session($user, $member, $election, $this->token($request));
        } catch (VotingDenied $e) {
            return $this->denied($election, $e);
        }

        return response()->view('member.voting.confirm', $page + [
            'election' => $election,
            // No photo here: loading only the chosen ones would leave their addresses in the web server's log.
            'fields' => array_values(array_diff($this->fields(), ['photo'])),
            'seconds' => $this->sessions->secondsLeft($session),
        ]);
    }

    /**
     * Final submission and confirmation references (SRS §11.1 step 5).
     */
    public function cast(Request $request, string $code): Response|RedirectResponse
    {
        [$user, $member, $election] = $this->context($request, $code);
        $confirmation = $request->input('confirmation');

        try {
            $receipt = $this->voting->cast($user, $member, $election, $this->token($request), $this->choices($request), is_string($confirmation) ? $confirmation : '');
        } catch (VotingDenied $e) {
            return $this->denied($election, $e);
        } catch (BallotStoreFailed $e) {
            report($e);

            return redirect()->route('member.voting.ballot', $election->code)->with('error', __('voting.errors.not_stored'));
        }

        return response()->view('member.voting.done', [
            'election' => $election,
            'receipt' => $receipt,
            'contests' => $election->positions()->with('position')->whereIn('id', array_keys($receipt->references))->get(),
            'more' => $this->voting->obstacle($user, $member, $election) === null,
        ]);
    }

    /**
     * The voter is still there: the session does not go idle.
     */
    public function stay(Request $request, string $code): JsonResponse
    {
        [$user, $member, $election] = $this->context($request, $code);

        try {
            $session = $this->voting->session($user, $member, $election, $this->token($request));
        } catch (VotingDenied) {
            return new JsonResponse(['seconds' => 0], 403);
        }

        return new JsonResponse(['seconds' => $this->sessions->secondsLeft($session)]);
    }

    public function leave(Request $request, string $code): RedirectResponse
    {
        [$user, $member, $election] = $this->context($request, $code);
        $session = $this->running($request, $user, $member, $election);
        if ($session !== null) {
            $this->sessions->end($session);
        }

        return redirect()->route('member.voting.index')->with('status', __('voting.left'))->withCookie($this->forget());
    }

    /**
     * A reload of a page that answers a POST, typed into the address bar.
     */
    public function restart(string $code): RedirectResponse
    {
        return redirect()->route('member.voting.ballot', $code);
    }

    /**
     * @return array{0: User, 1: Member, 2: Election}
     */
    private function context(Request $request, string $code): array
    {
        /** @var User $user */
        $user = $request->user('web');
        $member = MembershipApplicationService::forUser($user);
        $election = MemberElections::available()->where('code', $code)->firstOrFail();
        abort_if($member === null, 404);

        return [$user, $member, $election];
    }

    /**
     * Back to the step that is missing. The choices are not kept.
     */
    private function denied(Election $election, VotingDenied $denied): RedirectResponse
    {
        $retry = in_array($denied->messageKey, ['voting.errors.invalid_choice', 'voting.errors.nothing_chosen', 'voting.errors.not_confirmed', 'voting.errors.multi_selection', 'voting.errors.already_voted'], true);

        return $retry
            ? redirect()->route('member.voting.ballot', $election->code)->with('error', $denied->userMessage())
            : $this->toStart($election)->with('error', $denied->userMessage());
    }

    private function running(Request $request, User $user, Member $member, Election $election): ?VotingSession
    {
        try {
            return $this->sessions->requireValid($this->token($request), $user, $member, $election);
        } catch (VotingDenied) {
            return null;
        }
    }

    /**
     * A post without a choice is not voted on (C-11).
     *
     * @return array<int|string, mixed>
     */
    private function choices(Request $request): array
    {
        $choices = $request->input('choices');

        return is_array($choices) ? array_filter($choices, fn (mixed $choice): bool => $choice !== null && $choice !== '') : [];
    }

    private function token(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);

        return is_string($token) ? $token : '';
    }

    private function cookie(string $token, int $minutes): HttpCookie
    {
        return Cookie::make(self::COOKIE, $token, $minutes, $this->path(), null, (bool) config('session.secure'), true, false, 'strict');
    }

    private function forget(): HttpCookie
    {
        return Cookie::forget(self::COOKIE, $this->path());
    }

    private function path(): string
    {
        return (string) parse_url(route('member.voting.index'), PHP_URL_PATH);
    }

    private function toStart(Election $election): RedirectResponse
    {
        return redirect()->route('member.voting.show', $election->code);
    }

    /**
     * The short fields of the public candidate list (BD-09).
     *
     * @return list<string>
     */
    private function fields(): array
    {
        return array_values(array_intersect(CandidateList::publicFields(), ['membership_id', 'photo', 'designation', 'institution']));
    }
}
