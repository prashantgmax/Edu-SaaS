<?php

namespace App\Providers;

use App\Models\User;
use App\Notifications\WhatsApp\WhatsAppDriver;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Services\Approvals\ApprovalActions;
use App\Services\Elections\PublishElectionAction;
use App\Services\Elections\PublishFinalCandidatesAction;
use App\Services\Payments\Gateway\PaymentGatewayInterface;
use App\Services\Payments\Gateway\RazorpayGateway;
use App\Services\Results\ApproveResultAction;
use App\Services\Results\PublishResultAction;
use App\Services\Results\ResolveTieAction;
use App\Services\Voters\AmendVoterListAction;
use App\Services\Voters\ApproveVoterListAction;
use App\Services\Voters\FreezeVoterListAction;
use App\Services\Voters\PublishVoterListAction;
use App\Services\Voting\Voter\VotingSessionService;
use App\Support\MorphMap;
use App\Support\Pdf\DomPdfRenderer;
use App\Support\Pdf\PdfRenderer;
use App\Support\ProductionGuard;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WhatsAppManager::class);
        $this->app->bind(WhatsAppDriver::class, fn ($app) => $app->make(WhatsAppManager::class)->driver());

        // Two-person approval: the election phases register their actions here (SRS §14).
        $this->app->singleton(ApprovalActions::class, function (): ApprovalActions {
            $actions = new ApprovalActions;
            $actions->registerClass(PublishElectionAction::KEY, PublishElectionAction::class);
            $actions->registerClass(PublishFinalCandidatesAction::KEY, PublishFinalCandidatesAction::class);
            $actions->registerClass(ApproveVoterListAction::KEY, ApproveVoterListAction::class);
            $actions->registerClass(PublishVoterListAction::KEY, PublishVoterListAction::class);
            $actions->registerClass(FreezeVoterListAction::KEY, FreezeVoterListAction::class);
            $actions->registerClass(AmendVoterListAction::KEY, AmendVoterListAction::class);
            $actions->registerClass(ResolveTieAction::KEY, ResolveTieAction::class);
            $actions->registerClass(ApproveResultAction::KEY, ApproveResultAction::class);
            $actions->registerClass(PublishResultAction::KEY, PublishResultAction::class);

            return $actions;
        });

        // PDF engine behind an interface so the C-08 decision can swap it.
        $this->app->bind(PdfRenderer::class, DomPdfRenderer::class);

        // Payment provider (SRS §7, T-04). Only real providers exist here;
        // automated tests fake the HTTP calls, never the gateway outcome.
        $this->app->bind(PaymentGatewayInterface::class, fn ($app) => match ((string) config('payments.gateway')) {
            'razorpay' => new RazorpayGateway((array) config('payments.razorpay', [])),
            default => throw new \InvalidArgumentException('Unknown payment gateway ['.config('payments.gateway').'].'),
        });
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        if ($production) {
            // Fail closed: refuse to run with debug on, log mailers, fake WhatsApp, etc.
            $this->app->make(ProductionGuard::class)->enforce();
            URL::forceScheme('https');
        }

        // Development safety nets: N+1 lazy loading, silently dropped attributes,
        // typos in attribute names all throw outside production.
        Model::shouldBeStrict(! $production);

        // Polymorphic columns store stable keys, never PHP class names; an
        // unmapped model used polymorphically throws.
        Relation::enforceMorphMap(MorphMap::MAP);

        // Block migrate:fresh / db:wipe / migrate:reset in production.
        DB::prohibitDestructiveCommands($production);

        // Pagination links use Bootstrap 5 markup (SRS §21), not Tailwind.
        Paginator::useBootstrapFive();

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        $this->configureAuthentication();
        $this->configureAuthorization();
    }

    /**
     * RBAC (docs/RBAC.md). Abilities that are permission slugs from
     * config/rbac.php ("members.approve", ...) are answered from the user's
     * role. Anything else (policy abilities such as "view", "update") falls
     * through to the model policies, which add assignment scope.
     * There is deliberately NO blanket Super Admin bypass: Super Admin simply
     * holds every permission, and policies apply to them too.
     */
    private function configureAuthorization(): void
    {
        Gate::before(function (mixed $user, string $ability): ?bool {
            if (! $user instanceof User || ! PermissionCatalog::has($ability)) {
                return null;
            }

            return $user->hasPermission($ability);
        });
    }

    /**
     * Password policy and per-IP request limits for authentication endpoints.
     * Per-account throttling and lockout live in PasswordAuthenticator and
     * OtpService (docs/SECURITY.md).
     */
    private function configureAuthentication(): void
    {
        // Technical default (docs/SECURITY.md): 10–128 characters, at least one letter and one digit.
        Password::defaults(fn () => Password::min(10)->max(128)->letters()->numbers());

        // Signing out ends voting (SRS §11.2).
        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                app(VotingSessionService::class)->endAllOf($event->user);
            }
        });

        $byIp = fn (Request $request): string => (string) $request->ip();

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by($byIp($request)));
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(5)->by($byIp($request)));
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($byIp($request)));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(10)->by($byIp($request)));
        // Per account: guessing the current password from a stolen session (see PasswordChangeService).
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(10)->by('password-change:'.($request->user('web')?->getAuthIdentifier() ?? $byIp($request))));
        RateLimiter::for('otp-send', fn (Request $request) => Limit::perMinute(5)->by($byIp($request)));
        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(10)->by($byIp($request)));

        // Voting, per account: voters at one school share an internet address.
        RateLimiter::for('voting', fn (Request $request) => Limit::perMinute(60)->by('voting:'.($request->user()?->getAuthIdentifier() ?? $byIp($request))));
        RateLimiter::for('voting-code', fn (Request $request) => Limit::perMinute(10)->by('voting-code:'.($request->user()?->getAuthIdentifier() ?? $byIp($request))));

        // Public card verification: enough for a counter desk, too slow to guess tokens.
        RateLimiter::for('card-verify', fn (Request $request) => Limit::perMinute(30)->by('card-verify:'.$byIp($request)));

        // Payment gateway webhooks: generous, per source IP (signature-checked anyway).
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by('webhook:'.$byIp($request)));

        // Document uploads: per signed-in account (and per IP as a backstop).
        RateLimiter::for('uploads', fn (Request $request) => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest')),
            Limit::perHour(60)->by('ip:'.$byIp($request)),
        ]);
    }
}
