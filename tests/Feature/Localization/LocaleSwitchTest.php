<?php

namespace Tests\Feature\Localization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * R-19-09: Hindi / English switching, per-user preference, API Accept-Language.
 */
class LocaleSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_switch_to_hindi_and_page_renders_in_hindi(): void
    {
        $this->from('/')->post('/locale', ['locale' => 'hi'])
            ->assertRedirect('/')
            ->assertSessionHas('locale', 'hi');

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="hi">', false)
            ->assertSee('सदस्यता')
            ->assertHeader('Content-Language', 'hi');
    }

    public function test_switching_back_to_english(): void
    {
        $this->withSession(['locale' => 'hi'])->post('/locale', ['locale' => 'en']);

        $this->get('/')->assertSee('<html lang="en">', false);
    }

    public function test_redirect_never_leaves_the_site(): void
    {
        $this->post('/locale', ['locale' => 'hi'], ['Referer' => 'https://evil.example/phish'])
            ->assertRedirect(route('home'));

        $this->post('/locale', ['locale' => 'hi'], ['Referer' => url('/').'.evil.example/x'])
            ->assertRedirect(route('home'));
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->from('/')->post('/locale', ['locale' => 'fr'])
            ->assertRedirect('/')
            ->assertSessionHasErrors('locale');

        $this->post('/locale', [])->assertSessionHasErrors('locale');
    }

    public function test_signed_in_user_preference_is_saved_and_applied(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)->post('/locale', ['locale' => 'hi']);

        $this->assertSame('hi', $user->fresh()->locale);

        // A new session (no session choice) still gets the saved preference.
        $this->flushSession();
        $this->actingAs($user->fresh())->get('/')->assertSee('<html lang="hi">', false);
    }

    public function test_api_uses_accept_language_header(): void
    {
        Route::middleware('api')->get('/api/v1/__locale-probe', fn () => response()->json(['locale' => app()->getLocale()]));

        $this->getJson('/api/v1/__locale-probe', ['Accept-Language' => 'hi-IN,hi;q=0.9'])
            ->assertOk()
            ->assertJson(['locale' => 'hi'])
            ->assertHeader('Content-Language', 'hi');

        $this->getJson('/api/v1/__locale-probe', ['Accept-Language' => 'en-US'])
            ->assertJson(['locale' => 'en']);

        $this->getJson('/api/v1/__locale-probe')->assertJson(['locale' => 'en']);
    }

    public function test_api_error_messages_are_localized(): void
    {
        $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'hi'])
            ->assertNotFound()
            ->assertJson(['success' => false, 'message' => 'अनुरोधित संसाधन नहीं मिला।']);
    }
}
