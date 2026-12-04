<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profile extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id',
        'name',
        'avatar_url',
        'is_kids',
        'pin',
        'preferences',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pin',
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'has_pin',
    ];

    protected function casts(): array
    {
        return [
            'is_kids' => 'boolean',
            'pin' => 'hashed',
            'preferences' => 'array',
        ];
    }

    /**
     * Indica si el perfil cuenta con un PIN de control parental configurado sin exponer su valor.
     */
    protected function hasPin(): Attribute
    {
        return Attribute::get(fn (): bool => ! empty($this->attributes['pin'] ?? null));
    }

    /**
     * Usuario propietario del perfil.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Historial de reproducción y progreso.
     */
    public function watchHistory(): HasMany
    {
        return $this->hasMany(WatchHistory::class);
    }

    /**
     * Registros de "Mi Lista" (Watchlist).
     */
    public function myList(): HasMany
    {
        return $this->hasMany(MyList::class);
    }

    /**
     * Medios agregados a favoritos por este perfil.
     */
    public function favoriteMedia(): BelongsToMany
    {
        return $this->belongsToMany(
            MediaCatalog::class,
            'my_list',
            'profile_id',
            'jellyfin_item_id',
            'id',
            'jellyfin_item_id'
        )->withTimestamps()->withPivot('added_at');
    }
}
