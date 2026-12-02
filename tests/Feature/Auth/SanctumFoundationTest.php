<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 1: authentication foundation — session guard for web,
 * Sanctum bearer tokens for /api/v1 (future Android app).
 */
class SanctumFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum'])
            ->get('/api/v1/__whoami', fn (Request $r) => ApiResponse::success(['id' => $r->user()->id]));
    }

    public function test_valid_token_authenticates_api_request(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('android')->plainTextToken;

        // Sanctum's plain-text token is "{id}|{prefix}{secret}".
        [$tokenId, $secret] = explode('|', $token, 2);
        $this->assertSame((string) $user->tokens()->sole()->id, $tokenId);
        $this->assertStringStartsWith((string) config('sanctum.token_prefix'), $secret);

        $this->withToken($token)->getJson('/api/v1/__whoami')
            ->assertOk()
            ->assertJson(['success' => true, 'data' => ['id' => $user->id]]);
    }

    public function test_missing_or_invalid_token_is_rejected(): void
    {
        $this->getJson('/api/v1/__whoami')->assertUnauthorized();
        $this->withToken('eams_invalid-token')->getJson('/api/v1/__whoami')->assertUnauthorized();
    }

    public function test_web_session_does_not_authenticate_the_api(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->getJson('/api/v1/__whoami')->assertUnauthorized();
    }

    public function test_revoked_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('android');
        $token->accessToken->delete();

        $this->withToken($token->plainTextToken)->getJson('/api/v1/__whoami')->assertUnauthorized();
    }

    public function test_tokens_expire_and_api_is_stateless(): void
    {
        $this->assertSame(10080, config('sanctum.expiration'));
        $this->assertSame([], config('sanctum.guard'));
        $this->assertSame([], config('sanctum.stateful'));
    }
}
