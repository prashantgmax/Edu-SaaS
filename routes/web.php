<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\Auth\AdminLoginController;
use App\Http\Controllers\Admin\Auth\AdminMfaController;
use App\Http\Controllers\Admin\CandidateController as AdminCandidateController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ElectionController as AdminElectionController;
use App\Http\Controllers\Admin\ElectionOfficerController;
use App\Http\Controllers\Admin\ElectionPositionController;
use App\Http\Controllers\Admin\ElectionRuleController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\LocationImportController;
use App\Http\Controllers\Admin\MasterOptionController;
use App\Http\Controllers\Admin\MemberCardController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\MemberDocumentController as AdminMemberDocumentController;
use App\Http\Controllers\Admin\MemberExportController;
use App\Http\Controllers\Admin\MemberImportController;
use App\Http\Controllers\Admin\MembershipPlanController;
use App\Http\Controllers\Admin\NominationController as AdminNominationController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PaymentRefundController;
use App\Http\Controllers\Admin\ResultController as AdminResultController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Admin\VoterListController;
use App\Http\Controllers\Admin\VoterListExportController;
use App\Http\Controllers\Member\ApplicationController;
use App\Http\Controllers\Member\ApplicationDocumentController;
use App\Http\Controllers\Member\CardController;
use App\Http\Controllers\Member\DashboardController as MemberDashboardController;
use App\Http\Controllers\Member\NominationController;
use App\Http\Controllers\Member\NotificationController;
use App\Http\Controllers\Member\PasswordController;
use App\Http\Controllers\Member\PaymentController as MemberPaymentController;
use App\Http\Controllers\Member\ProfileController;
use App\Http\Controllers\Member\RecordsController;
use App\Http\Controllers\Member\RenewalController;
use App\Http\Controllers\Member\VotingController;
use App\Http\Controllers\Public\Auth\ForgotPasswordController;
use App\Http\Controllers\Public\Auth\LoginController;
use App\Http\Controllers\Public\Auth\RegisterController;
use App\Http\Controllers\Public\Auth\RegistrationOtpController;
use App\Http\Controllers\Public\Auth\ResetPasswordController;
use App\Http\Controllers\Public\CandidateController;
use App\Http\Controllers\Public\CardVerificationController;
use App\Http\Controllers\Public\ElectionController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LocaleController;
use App\Http\Controllers\Public\ResultController;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Nomination;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes
|--------------------------------------------------------------------------
|
| Public website (Phase 21), member area (/member) and admin panel (/admin).
| The admin panel is web-only (no admin API). Rate limiters are defined in
| AppServiceProvider; finer per-account limits live in the auth services.
|
*/

Route::get('/', HomeController::class)->name('home');

Route::post('/locale', LocaleController::class)
    ->middleware('throttle:30,1')
    ->name('locale.switch');

// Public QR verification of a membership card (SRS §5.1, §15). Token only, rate-limited, noindex.
Route::get('/verify/{token}', CardVerificationController::class)->middleware('throttle:card-verify')->name('card.verify');

// Public election pages, SRS §15 (Phase 13): announced elections only.
Route::get('/elections', [ElectionController::class, 'index'])->name('elections.index');
Route::get('/election-schedule', [ElectionController::class, 'schedule'])->name('elections.schedule');
Route::get('/elections/{code}', [ElectionController::class, 'show'])->where('code', '[A-Z0-9][A-Z0-9-]{2,39}')->name('elections.show');

// Public candidate list, SRS §9.3, §15 (Phase 15): published final lists, allow-listed fields.
Route::get('/candidates', [CandidateController::class, 'index'])->name('candidates.index');
Route::get('/candidates/{code}', [CandidateController::class, 'show'])->where('code', '[A-Z0-9][A-Z0-9-]{2,39}')->name('candidates.show');
Route::get('/candidates/{code}/{candidate}/photo', [CandidateController::class, 'photo'])->where('code', '[A-Z0-9][A-Z0-9-]{2,39}')->whereNumber('candidate')
    ->middleware('throttle:120,1')->name('candidates.photo');

