<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseGoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_firebase_google_user_gets_a_laravel_api_token(): void
    {
        config(['services.firebase.web_api_key' => 'test-firebase-api-key']);
        Http::fake([
            'identitytoolkit.googleapis.com/*' => Http::response([
                'users' => [[
                    'localId' => 'firebase-user-id',
                    'email' => 'plant@example.com',
                    'emailVerified' => true,
                    'displayName' => 'Plant User',
                    'providerUserInfo' => [['providerId' => 'google.com']],
                ]],
            ]),
        ]);

        $response = $this->postJson('/api/auth/google', ['id_token' => 'firebase-id-token'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Plant User')
            ->assertJsonPath('user.email', 'plant@example.com')
            ->assertJsonStructure(['user', 'token']);

        $this->assertDatabaseHas('users', [
            'name' => 'Plant User',
            'email' => 'plant@example.com',
        ]);

        $this->withToken($response->json('token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('email', 'plant@example.com');

        Http::assertSent(fn ($request) => $request->url() === 'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=test-firebase-api-key');
    }

    public function test_google_sign_in_rejects_unverified_or_non_google_firebase_accounts(): void
    {
        config(['services.firebase.web_api_key' => 'test-firebase-api-key']);
        Http::fake([
            'identitytoolkit.googleapis.com/*' => Http::response([
                'users' => [[
                    'email' => 'plant@example.com',
                    'emailVerified' => false,
                    'providerUserInfo' => [['providerId' => 'password']],
                ]],
            ]),
        ]);

        $this->postJson('/api/auth/google', ['id_token' => 'firebase-id-token'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'A verified Google account is required.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_sign_in_requires_the_firebase_api_key_to_be_configured(): void
    {
        config(['services.firebase.web_api_key' => null]);

        $this->postJson('/api/auth/google', ['id_token' => 'firebase-id-token'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Google sign-in is not configured on the server.');
    }
}
