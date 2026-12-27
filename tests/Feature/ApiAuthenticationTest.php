<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const ENVELOPE = [
        'status' => 'gagal',
        'message' => 'belum login atau token tidak valid',
        'data' => null,
    ];

    // There is no `login` route: Laravel's default redirect for non-JSON guests used to 500.
    public function test_unauthenticated_request_without_accept_json_header_returns_401_envelope(): void
    {
        $this->get('/api/pos/orders')
            ->assertStatus(401)
            ->assertExactJson(self::ENVELOPE);
    }

    public function test_invalid_token_without_accept_json_header_returns_401_envelope(): void
    {
        $this->withHeader('Authorization', 'Bearer invalid-token')
            ->get('/api/pos/orders')
            ->assertStatus(401)
            ->assertExactJson(self::ENVELOPE);
    }

    public function test_unauthenticated_json_request_returns_401_envelope(): void
    {
        $this->getJson('/api/pos/orders')
            ->assertStatus(401)
            ->assertExactJson(self::ENVELOPE);
    }
}
