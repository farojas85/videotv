<?php

namespace App\Http\Controllers\Api;

use App\Events\PlaybackProgressUpdated;
use App\Http\Controllers\Controller;
use App\Jobs\ReportJellyfinProgressJob;
use App\Models\MediaCatalog;
use App\Models\WatchHistory;
use App\Services\JellyfinClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class StreamController extends Controller
{
    /**
     * Clasificaciones permitidas para perfiles infantiles (Kids).
     *
     * @var list<string>
     */
    protected const KIDS_ALLOWED_RATINGS = ['G', 'TV-Y', 'TV-Y7', 'TV-G', 'PG'];

    public function __construct(
        protected JellyfinClientService $jellyfin
    ) {}

    /**
     * Devuelve el catálogo agrupado para la pantalla Home de VideoTV.
     * Soporta filtrado según el perfil activo (adulto o infantil/kids).
     *
     * GET /api/stream/home
     */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        $profileId = $request->header('X-Profile-Id', $request->query('profile_id'));

        $profile = null;
        if ($profileId && $user) {
            $profile = $user->profiles()->where('id', $profileId)->first();
        } elseif ($user) {
            $profile = $user->profiles()->first();
        }

        $isKids = $profile ? $profile->is_kids : false;
        $audienceKey = $isKids ? 'kids' : 'adult';

        // IDs de elementos en "Mi Lista" para marcar en el frontend
        $myListIds = $profile
            ? $profile->myList()->pluck('jellyfin_item_id')->toArray()
            : [];

        // Secciones globales del catálogo cacheadas en Redis (5 min) por tipo de audiencia
        $globalCatalog = Cache::remember("videotv:home:global:{$audienceKey}", 300, function () use ($isKids) {
            $query = MediaCatalog::query();

            if ($isKids) {
                $query->where(function ($q) {
                    $q->whereIn('rating', self::KIDS_ALLOWED_RATINGS)
                        ->orWhereNull('rating');
                });
            }

            $featured = (clone $query)
                ->latest('synced_at')
                ->limit(5)
                ->get()
                ->toArray();

            $movies = (clone $query)
                ->where('type', 'Movie')
                ->orderByDesc('year')
                ->limit(20)
                ->get()
                ->toArray();

            $series = (clone $query)
                ->where('type', 'Series')
                ->orderByDesc('year')
                ->limit(20)
                ->get()
                ->toArray();

            $genresList = ['Acción', 'Animación', 'Comedia', 'Drama', 'Ciencia Ficción'];
            $byGenre = [];
            foreach ($genresList as $genre) {
                $items = (clone $query)
                    ->whereJsonContains('genres', $genre)
                    ->limit(12)
                    ->get();

                if ($items->isNotEmpty()) {
                    $byGenre[] = [
                        'genre' => $genre,
                        'items' => $items->toArray(),
                    ];
                }
            }

            return [
                'featured' => $featured,
                'movies' => $movies,
                'series' => $series,
                'genres' => $byGenre,
            ];
        });

        // 2. "Seguir viendo" (Watch History pendiente del perfil)
        $continueWatching = [];
        if ($profile) {
            $continueWatching = WatchHistory::with('media')
                ->where('profile_id', $profile->id)
                ->where('completed', false)
                ->where('percentage', '>', 0)
                ->orderByDesc('last_watched_at')
                ->limit(12)
                ->get()
                ->filter(fn ($history) => $history->media !== null)
                ->values()
                ->map(function ($history) {
                    return [
                        'progress_id' => $history->id,
                        'position_seconds' => $history->position_seconds,
                        'position_ticks' => $history->position_ticks,
                        'percentage' => $history->percentage,
                        'last_watched_at' => $history->last_watched_at,
                        'item' => $history->media,
                    ];
                });
        }

        // 3. "Mi Lista" (Favoritos del perfil)
        $myList = [];
        if ($profile) {
            $myList = $profile->favoriteMedia()
                ->orderByDesc('my_list.added_at')
                ->limit(20)
                ->get();
        }

        return response()->json([
            'status' => 'success',
            'profile' => $profile ? [
                'id' => $profile->id,
                'name' => $profile->name,
                'is_kids' => $profile->is_kids,
                'avatar_url' => $profile->avatar_url,
                'preferences' => $profile->preferences,
            ] : null,
            'my_list_ids' => $myListIds,
            'data' => [
                'featured' => $globalCatalog['featured'],
                'continue_watching' => $continueWatching,
                'my_list' => $myList,
                'movies' => $globalCatalog['movies'],
                'series' => $globalCatalog['series'],
                'genres' => $globalCatalog['genres'],
            ],
        ]);
    }

    /**
     * Obtiene los detalles de un ítem, el manifiesto HLS master.m3u8,
     * pistas de audio/subtítulos y referencia al siguiente episodio o contenido.
     *
     * GET /api/stream/{itemId}
     */
    public function show(Request $request, string $itemId): JsonResponse
    {
        $user = $request->user();
        $profileId = $request->header('X-Profile-Id', $request->query('profile_id'));

        $profile = null;
        if ($profileId && $user) {
            $profile = $user->profiles()->where('id', $profileId)->first();
        } elseif ($user) {
            $profile = $user->profiles()->first();
        }

        $media = MediaCatalog::where('jellyfin_item_id', $itemId)->first();

        if (! $media) {
            return response()->json([
                'status' => 'error',
                'message' => 'Contenido no encontrado en el catálogo local.',
            ], 404);
        }

        // Si es perfil kids, validar permiso de edad con la misma lista blanca que home()
        if ($profile && $profile->is_kids) {
            if ($media->rating !== null && ! in_array($media->rating, self::KIDS_ALLOWED_RATINGS, true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Contenido bloqueado por el filtro de control parental infantil.',
                ], 403);
            }
        }

        // Obtener PlaybackInfo dinámico de Jellyfin
        $playbackInfo = null;
        try {
            $playbackInfo = $this->jellyfin->getPlaybackInfo($itemId);
        } catch (\Throwable $e) {
            Log::warning("[StreamController] No se pudo obtener PlaybackInfo en vivo de Jellyfin para {$itemId}: {$e->getMessage()}");
        }

        $audioTracks = [];
        $subtitleTracks = [];
        $playSessionId = $playbackInfo['PlaySessionId'] ?? uniqid('play_');

        // Extraer pistas de la respuesta de Jellyfin o de los metadatos cacheados
        $mediaSources = $playbackInfo['MediaSources'] ?? ($media->metadata['MediaSources'] ?? []);
        $primarySource = ! empty($mediaSources) ? $mediaSources[0] : null;

        if ($primarySource && ! empty($primarySource['MediaStreams'])) {
            foreach ($primarySource['MediaStreams'] as $stream) {
                $type = $stream['Type'] ?? null;
                if ($type === 'Audio') {
                    $audioTracks[] = [
                        'index' => $stream['Index'] ?? count($audioTracks) + 1,
                        'display_title' => $stream['DisplayTitle'] ?? ($stream['Language'] ?? 'Audio'),
                        'language' => $stream['Language'] ?? 'es',
                        'codec' => $stream['Codec'] ?? 'aac',
                        'channels' => $stream['Channels'] ?? 2,
                        'is_default' => $stream['IsDefault'] ?? (count($audioTracks) === 0),
                    ];
                } elseif ($type === 'Subtitle') {
                    $subtitleTracks[] = [
                        'index' => $stream['Index'] ?? count($subtitleTracks) + 10,
                        'display_title' => $stream['DisplayTitle'] ?? ($stream['Language'] ?? 'Subtítulo'),
                        'language' => $stream['Language'] ?? 'es',
                        'codec' => $stream['Codec'] ?? 'vtt',
                        'is_default' => $stream['IsDefault'] ?? false,
                        'is_forced' => $stream['IsForced'] ?? false,
                        'delivery_url' => isset($stream['DeliveryUrl'])
                            ? (str_starts_with($stream['DeliveryUrl'], 'http')
                                ? $stream['DeliveryUrl']
                                : config('jellyfin.url').$stream['DeliveryUrl'])
                            : null,
                    ];
                }
            }
        }

        // Construir URL del manifiesto maestro HLS (priorizando TranscodingUrl de Jellyfin si existe)
        $mediaSourceId = $primarySource['Id'] ?? $itemId;
        if (! empty($primarySource['TranscodingUrl'])) {
            $transcodingPath = $primarySource['TranscodingUrl'];
            $hlsManifestUrl = str_starts_with($transcodingPath, 'http')
                ? $transcodingPath
                : config('jellyfin.url').$transcodingPath;
            if (! str_contains($hlsManifestUrl, 'api_key=')) {
                $separator = str_contains($hlsManifestUrl, '?') ? '&' : '?';
                $hlsManifestUrl .= $separator.'api_key='.urlencode((string) config('jellyfin.api_key'));
            }
        } else {
            $hlsManifestUrl = $this->jellyfin->getMasterPlaylistUrl($itemId, [
                'PlaySessionId' => $playSessionId,
                'MediaSourceId' => $mediaSourceId,
            ]);
        }

        // URL directa de Jellyfin (Direct Play sin transcodificación para MP4/WebM)
        $directStreamUrl = $this->jellyfin->getDirectStreamUrl($itemId, $mediaSourceId);

        // Solo usar URL demo si el ítem es explícitamente un ítem semilla demo
        $fallbackHlsUrl = $media->metadata['DemoHlsUrl'] ?? null;

        // Obtener progreso previo para este perfil si existe
        $watchProgress = null;
        $inMyList = false;
        if ($profile) {
            $watchProgress = WatchHistory::where('profile_id', $profile->id)
                ->where('jellyfin_item_id', $itemId)
                ->first();

            $inMyList = $profile->myList()
                ->where('jellyfin_item_id', $itemId)
                ->exists();
        }

        // Determinar el siguiente episodio o contenido sugerido para el botón "Siguiente episodio"
        $nextEpisodeId = $media->metadata['NextEpisodeId'] ?? null;
        $nextItem = null;
        if ($nextEpisodeId) {
            $nextItem = MediaCatalog::where('jellyfin_item_id', $nextEpisodeId)->first();
        }
        if (! $nextItem) {
            $nextItem = MediaCatalog::where('jellyfin_item_id', '!=', $itemId)
                ->where('type', $media->type)
                ->first()
                ?? MediaCatalog::where('jellyfin_item_id', '!=', $itemId)->first();
        }

        // Notificar a Jellyfin el inicio de la sesión
        $this->jellyfin->reportPlaybackStart($itemId, $playSessionId);

        return response()->json([
            'status' => 'success',
            'data' => [
                'media' => $media,
                'in_my_list' => $inMyList,
                'stream' => [
                    'hls_manifest_url' => $hlsManifestUrl,
                    'direct_stream_url' => $directStreamUrl,
                    'fallback_hls_url' => $fallbackHlsUrl,
                    'play_session_id' => $playSessionId,
                    'container' => $primarySource['Container'] ?? 'mkv',
                    'audio_tracks' => $audioTracks,
                    'subtitle_tracks' => $subtitleTracks,
                ],
                'next_episode' => $nextItem ? [
                    'jellyfin_item_id' => $nextItem->jellyfin_item_id,
                    'title' => $nextItem->title,
                    'type' => $nextItem->type,
                    'overview' => $nextItem->overview,
                    'backdrop_url' => $nextItem->metadata['BackdropImageUrl'] ?? $this->jellyfin->getBackdropImageUrl($nextItem->jellyfin_item_id),
                ] : null,
                'progress' => $watchProgress ? [
                    'position_seconds' => $watchProgress->position_seconds,
                    'position_ticks' => $watchProgress->position_ticks,
                    'percentage' => $watchProgress->percentage,
                    'completed' => $watchProgress->completed,
                    'last_watched_at' => $watchProgress->last_watched_at,
                ] : null,
                'images' => [
                    'primary' => $media->metadata['PrimaryImageUrl'] ?? $this->jellyfin->getPrimaryImageUrl($itemId),
                    'backdrop' => $media->metadata['BackdropImageUrl'] ?? $this->jellyfin->getBackdropImageUrl($itemId),
                ],
            ],
        ]);
    }

    /**
     * Guarda el avance de reproducción en PostgreSQL (watch_history)
     * y lo reporta a Jellyfin vía API.
     *
     * POST /api/progress
     */
    public function updateProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'profile_id' => ['required', 'uuid', 'exists:profiles,id'],
            'jellyfin_item_id' => ['required', 'string', 'size:32', 'exists:media_catalog,jellyfin_item_id'],
            'position_seconds' => ['required', 'numeric', 'min:0'],
            'position_ticks' => ['nullable', 'numeric', 'min:0'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'completed' => ['nullable', 'boolean'],
            'is_paused' => ['nullable', 'boolean'],
            'play_session_id' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        $profile = $user->profiles()->where('id', $validated['profile_id'])->first();
        if (! $profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'El perfil indicado no pertenece a la cuenta autenticada.',
            ], 403);
        }

        $positionSeconds = (int) $validated['position_seconds'];
        $positionTicks = isset($validated['position_ticks'])
            ? (int) $validated['position_ticks']
            : ($positionSeconds * 10000000);

        $percentage = (float) $validated['percentage'];
        $completed = $validated['completed'] ?? ($percentage >= 90.0);
        $isPaused = $validated['is_paused'] ?? false;
        $playSessionId = $validated['play_session_id'] ?? null;

        // 1. Guardar o actualizar en PostgreSQL (watch_history)
        $history = WatchHistory::updateOrCreate(
            [
                'profile_id' => $profile->id,
                'jellyfin_item_id' => $validated['jellyfin_item_id'],
            ],
            [
                'position_seconds' => $positionSeconds,
                'position_ticks' => $positionTicks,
                'percentage' => round($percentage, 2),
                'completed' => $completed,
                'last_watched_at' => now(),
            ]
        );

        // 2. Despachar reporte a Jellyfin y broadcast en Reverb vía cola Redis (no bloquea PHP-FPM)
        ReportJellyfinProgressJob::dispatch(
            $validated['jellyfin_item_id'],
            (int) $positionTicks,
            $completed,
            $isPaused,
            $playSessionId
        );

        event(new PlaybackProgressUpdated(
            $profile->id,
            $validated['jellyfin_item_id'],
            $positionSeconds,
            round($percentage, 2),
            $completed
        ));

        $jellyfinReported = true;

        return response()->json([
            'status' => 'success',
            'message' => 'Progreso actualizado correctamente.',
            'data' => [
                'history_id' => $history->id,
                'profile_id' => $history->profile_id,
                'jellyfin_item_id' => $history->jellyfin_item_id,
                'position_seconds' => $history->position_seconds,
                'position_ticks' => $history->position_ticks,
                'percentage' => $history->percentage,
                'completed' => $history->completed,
                'last_watched_at' => $history->last_watched_at,
                'jellyfin_sync' => $jellyfinReported,
            ],
        ]);
    }
}
