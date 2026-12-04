<?php

namespace Tests\Feature;

use Database\Seeders\InitialAdminAndProfilesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitialAdminAndProfilesSeeder::class);
    }

    public function test_user_can_login_with_uuid_and_receive_sanctum_token(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@videotv.app',
            'password' => 'admin123456',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.email', 'admin@videotv.app')
            ->assertJsonPath('user.is_admin', true)
            ->assertJsonCount(2, 'profiles');

        $token = $response->json('token');
        $this->assertNotEmpty($token);

        $profiles = $response->json('profiles');
        foreach ($profiles as $profile) {
            $this->assertArrayNotHasKey('pin', $profile);
            $this->assertArrayHasKey('has_pin', $profile);
        }

        $userResponse = $this->withToken($token)->getJson('/api/auth/user');
        $userResponse->assertStatus(200)
            ->assertJsonPath('user.email', 'admin@videotv.app');

        $logoutResponse = $this->withToken($token)->postJson('/api/auth/logout');
        $logoutResponse->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@videotv.app',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }
}