// Public Election Results and history, SRS §12, §15 (Phase 19): published results only.
Route::get('/results', [ResultController::class, 'index'])->name('results.index');
Route::get('/results/{code}', [ResultController::class, 'show'])->where('code', '[A-Z0-9][A-Z0-9-]{2,39}')->name('results.show');
Route::get('/results/{code}/pdf', [ResultController::class, 'pdf'])->where('code', '[A-Z0-9][A-Z0-9-]{2,39}')->middleware('throttle:20,1')->name('results.pdf');

// ---- Member authentication (guest only) ---------------------------------
Route::middleware('guest:web')->group(function (): void {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register')->name('register.store');
    Route::get('/register/verify', [RegistrationOtpController::class, 'show'])->name('register.verify');
    Route::post('/register/verify', [RegistrationOtpController::class, 'verify'])->middleware('throttle:otp-verify')->name('register.verify.store');
    Route::post('/register/resend', [RegistrationOtpController::class, 'resend'])->middleware('throttle:otp-send')->name('register.resend');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:otp-verify')->name('password.update');
    Route::post('/reset-password/resend', [ResetPasswordController::class, 'resend'])->middleware('throttle:otp-send')->name('password.resend');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth:web')->name('logout');

// ---- Member area ------------------------------------------------------------
Route::prefix('member')->name('member.')->middleware(['auth:web', 'auth.session', 'account:member'])->group(function (): void {
    Route::get('/', MemberDashboardController::class)->name('dashboard');

    // Membership application, SRS §4 (Phase 6). One Draft per account.
    Route::prefix('application')->name('application.')->group(function (): void {
        Route::get('/', [ApplicationController::class, 'show'])->name('show');
        Route::post('/', [ApplicationController::class, 'start'])->middleware('throttle:10,1')->name('start');
        Route::get('/personal', [ApplicationController::class, 'editPersonal'])->name('personal');
        Route::put('/personal', [ApplicationController::class, 'updatePersonal'])->middleware('throttle:30,1')->name('personal.update');
        Route::get('/documents', [ApplicationDocumentController::class, 'index'])->name('documents');
        Route::post('/documents/{type}', [ApplicationDocumentController::class, 'store'])
            ->whereIn('type', [MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF])
            ->middleware('throttle:uploads')->name('documents.store');
        Route::get('/documents/{document}/file', [ApplicationDocumentController::class, 'show'])->whereNumber('document')->name('documents.file');
        Route::get('/plan', [ApplicationController::class, 'editPlan'])->name('plan');
        Route::put('/plan', [ApplicationController::class, 'updatePlan'])->middleware('throttle:30,1')->name('plan.update');
        Route::get('/review', [ApplicationController::class, 'review'])->name('review');
        Route::post('/submit', [ApplicationController::class, 'submit'])->middleware('throttle:10,1')->name('submit');
    });

    // Digital membership card, SRS §5.1 (Phase 9).
    Route::get('/card', [CardController::class, 'show'])->name('card.show');
    Route::get('/card.pdf', [CardController::class, 'pdf'])->middleware('throttle:20,1')->name('card.pdf');

    // Dashboard items, SRS §6 (Phase 11). Always the signed-in member's own records: no member id in any URL.
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:30,1')->name('profile.update');
    Route::get('/membership', [RecordsController::class, 'membership'])->name('membership.show');
    Route::get('/receipts', [RecordsController::class, 'receipts'])->name('receipts.index');
    Route::get('/elections', [RecordsController::class, 'elections'])->name('elections.index');
    Route::prefix('nominations')->name('nominations.')->group(function (): void {
        Route::get('/', [NominationController::class, 'index'])->name('index');
        Route::get('/create', [NominationController::class, 'create'])->name('create');
        Route::post('/', [NominationController::class, 'store'])->middleware('throttle:uploads')->name('store');
        Route::get('/{nomination}', [NominationController::class, 'show'])->whereNumber('nomination')->name('show');
        Route::post('/{nomination}/pay', [NominationController::class, 'pay'])->whereNumber('nomination')->middleware('throttle:10,1')->name('pay');
        Route::post('/{nomination}/withdraw', [NominationController::class, 'withdraw'])->whereNumber('nomination')->middleware('throttle:10,1')->name('withdraw');
        Route::get('/{nomination}/photo', [NominationController::class, 'photo'])->whereNumber('nomination')->name('photo');
        Route::get('/{nomination}/documents/{document}', [NominationController::class, 'document'])->whereNumber(['nomination', 'document'])->name('documents.show');
    });
    Route::get('/voting', [RecordsController::class, 'voting'])->name('voting.index');
    // Online voting, SRS §11 (Phase 18). Choices only in POST bodies; pages are never stored.
    Route::prefix('voting/{code}')->name('voting.')->where(['code' => '[A-Z0-9][A-Z0-9-]{2,39}'])->middleware(['no-store', 'throttle:voting'])->group(function (): void {
        Route::get('/', [VotingController::class, 'show'])->name('show');
        Route::post('/code', [VotingController::class, 'sendCode'])->middleware('throttle:voting-code')->name('code');
        Route::post('/verify', [VotingController::class, 'verify'])->middleware('throttle:voting-code')->name('verify');
        Route::get('/ballot', [VotingController::class, 'ballot'])->name('ballot');
        Route::post('/confirm', [VotingController::class, 'confirm'])->name('confirm');
        Route::post('/cast', [VotingController::class, 'cast'])->name('cast');
        Route::get('/confirm', [VotingController::class, 'restart'])->name('confirm.restart');
        Route::get('/cast', [VotingController::class, 'restart'])->name('cast.restart');
        Route::post('/stay', [VotingController::class, 'stay'])->name('stay');
        Route::post('/leave', [VotingController::class, 'leave'])->name('leave');
    });
    Route::get('/results', [RecordsController::class, 'results'])->name('results.index');
    Route::get('/support', [RecordsController::class, 'support'])->name('support.index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:password-change')->name('password.update');

    // Membership renewal, SRS §7 (Phase 10). Closed until the window is configured (BD-05).
    Route::get('/renewal', [RenewalController::class, 'show'])->name('renewal.show');
    Route::post('/renewal', [RenewalController::class, 'store'])->middleware('throttle:10,1')->name('renewal.store');

    // Payments, SRS §7 (Phase 7). Amounts are always calculated on the server.
    Route::prefix('payments')->name('payments.')->group(function (): void {
        Route::get('/', [MemberPaymentController::class, 'index'])->name('index');
        Route::post('/registration', [MemberPaymentController::class, 'startRegistration'])->middleware('throttle:10,1')->name('registration');
        Route::get('/{payment:reference}/checkout', [MemberPaymentController::class, 'checkout'])->name('checkout');
        Route::post('/{payment:reference}/callback', [MemberPaymentController::class, 'callback'])->middleware('throttle:20,1')->name('callback');
        Route::post('/{payment:reference}/check', [MemberPaymentController::class, 'check'])->middleware('throttle:20,1')->name('check');
        Route::get('/{payment:reference}/receipt', [MemberPaymentController::class, 'receipt'])->name('receipt');
        Route::get('/{payment:reference}/receipt.pdf', [MemberPaymentController::class, 'receiptPdf'])->name('receipt.pdf');
    });
});

// ---- Admin panel (separate login + mandatory MFA, SRS §20) ------------------
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest:admin')->group(function (): void {
        Route::get('/login', [AdminLoginController::class, 'create'])->name('login');
        Route::post('/login', [AdminLoginController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
        Route::get('/mfa', [AdminMfaController::class, 'show'])->name('mfa');
        Route::post('/mfa', [AdminMfaController::class, 'verify'])->middleware('throttle:otp-verify')->name('mfa.verify');
        Route::post('/mfa/resend', [AdminMfaController::class, 'resend'])->middleware('throttle:otp-send')->name('mfa.resend');
    });

    Route::middleware(['auth:admin', 'auth.session', 'account:admin'])->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

        // Administrator accounts — Super Admin (admins.manage).
        Route::middleware('can:admins.manage')->prefix('users')->name('users.')->group(function (): void {
            Route::get('/', [AdminUserController::class, 'index'])->name('index');
            Route::get('/create', [AdminUserController::class, 'create'])->name('create');
            Route::post('/', [AdminUserController::class, 'store'])->name('store');
            Route::get('/{user}/edit', [AdminUserController::class, 'edit'])->name('edit');
            Route::put('/{user}', [AdminUserController::class, 'update'])->name('update');
            Route::post('/{user}/deactivate', [AdminUserController::class, 'deactivate'])->name('deactivate');
            Route::post('/{user}/reactivate', [AdminUserController::class, 'reactivate'])->name('reactivate');
            Route::post('/{user}/reset-mfa', [AdminUserController::class, 'resetMfa'])->name('reset-mfa');
        });

        // Roles & permissions (roles.manage).
        Route::middleware('can:roles.manage')->prefix('roles')->name('roles.')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        });

        // Elections, SRS §8 (Phase 13). ElectionPolicy = permission + assignment scope.
        Route::get('/elections', [AdminElectionController::class, 'index'])->middleware('can:viewAny,'.Election::class)->name('elections.index');
        Route::get('/elections/create', [AdminElectionController::class, 'create'])->middleware('can:create,'.Election::class)->name('elections.create');
        Route::post('/elections', [AdminElectionController::class, 'store'])->middleware('can:create,'.Election::class)->name('elections.store');
        Route::get('/elections/{election}', [AdminElectionController::class, 'show'])->whereNumber('election')->middleware('can:view,election')->name('elections.show');
        Route::get('/elections/{election}/edit', [AdminElectionController::class, 'edit'])->whereNumber('election')->middleware('can:update,election')->name('elections.edit');
        Route::put('/elections/{election}', [AdminElectionController::class, 'update'])->whereNumber('election')->middleware('can:update,election')->name('elections.update');
        Route::put('/elections/{election}/fees', [AdminElectionController::class, 'fees'])->whereNumber('election')->middleware('can:update,election')->name('elections.fees');
        Route::post('/elections/{election}/publish', [AdminElectionController::class, 'publish'])->whereNumber('election')->middleware('can:publish,election')->name('elections.publish');
        Route::post('/elections/{election}/announce', [AdminElectionController::class, 'announce'])->whereNumber('election')->middleware(['can:publish,election', 'throttle:10,1'])->name('elections.announce');
        Route::post('/elections/{election}/positions', [ElectionPositionController::class, 'store'])->whereNumber('election')->middleware('can:managePositions,election')->name('elections.positions.store');
        Route::put('/elections/{election}/positions/{position}', [ElectionPositionController::class, 'update'])->whereNumber(['election', 'position'])->middleware('can:managePositions,election')->name('elections.positions.update');
        Route::delete('/elections/{election}/positions/{position}', [ElectionPositionController::class, 'destroy'])->whereNumber(['election', 'position'])->middleware('can:managePositions,election')->name('elections.positions.destroy');
        Route::get('/elections/{election}/rules', [ElectionRuleController::class, 'edit'])->whereNumber('election')->middleware('can:manageRules,election')->name('elections.rules.edit');
        Route::put('/elections/{election}/rules', [ElectionRuleController::class, 'update'])->whereNumber('election')->middleware('can:manageRules,election')->name('elections.rules.update');
        // Scrutiny overview and final candidate list (Phase 15).
        Route::get('/elections/{election}/candidates', [AdminCandidateController::class, 'index'])->whereNumber('election')->middleware('can:viewNominations,election')->name('elections.candidates');
        Route::post('/elections/{election}/scrutiny/complete', [AdminCandidateController::class, 'completeScrutiny'])->whereNumber('election')->middleware('can:completeScrutiny,election')->name('elections.scrutiny.complete');
        Route::post('/elections/{election}/candidates/publish', [AdminCandidateController::class, 'publish'])->whereNumber('election')->middleware('can:publishCandidates,election')->name('elections.candidates.publish');
        // Voter lists (Phase 16). ElectionPolicy; a list of another election is 404.
        Route::prefix('elections/{election}/voters')->name('elections.voters.')->whereNumber(['election', 'version', 'other'])->group(function (): void {
            Route::get('/', [VoterListController::class, 'index'])->middleware('can:viewVoters,election')->name('index');
            Route::post('/', [VoterListController::class, 'generate'])->middleware(['can:generateVoters,election', 'throttle:10,1'])->name('generate');
            Route::get('/{version}', [VoterListController::class, 'show'])->middleware('can:viewVoters,election')->name('show');
            Route::get('/{version}/compare/{other}', [VoterListController::class, 'compare'])->middleware('can:viewVoters,election')->name('compare');
            Route::post('/{version}/amend', [VoterListController::class, 'amend'])->middleware('can:amendVoters,election')->name('amend');
            Route::post('/{version}/export', [VoterListExportController::class, 'store'])->middleware(['can:exportVoters,election', 'throttle:20,1'])->name('export');
            Route::get('/{version}/export/{uuid}', [VoterListExportController::class, 'download'])->whereUuid('uuid')->middleware('can:exportVoters,election')->name('export.download');
            Route::post('/{version}/{step}', [VoterListController::class, 'step'])->whereIn('step', array_keys(VoterListController::STEPS))->middleware('can:viewVoters,election')->name('step');
        });
        // Results (Phase 19). Every step its own permission; approval and publication through a second person.
        Route::prefix('elections/{election}/results')->name('elections.results')->whereNumber('election')->group(function (): void {
            Route::get('/', [AdminResultController::class, 'index'])->middleware('can:viewResults,election');
            Route::post('/count', [AdminResultController::class, 'count'])->middleware(['can:countResults,election', 'throttle:10,1'])->name('.count');
            Route::post('/verify', [AdminResultController::class, 'verify'])->middleware(['can:verifyResults,election', 'throttle:10,1'])->name('.verify');
            Route::post('/tie', [AdminResultController::class, 'resolveTie'])->middleware('can:resolveTies,election')->name('.tie');
            Route::post('/approve', [AdminResultController::class, 'approve'])->middleware('can:approveResults,election')->name('.approve');
            Route::post('/publish', [AdminResultController::class, 'publish'])->middleware('can:publishResults,election')->name('.publish');
        });
        Route::post('/elections/{election}/officers', [ElectionOfficerController::class, 'store'])->name('elections.officers.store');
        Route::delete('/elections/{election}/officers/{assignment}', [ElectionOfficerController::class, 'destroy'])->name('elections.officers.destroy');

        // Dropdown masters for the registration form (masters.manage).
        Route::middleware('can:masters.manage')->prefix('masters')->name('masters.')->group(function (): void {
            Route::get('/', [MasterOptionController::class, 'index'])->name('index');
            Route::get('/{type}/create', [MasterOptionController::class, 'create'])->whereIn('type', MasterOption::TYPES)->name('create');
            Route::post('/{type}', [MasterOptionController::class, 'store'])->whereIn('type', MasterOption::TYPES)->name('store');
            Route::get('/options/{option}/edit', [MasterOptionController::class, 'edit'])->whereNumber('option')->name('edit');
            Route::put('/options/{option}', [MasterOptionController::class, 'update'])->whereNumber('option')->name('update');
            Route::post('/options/{option}/status', [MasterOptionController::class, 'status'])->whereNumber('option')->name('status');
            Route::delete('/options/{option}', [MasterOptionController::class, 'destroy'])->whereNumber('option')->name('destroy');
        });

        // Location Master — address reference only, C-02 (locations.manage).
        Route::middleware('can:locations.manage')->prefix('locations')->name('locations.')->group(function (): void {
            Route::get('/', [LocationController::class, 'index'])->name('index');
            Route::get('/create', [LocationController::class, 'create'])->name('create');
            Route::post('/', [LocationController::class, 'store'])->name('store');
            Route::get('/import', [LocationImportController::class, 'create'])->name('import');
            Route::post('/import', [LocationImportController::class, 'store'])->middleware('throttle:10,1')->name('import.store');
            Route::get('/import/template', [LocationImportController::class, 'template'])->name('import.template');
            Route::get('/{location}/edit', [LocationController::class, 'edit'])->whereNumber('location')->name('edit');
            Route::put('/{location}', [LocationController::class, 'update'])->whereNumber('location')->name('update');
            Route::post('/{location}/status', [LocationController::class, 'status'])->whereNumber('location')->name('status');
            Route::delete('/{location}', [LocationController::class, 'destroy'])->whereNumber('location')->name('destroy');
        });

        // Membership plans and fees, SRS §7 (plans.manage).
        Route::middleware('can:plans.manage')->prefix('plans')->name('plans.')->group(function (): void {
            Route::get('/', [MembershipPlanController::class, 'index'])->name('index');
            Route::get('/create', [MembershipPlanController::class, 'create'])->name('create');
            Route::post('/', [MembershipPlanController::class, 'store'])->name('store');
            Route::get('/{plan}/edit', [MembershipPlanController::class, 'edit'])->whereNumber('plan')->name('edit');
            Route::put('/{plan}', [MembershipPlanController::class, 'update'])->whereNumber('plan')->name('update');
            Route::post('/{plan}/status', [MembershipPlanController::class, 'status'])->whereNumber('plan')->name('status');
            Route::delete('/{plan}', [MembershipPlanController::class, 'destroy'])->whereNumber('plan')->name('destroy');
        });

        // Payments, SRS §7 (payments.view; reconcile / refund records need their own permission).
        Route::middleware('can:payments.view')->prefix('payments')->name('payments.')->group(function (): void {
            Route::get('/', [AdminPaymentController::class, 'index'])->name('index');
            Route::get('/report', [AdminPaymentController::class, 'report'])->name('report');
            Route::get('/{transaction}', [AdminPaymentController::class, 'show'])->whereNumber('transaction')->name('show');
            Route::get('/{transaction}/receipt.pdf', [AdminPaymentController::class, 'receipt'])->whereNumber('transaction')->name('receipt');
            Route::post('/{transaction}/reconcile', [AdminPaymentController::class, 'reconcile'])->whereNumber('transaction')
                ->middleware(['can:payments.reconcile', 'throttle:30,1'])->name('reconcile');
            Route::post('/{transaction}/refunds', [PaymentRefundController::class, 'store'])->whereNumber('transaction')
                ->middleware('can:payments.refund_record')->name('refunds.store');
        });

        // Verification queue and decisions (Phase 8). MemberPolicy = permission + assignment.
        Route::prefix('verification')->name('verification.')->group(function (): void {
            Route::get('/', [VerificationController::class, 'index'])->middleware('can:viewQueue,'.Member::class)->name('index');
            Route::get('/{member}', [VerificationController::class, 'show'])->whereNumber('member')->middleware('can:view,member')->name('show');
            Route::post('/{member}/assign', [VerificationController::class, 'assign'])->whereNumber('member')->middleware('can:assignVerifier,member')->name('assign');
            Route::delete('/{member}/assign/{assignment}', [VerificationController::class, 'unassign'])->whereNumber(['member', 'assignment'])->middleware('can:assignVerifier,member')->name('unassign');
            Route::post('/{member}/start', [VerificationController::class, 'start'])->whereNumber('member')->middleware('can:verify,member')->name('start');
            Route::post('/{member}/documents/{document}/review', [VerificationController::class, 'reviewDocument'])->whereNumber(['member', 'document'])->middleware('can:verify,member')->name('documents.review');
            Route::post('/{member}/approve', [VerificationController::class, 'approve'])->whereNumber('member')->middleware('can:approve,member')->name('approve');
            Route::post('/{member}/reject', [VerificationController::class, 'reject'])->whereNumber('member')->middleware('can:reject,member')->name('reject');
        });

        // Nomination review (Phase 15). NominationPolicy = permission + assignment; the list is scoped by AssignmentService.
        Route::prefix('nominations')->name('nominations.')->group(function (): void {
            Route::get('/', [AdminNominationController::class, 'index'])->middleware('can:viewAny,'.Nomination::class)->name('index');
            Route::get('/{nomination}', [AdminNominationController::class, 'show'])->whereNumber('nomination')->middleware('can:view,nomination')->name('show');
            Route::get('/{nomination}/photo', [AdminNominationController::class, 'photo'])->whereNumber('nomination')->middleware('can:view,nomination')->name('photo');
            Route::get('/{nomination}/documents/{document}', [AdminNominationController::class, 'document'])->whereNumber(['nomination', 'document'])->middleware('can:viewDocuments,nomination')->name('documents.show');
            Route::post('/{nomination}/assign', [AdminNominationController::class, 'assign'])->whereNumber('nomination')->middleware('can:assignReviewer,nomination')->name('assign');
            Route::delete('/{nomination}/assign/{assignment}', [AdminNominationController::class, 'unassign'])->whereNumber(['nomination', 'assignment'])->middleware('can:assignReviewer,nomination')->name('unassign');
            Route::post('/{nomination}/start', [AdminNominationController::class, 'start'])->whereNumber('nomination')->middleware('can:review,nomination')->name('start');
            Route::post('/{nomination}/check', [AdminNominationController::class, 'check'])->whereNumber('nomination')->middleware('can:review,nomination')->name('check');
            Route::post('/{nomination}/approve', [AdminNominationController::class, 'approve'])->whereNumber('nomination')->middleware('can:approve,nomination')->name('approve');
            Route::post('/{nomination}/reject', [AdminNominationController::class, 'reject'])->whereNumber('nomination')->middleware('can:reject,nomination')->name('reject');
        });

        // Member management (Phase 10). MemberPolicy = permission + scope; the list is scoped by MemberDirectory.
        Route::prefix('members')->name('members.')->group(function (): void {
            Route::get('/', [MemberController::class, 'index'])->middleware('can:viewAny,'.Member::class)->name('index');

            Route::middleware('can:members.export')->prefix('exports')->name('exports.')->group(function (): void {
                Route::get('/', [MemberExportController::class, 'index'])->name('index');
                Route::post('/', [MemberExportController::class, 'store'])->middleware('throttle:10,1')->name('store');
                Route::get('/{uuid}', [MemberExportController::class, 'download'])->whereUuid('uuid')->name('download');
            });

            Route::middleware('can:members.import')->prefix('import')->name('import.')->group(function (): void {
                Route::get('/', [MemberImportController::class, 'create'])->name('create');
                Route::post('/', [MemberImportController::class, 'store'])->middleware('throttle:10,1')->name('store');
                Route::get('/template', [MemberImportController::class, 'template'])->name('template');
                Route::get('/{uuid}', [MemberImportController::class, 'preview'])->whereUuid('uuid')->name('preview');
                Route::post('/{uuid}/confirm', [MemberImportController::class, 'confirm'])->whereUuid('uuid')->middleware('throttle:10,1')->name('confirm');
                Route::delete('/{uuid}', [MemberImportController::class, 'discard'])->whereUuid('uuid')->name('discard');
            });

            Route::get('/{member}', [MemberController::class, 'show'])->whereNumber('member')->middleware('can:view,member')->name('show');
            Route::get('/{member}/edit', [MemberController::class, 'edit'])->whereNumber('member')->middleware('can:edit,member')->name('edit');
            Route::put('/{member}', [MemberController::class, 'update'])->whereNumber('member')->middleware('can:edit,member')->name('update');
            Route::post('/{member}/suspend', [MemberController::class, 'suspend'])->whereNumber('member')->middleware('can:suspend,member')->name('suspend');
            Route::post('/{member}/reactivate', [MemberController::class, 'reactivate'])->whereNumber('member')->middleware('can:reactivate,member')->name('reactivate');
        });

        // Membership cards (Phase 9): permission plus access to the member.
        Route::post('/members/{member}/card/regenerate', [MemberCardController::class, 'regenerate'])->whereNumber('member')->middleware(['can:cards.generate', 'can:view,member'])->name('members.card.regenerate');
        Route::post('/members/{member}/card/revoke', [MemberCardController::class, 'revoke'])->whereNumber('member')->middleware(['can:cards.revoke', 'can:view,member'])->name('members.card.revoke');

        // Applicant documents for verifiers (MemberPolicy::viewDocuments).
        Route::get('/members/{member}/documents/{document}', [AdminMemberDocumentController::class, 'show'])
            ->whereNumber(['member', 'document'])->name('members.documents.show');

        // Two-person approval, SRS §14 (Phase 12). Deciding is checked again in ApprovalService.
        Route::prefix('approvals')->name('approvals.')->group(function (): void {
            Route::get('/', [ApprovalController::class, 'index'])->middleware('can:viewAny,'.ApprovalRequest::class)->name('index');
            Route::get('/{approval}', [ApprovalController::class, 'show'])->whereNumber('approval')->middleware('can:view,approval')->name('show');
            Route::post('/{approval}/approve', [ApprovalController::class, 'approve'])->whereNumber('approval')->middleware(['can:view,approval', 'throttle:30,1'])->name('approve');
            Route::post('/{approval}/reject', [ApprovalController::class, 'reject'])->whereNumber('approval')->middleware(['can:view,approval', 'throttle:30,1'])->name('reject');
        });

        // Settings module skeleton (settings.manage).
        Route::get('/settings', [SettingsController::class, 'index'])->middleware('can:settings.manage')->name('settings.index');
    });
});
