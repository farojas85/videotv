<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\InitialAdminAndProfilesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitialAdminAndProfilesSeeder::class);
        $this->user = User::where('email', 'admin@videotv.app')->firstOrFail();
    }

    public function test_generates_presigned_upload_url_for_movie_following_jellyfin_structure(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/admin/media/presigned-upload-url', [
            'type' => 'movie',
            'title' => 'Inception',
            'year' => 2010,
            'filename' => 'Inception.mkv',
            'content_type' => 'video/x-matroska',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('method', 'PUT')
            ->assertJsonPath('target_path', 'movies/Inception (2010)/Inception (2010).mkv')
            ->assertJsonPath('jellyfin_spec.library', 'movies')
            ->assertJsonPath('jellyfin_spec.folder', 'Inception (2010)')
            ->assertJsonPath('jellyfin_spec.file', 'Inception (2010).mkv');

        $this->assertNotEmpty($response->json('upload_url'));
    }

    public function test_generates_presigned_upload_url_for_series_episode_following_jellyfin_structure(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/admin/media/presigned-upload-url', [
            'type' => 'show',
            'title' => 'Breaking Bad',
            'year' => 2008,
            'season' => 1,
            'episode' => 1,
            'episode_title' => 'Pilot',
            'filename' => 'raw_episode.mkv',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('method', 'PUT')
            ->assertJsonPath('target_path', 'shows/Breaking Bad (2008)/Season 01/Breaking Bad - S01E01 - Pilot.mkv')
            ->assertJsonPath('jellyfin_spec.library', 'shows')
            ->assertJsonPath('jellyfin_spec.folder', 'Breaking Bad (2008)')
            ->assertJsonPath('jellyfin_spec.file', 'Breaking Bad - S01E01 - Pilot.mkv');
    }

    public function test_notifies_upload_complete_and_triggers_jellyfin_library_refresh(): void
    {
        Http::fake([
            '*/Library/Refresh*' => Http::response([], 204),
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/admin/media/notify-upload-complete', [
            'target_path' => 'movies/Inception (2010)/Inception (2010).mkv',
            'title' => 'Inception',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('jellyfin_refresh_dispatched', true);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/Library/Refresh');
        });
    }

    public function test_sanitizes_invalid_path_characters_in_movie_title(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/admin/media/presigned-upload-url', [
            'type' => 'movie',
            'title' => 'Spider-Man: No Way/Home?',
            'year' => 2021,
            'filename' => 'spider.mkv',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('target_path', 'movies/Spider-Man No WayHome (2021)/Spider-Man No WayHome (2021).mkv');
    }

    public function test_rejects_non_admin_user_for_media_upload_endpoints(): void
    {
        $regularUser = User::factory()->create(['is_admin' => false]);

        $this->actingAs($regularUser)
            ->postJson('/api/admin/media/presigned-upload-url', [
                'type' => 'movie',
                'title' => 'Inception',
                'year' => 2010,
                'filename' => 'Inception.mkv',
            ])
            ->assertStatus(403);

        $this->actingAs($regularUser)
            ->postJson('/api/admin/media/notify-upload-complete', [
                'target_path' => 'movies/Inception (2010)/Inception (2010).mkv',
            ])
            ->assertStatus(403);
    }
}
