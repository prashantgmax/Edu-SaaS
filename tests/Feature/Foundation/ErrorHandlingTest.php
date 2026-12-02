<?php

namespace Tests\Feature\Foundation;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 1: JSON envelope for the API, friendly pages for the web,
 * no stack traces or internals when APP_DEBUG=false.
 */
class ErrorHandlingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Route::middleware('api')->prefix('api/v1')->group(function (): void {
            Route::get('__boom', fn () => throw new RuntimeException('SQLSTATE secret internals /var/www/.env'));
            Route::post('__validate', fn (Request $r) => $r->validate(['email' => ['required', 'email']]));
            Route::get('__protected', fn () => 'ok')->middleware('auth:sanctum');
        });

        Route::middleware('web')->get('/__web-boom', fn () => throw new RuntimeException('secret web internals'));
    }

    public function test_api_not_found_uses_envelope(): void
    {
        $this->getJson('/api/v1/nothing-here')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => __('api.not_found')]);
    }

    public function test_api_server_error_hides_internals(): void
    {
        $response = $this->getJson('/api/v1/__boom')
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => __('api.server_error')]);

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('trace', $response->getContent());
    }

    public function test_api_errors_render_as_json_even_without_accept_header(): void
    {
        $this->get('/api/v1/__boom')
            ->assertStatus(500)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson(['success' => false]);
    }

    public function test_api_validation_error_lists_field_errors(): void
    {
        $this->postJson('/api/v1/__validate', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('api.validation_failed'))
            ->assertJsonStructure(['errors' => ['email']]);
    }

    public function test_api_unauthenticated_returns_401_envelope(): void
    {
        $this->getJson('/api/v1/__protected')
            ->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => __('api.unauthenticated')]);
    }

    public function test_api_method_not_allowed(): void
    {
        $this->postJson('/api/v1/__boom')
            ->assertStatus(405)
            ->assertJson(['success' => false, 'message' => __('api.method_not_allowed')]);
    }

    public function test_web_not_found_shows_friendly_bilingual_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee(__('errors.http_404.title'))
            ->assertSee('noindex', false);
    }

    public function test_web_server_error_shows_friendly_page_without_trace(): void
    {
        $response = $this->get('/__web-boom')
            ->assertStatus(500)
            ->assertSee(__('errors.http_500.title'));

        $this->assertStringNotContainsString('secret web internals', $response->getContent());
        $this->assertStringNotContainsString('RuntimeException', $response->getContent());
    }

    public function test_debug_hint_is_only_added_when_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $this->getJson('/api/v1/__boom')
            ->assertStatus(500)
            ->assertJsonPath('debug.exception', RuntimeException::class)
            ->assertJsonMissingPath('debug.trace');
    }
}
