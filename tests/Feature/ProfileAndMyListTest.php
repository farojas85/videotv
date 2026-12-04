<?php

namespace Tests\Feature;

use App\Models\MediaCatalog;
use App\Models\User;
use Database\Seeders\InitialAdminAndProfilesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileAndMyListTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitialAdminAndProfilesSeeder::class);
        $this->user = User::where('email', 'admin@videotv.app')->firstOrFail();
    }

    public function test_can_list_create_and_edit_profiles_up_to_limit(): void
    {
        // Listar perfiles iniciales (2 creados por el seeder)
        $listResponse = $this->actingAs($this->user)->getJson('/api/profiles');
        $listResponse->assertStatus(200)
            ->assertJsonPath('can_create_more', true)
            ->assertJsonCount(2, 'data');

        // Crear un 3er perfil
        $createResponse = $this->actingAs($this->user)->postJson('/api/profiles', [
            'name' => 'Sala Cine 4K',
            'is_kids' => false,
            'pin' => '9876',
            'preferences' => [
                'audio_language' => 'en',
                'subtitle_language' => 'es',
                'autoplay_next_episode' => true,
            ],
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.name', 'Sala Cine 4K')
            ->assertJsonPath('data.has_pin', true)
            ->assertJsonMissingPath('data.pin')
            ->assertJsonPath('data.preferences.audio_language', 'en');

        $newProfileId = $createResponse->json('data.id');

        // Editar el perfil
        $updateResponse = $this->actingAs($this->user)->putJson("/api/profiles/{$newProfileId}", [
            'name' => 'Sala Cine Dolby',
            'is_kids' => true,
            'preferences' => [
                'audio_language' => 'es',
            ],
        ]);

        $updateResponse->assertStatus(200)
            ->assertJsonPath('data.name', 'Sala Cine Dolby')
            ->assertJsonPath('data.is_kids', true)
            ->assertJsonPath('data.preferences.audio_language', 'es');

        // Verificar PIN correcto e incorrecto
        $this->actingAs($this->user)
            ->postJson("/api/profiles/{$newProfileId}/verify-pin", ['pin' => '9876'])
            ->assertStatus(200);

        $this->actingAs($this->user)
            ->postJson("/api/profiles/{$newProfileId}/verify-pin", ['pin' => '0000'])
            ->assertStatus(403);
    }

    public function test_can_toggle_items_in_my_list(): void
    {
        $profile = $this->user->profiles()->firstOrFail();
        $item = MediaCatalog::where('jellyfin_item_id', 'f1a2b3c4d5e67890123456789abcdef3')->firstOrFail();

        // Añadir a Mi Lista
        $addResponse = $this->actingAs($this->user)->postJson('/api/my-list/toggle', [
            'profile_id' => $profile->id,
            'jellyfin_item_id' => $item->jellyfin_item_id,
        ]);

        $addResponse->assertStatus(200)
            ->assertJsonPath('in_my_list', true);

        // Quitar de Mi Lista
        $removeResponse = $this->actingAs($this->user)->postJson('/api/my-list/toggle', [
            'profile_id' => $profile->id,
            'jellyfin_item_id' => $item->jellyfin_item_id,
        ]);

        $removeResponse->assertStatus(200)
            ->assertJsonPath('in_my_list', false);
    }
}
