<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MyList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    /**
     * Lista todos los perfiles de la cuenta autenticada (máx. 5).
     * GET /api/profiles
     */
    public function index(Request $request): JsonResponse
    {
        $profiles = $request->user()
            ->profiles()
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'status' => 'success',
            'can_create_more' => $request->user()->canCreateProfile(),
            'data' => $profiles,
        ]);
    }

    /**
     * Crea un nuevo perfil en la cuenta (máximo 5 perfiles estilo Netflix).
     * POST /api/profiles
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->canCreateProfile()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Has alcanzado el límite máximo de 5 perfiles por cuenta.',
            ], 422);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'avatar_url' => ['nullable', 'string', 'max:500'],
            'is_kids' => ['nullable', 'boolean'],
            'pin' => ['nullable', 'string', 'regex:/^\d{4}$/'],
            'preferences' => ['nullable', 'array'],
        ]);

        $avatarSeed = urlencode($validated['name']);
        $defaultAvatar = "https://api.dicebear.com/7.x/bottts/svg?seed={$avatarSeed}";

        $profile = $user->profiles()->create([
            'name' => $validated['name'],
            'avatar_url' => ! empty($validated['avatar_url']) ? $validated['avatar_url'] : $defaultAvatar,
            'is_kids' => $validated['is_kids'] ?? false,
            'pin' => ! empty($validated['pin']) ? $validated['pin'] : null,
            'preferences' => $validated['preferences'] ?? [
                'audio_language' => 'es',
                'subtitle_language' => 'es',
                'autoplay_next_episode' => true,
                'max_streaming_quality' => '1080p',
            ],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Perfil creado correctamente.',
            'data' => $profile,
        ], 201);
    }

    /**
     * Actualiza un perfil existente de la cuenta.
     * PUT /api/profiles/{id}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profiles()->where('id', $id)->first();

        if (! $profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'Perfil no encontrado o no pertenece a tu cuenta.',
            ], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'avatar_url' => ['nullable', 'string', 'max:500'],
            'is_kids' => ['nullable', 'boolean'],
            'pin' => ['nullable', 'string', 'regex:/^\d{4}$/'],
            'clear_pin' => ['nullable', 'boolean'],
            'preferences' => ['nullable', 'array'],
        ]);

        $pinValue = $profile->pin;
        if (! empty($validated['clear_pin'])) {
            $pinValue = null;
        } elseif (array_key_exists('pin', $validated) && ! empty($validated['pin'])) {
            $pinValue = $validated['pin'];
        }

        $profile->update([
            'name' => $validated['name'],
            'avatar_url' => $validated['avatar_url'] ?? $profile->avatar_url,
            'is_kids' => $validated['is_kids'] ?? $profile->is_kids,
            'pin' => $pinValue,
            'preferences' => isset($validated['preferences'])
                ? array_merge($profile->preferences ?? [], $validated['preferences'])
                : $profile->preferences,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Perfil actualizado correctamente.',
            'data' => $profile->fresh(),
        ]);
    }

    /**
     * Elimina un perfil de la cuenta (siempre que exista más de 1).
     * DELETE /api/profiles/{id}
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        if ($user->profiles()->count() <= 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'No puedes eliminar el único perfil de la cuenta.',
            ], 422);
        }

        $profile = $user->profiles()->where('id', $id)->first();

        if (! $profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'Perfil no encontrado.',
            ], 404);
        }

        $profile->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Perfil eliminado correctamente.',
        ]);
    }

    /**
     * Verifica el PIN de 4 dígitos de un perfil.
     * POST /api/profiles/{id}/verify-pin
     */
    public function verifyPin(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string'],
        ]);

        $profile = $request->user()->profiles()->where('id', $id)->first();

        if (! $profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'Perfil no encontrado.',
            ], 404);
        }

        if ($profile->pin && ! Hash::check($validated['pin'], $profile->pin)) {
            return response()->json([
                'status' => 'error',
                'message' => 'PIN incorrecto.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'PIN verificado.',
        ]);
    }

    /**
     * Agrega o elimina un contenido de "Mi Lista" para el perfil indicado.
     * POST /api/my-list/toggle
     */
    public function toggleMyList(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'profile_id' => ['required', 'uuid', 'exists:profiles,id'],
            'jellyfin_item_id' => ['required', 'string', 'size:32', 'exists:media_catalog,jellyfin_item_id'],
        ]);

        $profile = $request->user()->profiles()->where('id', $validated['profile_id'])->first();

        if (! $profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'El perfil no pertenece al usuario autenticado.',
            ], 403);
        }

        $existing = MyList::where('profile_id', $profile->id)
            ->where('jellyfin_item_id', $validated['jellyfin_item_id'])
            ->first();

        if ($existing) {
            $existing->delete();
            $inMyList = false;
            $message = 'Eliminado de Mi Lista.';
        } else {
            MyList::create([
                'profile_id' => $profile->id,
                'jellyfin_item_id' => $validated['jellyfin_item_id'],
                'added_at' => now(),
            ]);
            $inMyList = true;
            $message = 'Añadido a Mi Lista.';
        }

        return response()->json([
            'status' => 'success',
            'in_my_list' => $inMyList,
            'message' => $message,
        ]);
    }
}
