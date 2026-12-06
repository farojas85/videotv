<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoadTestSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $genresPool = ['Acción', 'Animación', 'Comedia', 'Drama', 'Ciencia Ficción'];
        $ratingsPool = ['G', 'PG', 'PG-13', 'R', 'TV-MA'];

        // 1. 1,000 items in media_catalog
        $mediaRows = [];
        $itemIds = [];
        for ($i = 1; $i <= 1000; $i++) {
            $id = str_pad(dechex($i), 32, '0', STR_PAD_LEFT);
            $itemIds[] = $id;
            $type = $i <= 700 ? 'Movie' : 'Series';
            $g1 = $genresPool[$i % count($genresPool)];
            $g2 = $genresPool[($i + 2) % count($genresPool)];
            $rating = $ratingsPool[$i % count($ratingsPool)];

            $mediaRows[] = [
                'jellyfin_item_id' => $id,
                'title' => "{$type} LoadTest #{$i}",
                'overview' => "Descripción sintética de prueba de carga para el título #{$i} del catálogo VideoTV.",
                'year' => 2000 + ($i % 26),
                'rating' => $rating,
                'genres' => json_encode([$g1, $g2]),
                'type' => $type,
                'metadata' => json_encode([
                    'PrimaryImageUrl' => "https://images.unsplash.com/photo-1574375927938-d5a98e8ffe85?w=400&i={$i}",
                    'BackdropImageUrl' => "https://images.unsplash.com/photo-1574375927938-d5a98e8ffe85?w=1200&i={$i}",
                    'MediaSources' => [[
                        'Id' => $id,
                        'Container' => 'mp4',
                        'Bitrate' => 8000000,
                        'MediaStreams' => [
                            ['Index' => 1, 'Type' => 'Audio', 'Codec' => 'aac', 'Language' => 'es', 'DisplayTitle' => 'Español (Stereo)', 'Channels' => 2, 'IsDefault' => true],
                            ['Index' => 2, 'Type' => 'Subtitle', 'Codec' => 'vtt', 'Language' => 'es', 'DisplayTitle' => 'Español', 'IsDefault' => false, 'IsForced' => false],
                        ],
                    ]],
                ]),
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($mediaRows, 250) as $chunk) {
            DB::table('media_catalog')->upsert(
                $chunk,
                ['jellyfin_item_id'],
                ['title', 'overview', 'year', 'rating', 'genres', 'type', 'metadata', 'synced_at', 'updated_at']
            );
        }

        // 2. 500 users + 2 profiles each + watch_history + my_list + Sanctum tokens
        $passwordHash = Hash::make('loadtest123');
        $tokensExport = [];

        DB::transaction(function () use ($now, $passwordHash, $itemIds, &$tokensExport) {
            // Limpiar usuarios loadtest previos si existieran
            $existingIds = DB::table('users')->where('email', 'like', 'loadtest%@videotv.app')->pluck('id');
            if ($existingIds->isNotEmpty()) {
                DB::table('personal_access_tokens')->whereIn('tokenable_id', $existingIds)->delete();
                DB::table('users')->whereIn('id', $existingIds)->delete();
            }

            $userRows = [];
            $profileRows = [];
            $historyRows = [];
            $myListRows = [];
            $tokenRows = [];

            for ($u = 1; $u <= 500; $u++) {
                $userId = (string) Str::uuid7();
                $email = "loadtest{$u}@videotv.app";
                $userRows[] = [
                    'id' => $userId,
                    'name' => "Load User {$u}",
                    'email' => $email,
                    'password' => $passwordHash,
                    'subscription_status' => 'active',
                    'is_admin' => false,
                    'settings' => json_encode(['theme' => 'dark']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $adultProfileId = (string) Str::uuid7();
                $kidsProfileId = (string) Str::uuid7();

                $profileRows[] = [
                    'id' => $adultProfileId,
                    'user_id' => $userId,
                    'name' => 'Principal',
                    'avatar_url' => 'https://api.dicebear.com/7.x/bottts/svg?seed=Principal',
                    'is_kids' => false,
                    'pin' => null,
                    'preferences' => json_encode(['audio_language' => 'es']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $profileRows[] = [
                    'id' => $kidsProfileId,
                    'user_id' => $userId,
                    'name' => 'Kids',
                    'avatar_url' => 'https://api.dicebear.com/7.x/bottts/svg?seed=Kids',
                    'is_kids' => true,
                    'pin' => null,
                    'preferences' => json_encode(['audio_language' => 'es']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // 3 watch_history rows + 2 my_list rows per user
                for ($w = 0; $w < 3; $w++) {
                    $itemId = $itemIds[($u * 3 + $w) % 1000];
                    $historyRows[] = [
                        'id' => (string) Str::uuid7(),
                        'profile_id' => $adultProfileId,
                        'jellyfin_item_id' => $itemId,
                        'position_seconds' => 300 + $w * 120,
                        'position_ticks' => (300 + $w * 120) * 10000000,
                        'percentage' => 25.5 + $w * 10,
                        'completed' => false,
                        'last_watched_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                for ($m = 0; $m < 2; $m++) {
                    $itemId = $itemIds[($u * 5 + $m) % 1000];
                    $myListRows[] = [
                        'id' => (string) Str::uuid7(),
                        'profile_id' => $adultProfileId,
                        'jellyfin_item_id' => $itemId,
                        'added_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Mint Sanctum token directly
                $plainSecret = Str::random(40);
                $tokenRows[] = [
                    'tokenable_type' => User::class,
                    'tokenable_id' => $userId,
                    'name' => 'loadtest_token',
                    'token' => hash('sha256', $plainSecret),
                    'abilities' => json_encode(['*']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $tokensExport[] = [
                    'email' => $email,
                    'profile_id' => $adultProfileId,
                    'plain_secret' => $plainSecret,
                ];
            }

            foreach (array_chunk($userRows, 250) as $c) {
                DB::table('users')->insert($c);
            }
            foreach (array_chunk($profileRows, 250) as $c) {
                DB::table('profiles')->insert($c);
            }
            foreach (array_chunk($historyRows, 250) as $c) {
                DB::table('watch_history')->insert($c);
            }
            foreach (array_chunk($myListRows, 250) as $c) {
                DB::table('my_list')->insert($c);
            }
            foreach (array_chunk($tokenRows, 250) as $c) {
                DB::table('personal_access_tokens')->insert($c);
            }

            // Map auto-increment IDs back to "<id>|<plain_secret>" format required by Sanctum
            $insertedTokens = DB::table('personal_access_tokens')
                ->where('name', 'loadtest_token')
                ->whereIn('tokenable_id', array_column($userRows, 'id'))
                ->orderBy('id')
                ->pluck('id', 'tokenable_id');

            foreach ($tokensExport as $idx => &$entry) {
                $uid = $userRows[$idx]['id'];
                $entry['token'] = $insertedTokens[$uid].'|'.$entry['plain_secret'];
                unset($entry['plain_secret']);
            }
        });

        @mkdir(base_path('benchmarks'), 0755, true);
        file_put_contents(
            base_path('benchmarks/loadtest_users.json'),
            json_encode($tokensExport, JSON_PRETTY_PRINT)
        );
        file_put_contents(
            base_path('benchmarks/loadtest_items.json'),
            json_encode(array_slice($itemIds, 0, 200), JSON_PRETTY_PRINT)
        );

        $this->command?->info('LoadTestSeeder completado: 1,000 videos, 500 usuarios, 1,000 perfiles y tokens exportados en benchmarks/loadtest_users.json.');
    }
}
