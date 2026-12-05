<?php

namespace Tests\Unit;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_for_returns_plain_token_once_and_stores_only_hash(): void
    {
        $user = User::where('email', 'admin@baraaapps.com')->first();

        ['token' => $token, 'plain' => $plain] = ApiToken::createFor($user, 'اختبار');

        $this->assertEquals(40, strlen($plain));
        $this->assertEquals(ApiToken::hash($plain), $token->token_hash);
        $this->assertNotEquals($plain, $token->token_hash);
        $this->assertTrue($token->isValid());
        $this->assertEquals($user->id, $token->user_id);
    }

    public function test_hash_is_deterministic_sha256(): void
    {
        $this->assertEquals(hash('sha256', 'abc'), ApiToken::hash('abc'));
        $this->assertEquals(64, strlen(ApiToken::hash('x')));
    }

    public function test_revoked_token_is_invalid(): void
    {
        $user = User::where('email', 'admin@baraaapps.com')->first();
        ['token' => $token] = ApiToken::createFor($user, 'اختبار');

        $token->revoke();

        $this->assertTrue($token->isRevoked());
        $this->assertFalse($token->fresh()->isValid());
    }

    public function test_expired_token_is_invalid(): void
    {
        $user = User::where('email', 'admin@baraaapps.com')->first();
        ['token' => $token] = ApiToken::createFor($user, 'اختبار', now()->subDay());

        $this->assertFalse($token->isValid());
    }

    public function test_future_expiry_token_is_valid(): void
    {
        $user = User::where('email', 'admin@baraaapps.com')->first();
        ['token' => $token] = ApiToken::createFor($user, 'اختبار', now()->addMonth());

        $this->assertTrue($token->isValid());
    }
}
