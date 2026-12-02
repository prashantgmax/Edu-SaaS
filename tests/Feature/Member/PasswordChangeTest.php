<?php

namespace Tests\Feature\Member;

use App\Models\LoginLog;
use App\Models\User;
use App\Services\Auth\PasswordChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Roadmap Phase 11 "Password change" (SRS §6 Password Management).
 */
class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->withMobile()->create(['email' => 'member@example.org', 'password' => 'Teacher2026pass']);
    }

    /**
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return array_merge(['current_password' => 'Teacher2026pass', 'password' => 'NewSecret2027pass', 'password_confirmation' => 'NewSecret2027pass'], $overrides);
    }

    private function login(string $password = 'Teacher2026pass'): void
    {
        $this->post('/login', ['identifier' => 'member@example.org', 'password' => $password])->assertRedirect(route('member.dashboard'));
    }

    public function test_the_password_changes_and_this_session_continues(): void
    {
        $this->login();

        $this->put('/member/password', $this->form())->assertRedirect(route('member.password.edit'))->assertSessionHas('status', __('member.password.changed'));

        $this->assertTrue(Hash::check('NewSecret2027pass', $this->user->fresh()->password));
        $this->assertNotNull($this->user->fresh()->password_changed_at);
        $this->get('/member')->assertOk();
        $this->get('/member/profile')->assertOk();

        $this->post('/logout');
        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])->assertSessionHasErrors('identifier');
        $this->login('NewSecret2027pass');
    }

    public function test_the_session_gets_a_new_id_and_the_old_one_is_destroyed(): void
    {
        $session = app('session')->driver();
        $session->start();
        $session->put('kept', 'value');
        $session->save();
        $old = $session->getId();
        $request = Request::create('/member/password', 'PUT');
        $request->setLaravelSession($session);

        app(PasswordChangeService::class)->change($this->user, 'Teacher2026pass', 'NewSecret2027pass', $request);

        $this->assertNotSame($old, $session->getId());
        $this->assertSame('', (string) $session->getHandler()->read($old), 'A stolen old session id is worthless.');
        $this->assertSame('value', $session->get('kept'));
    }

    public function test_every_other_session_remember_cookie_and_token_ends(): void
    {
        config(['session.driver' => 'database']);
        foreach (['other-session-1', 'other-session-2'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);
        }
        $stranger = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'stranger', 'user_id' => $stranger->id, 'payload' => '', 'last_activity' => time()]);
        $this->user->createToken('android');
        $stranger->createToken('android');
        $remember = $this->user->fresh()->remember_token;
        config(['session.driver' => 'array']);
        $this->login();
        config(['session.driver' => 'database']);

        $this->put('/member/password', $this->form())->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['other-session-1', 'other-session-2'])->count());
        $this->assertSame(1, DB::table('sessions')->where('id', 'stranger')->count());
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertSame(1, $stranger->tokens()->count());
        $this->assertNotSame($remember, $this->user->fresh()->remember_token);
    }

    public function test_another_device_is_signed_out_even_without_database_sessions(): void
    {
        $this->login();
        $this->get('/member')->assertOk();

        // The password changes elsewhere: the stored hash no longer matches.
        $this->user->fresh()->forceFill(['password' => 'ChangedElsewhere2027'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/member')->assertRedirect(route('login'));
    }

    public function test_the_current_password_is_required_and_must_be_right(): void
    {
        $this->login();
        $this->put('/member/password', $this->form(['current_password' => '']))->assertSessionHasErrors('current_password');
        $this->put('/member/password', $this->form(['current_password' => 'WrongPassword2026']))->assertSessionHasErrors(['current_password' => __('member.password.wrong')]);

        $this->assertTrue(Hash::check('Teacher2026pass', $this->user->fresh()->password));
        $log = LoginLog::query()->where('event', 'failure')->sole();
        $this->assertSame('wrong_current_password', $log->reason);
        $this->assertSame($this->user->id, $log->user_id);
    }

    public function test_the_new_password_follows_the_password_rules(): void
    {
        $this->login();
        foreach ([
            ['password' => 'short1', 'password_confirmation' => 'short1'],
            ['password' => 'onlyletterslong', 'password_confirmation' => 'onlyletterslong'],
            ['password' => '1234567890123', 'password_confirmation' => '1234567890123'],
            ['password_confirmation' => 'Different2027pass'],
            ['password' => 'Teacher2026pass', 'password_confirmation' => 'Teacher2026pass'],
            ['password' => '', 'password_confirmation' => ''],
        ] as $bad) {
            RateLimiter::clear('password-change:'.$this->user->id);
            $this->put('/member/password', $this->form($bad))->assertSessionHasErrors('password');
        }
        $this->assertTrue(Hash::check('Teacher2026pass', $this->user->fresh()->password));
    }

    public function test_guessing_the_current_password_is_limited_per_account(): void
    {
        $this->login();
        for ($i = 0; $i < PasswordChangeService::MAX_ATTEMPTS; $i++) {
            $this->put('/member/password', $this->form(['current_password' => 'WrongPassword'.$i]))->assertSessionHasErrors(['current_password' => __('member.password.wrong')]);
        }

        // Now even the right one is refused, from any address.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])->put('/member/password', $this->form())
            ->assertSessionHasErrors(['current_password' => __('member.password.throttled', ['minutes' => 15])]);
        $this->assertTrue(Hash::check('Teacher2026pass', $this->user->fresh()->password));

        $this->travel(16)->minutes();
        $this->put('/member/password', $this->form())->assertSessionHas('status', __('member.password.changed'));
    }

    public function test_the_change_is_logged_without_any_password(): void
    {
        $this->login();
        $this->put('/member/password', $this->form());

        $log = LoginLog::query()->where('event', 'password_changed')->sole();
        $this->assertSame([$this->user->id, 'web'], [$log->user_id, $log->guard]);
        foreach (LoginLog::query()->get() as $entry) {
            $this->assertStringNotContainsString('2027pass', json_encode($entry->getAttributes()));
            $this->assertStringNotContainsString('2026pass', json_encode($entry->getAttributes()));
        }
    }

    public function test_a_password_is_never_echoed_back(): void
    {
        $this->login();
        $this->from('/member/password')->followingRedirects()->put('/member/password', $this->form(['current_password' => 'WrongPassword2026']))
            ->assertOk()->assertSee(__('member.password.wrong'))->assertDontSee('WrongPassword2026')->assertDontSee('NewSecret2027pass');
    }
}
