<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WatchHistory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'watch_history';

    protected $fillable = [
        'profile_id',
        'jellyfin_item_id',
        'position_ticks',
        'position_seconds',
        'percentage',
        'completed',
        'last_watched_at',
    ];

    protected function casts(): array
    {
        return [
            'position_ticks' => 'integer',
            'position_seconds' => 'integer',
            'percentage' => 'float',
            'completed' => 'boolean',
            'last_watched_at' => 'datetime',
        ];
    }

    /**
     * Perfil que registró este progreso.
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    /**
     * Elemento multimedia correspondiente.
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaCatalog::class, 'jellyfin_item_id', 'jellyfin_item_id');
    }
}
