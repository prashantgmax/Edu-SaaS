<?php

namespace App\Http\Controllers\Member;

use App\Enums\NominationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\NominationRequest;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Nomination;
use App\Models\NominationDocument;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Files\PrivateFileStore;
use App\Services\Files\UploadRejected;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Nominations\NominationDenied;
use App\Services\Nominations\NominationService;
use App\Services\Nominations\NominationStatusMachine;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "My Nominations" (SRS §6, §9). Only the signed-in member's own nominations
 * exist here; everything else is 404.
 */
class NominationController extends Controller
{
    public function __construct(private readonly NominationService $nominations, private readonly PaymentService $payments) {}

    public function index(Request $request): View
    {
        $member = $this->member($request);

        return view('member.nominations.index', [
            'nominations' => $member === null ? collect() : Nomination::query()->where('member_id', $member->getKey())
                ->with(['election', 'electionPosition.position'])->latest('id')->get(),
            'canNominate' => $member !== null && $this->nominations->eligibleElections($member)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $member = $this->member($request);
        $elections = $member === null ? collect() : $this->nominations->eligibleElections($member);
        if ($member === null || $elections->isEmpty()) {
            return redirect()->route('member.nominations.index')->with('error', __('nominations.errors.none_available'));
        }

        $member->load(['user', 'designation', 'address']);

        return view('member.nominations.create', [
            'elections' => $elections,
            'member' => $member,
            'photo' => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO),
            'limits' => (array) config('eams.uploads.nomination_document'),
            // Shown again after an error; anything that is not text is dropped.
            'typed' => fn (string $field, string $default = ''): string => is_scalar($value = old($field, $default)) ? (string) $value : '',
        ]);
    }

    public function store(NominationRequest $request): RedirectResponse
    {
        $member = $this->member($request);
        if ($member === null) {
            return redirect()->route('member.nominations.index')->with('error', __('nominations.errors.not_eligible'));
        }

        $contest = $request->contest();
        try {
            $nomination = $this->nominations->submit($member, $contest->election, $contest,
                (string) $request->validated('manifesto'), (string) $request->validated('candidate_introduction'),
                array_values((array) $request->file('documents', [])), $this->user($request));
        } catch (UploadRejected $e) {
            return redirect()->route('member.nominations.create')->withInput($request->except('documents'))->withErrors(['documents' => $e->userMessage()]);
        } catch (NominationDenied $e) {
            return redirect()->route('member.nominations.index')->with('error', $e->userMessage());
        }

        return $nomination->status === NominationStatus::PaymentPending
            ? $this->startPayment($nomination, $this->user($request))
            : redirect()->route('member.nominations.show', $nomination)->with('status', __('nominations.submitted', ['number' => $nomination->nomination_id]));
    }

    public function show(Request $request, int $nomination): View
    {
        $nomination = $this->own($request, $nomination);
        $nomination->load(['election', 'electionPosition.position', 'documents.fileUpload', 'statusHistory' => fn ($history) => $history->orderBy('id')]);

        return view('member.nominations.show', [
            'nomination' => $nomination,
            'mayPay' => $nomination->status === NominationStatus::PaymentPending && ElectionLifecycle::nominationsOpen($nomination->election),
            'openPayment' => $nomination->status === NominationStatus::PaymentPending ? $this->payments->openTransactionFor($nomination, PaymentTransaction::PURPOSE_NOMINATION_FEE) : null,
            'paymentsAvailable' => $this->payments->isAvailable(),
            'mayWithdraw' => NominationStatusMachine::canMove($nomination->status, NominationStatus::Withdrawn) && ElectionLifecycle::withdrawalOpen($nomination->election),
        ]);
    }

    public function pay(Request $request, int $nomination): RedirectResponse
    {
        return $this->startPayment($this->own($request, $nomination), $this->user($request));
    }

    public function withdraw(Request $request, int $nomination): RedirectResponse
    {
        $nomination = $this->own($request, $nomination);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            'confirm' => ['accepted'],
        ], [], ['reason' => __('nominations.withdraw.reason'), 'confirm' => __('nominations.withdraw.confirm')]);

        try {
            $this->nominations->withdraw($nomination, $data['reason'] ?? null, $this->user($request));
        } catch (NominationDenied $e) {
            return redirect()->route('member.nominations.show', $nomination)->with('error', $e->userMessage());
        }

        return redirect()->route('member.nominations.show', $nomination)->with('status', __('nominations.withdraw.done'));
    }

    public function document(Request $request, int $nomination, int $document, PrivateFileStore $files): StreamedResponse
    {
        $row = NominationDocument::query()->where('nomination_id', $this->own($request, $nomination)->getKey())->findOrFail($document);

        return $files->response($row->fileUpload()->firstOrFail());
    }

    public function photo(Request $request, int $nomination, PrivateFileStore $files): StreamedResponse
    {
        return $files->response($this->own($request, $nomination)->snapshotPhoto()->firstOrFail());
    }

    private function startPayment(Nomination $nomination, User $user): RedirectResponse
    {
        try {
            return redirect()->route('member.payments.checkout', $this->payments->startNominationPayment($nomination, $user));
        } catch (PaymentDenied $e) {
            return redirect()->route('member.nominations.show', $nomination)->with('error', $e->userMessage());
        }
    }

    private function own(Request $request, int $id): Nomination
    {
        $member = $this->member($request);
        abort_if($member === null, 404);

        return Nomination::query()->where('member_id', $member->getKey())->findOrFail($id);
    }

    private function member(Request $request): ?Member
    {
        return MembershipApplicationService::forUser($this->user($request));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
