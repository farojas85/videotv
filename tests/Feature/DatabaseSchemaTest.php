<?php

namespace Tests\Feature;

use App\Models\MediaCatalog;
use App\Models\MyList;
use App\Models\User;
use App\Models\WatchHistory;
use Database\Seeders\InitialAdminAndProfilesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_and_profiles_are_seeded(): void
    {
        $this->seed(InitialAdminAndProfilesSeeder::class);

        $user = User::where('email', 'admin@videotv.app')->first();
        $this->assertNotNull($user);
        $this->assertIsArray($user->settings);
        $this->assertEquals('active', $user->subscription_status);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}$/', $user->id);

        $profiles = $user->profiles;
        $this->assertCount(2, $profiles);

        $adult = $profiles->firstWhere('name', 'Principal');
        $this->assertNotNull($adult);
        $this->assertFalse($adult->is_kids);
        $this->assertNull($adult->pin);
        $this->assertIsArray($adult->preferences);
        $this->assertEquals('es', $adult->preferences['audio_language']);

        $kids = $profiles->firstWhere('name', 'Kids');
        $this->assertNotNull($kids);
        $this->assertTrue($kids->is_kids);
        $this->assertTrue($kids->has_pin);
        $this->assertTrue(Hash::check('1234', (string) $kids->pin));
        $this->assertIsArray($kids->preferences);

        // Relaciones con MediaCatalog
        $movie = MediaCatalog::where('jellyfin_item_id', 'a1b2c3d4e5f67890123456789abcdef0')->first();
        $this->assertNotNull($movie);
        $this->assertEquals('Movie', $movie->type);
        $this->assertIsArray($movie->genres);
        $this->assertIsArray($movie->metadata);

        // Watch history
        $history = WatchHistory::where('profile_id', $adult->id)
            ->where('jellyfin_item_id', $movie->jellyfin_item_id)
            ->first();
        $this->assertNotNull($history);
        $this->assertEquals(20.13, $history->percentage);
        $this->assertEquals($movie->jellyfin_item_id, $history->media->jellyfin_item_id);

        // My List
        $myList = MyList::where('profile_id', $adult->id)
            ->where('jellyfin_item_id', $movie->jellyfin_item_id)
            ->first();
        $this->assertNotNull($myList);
        $this->assertEquals($movie->jellyfin_item_id, $myList->media->jellyfin_item_id);
    }
}
