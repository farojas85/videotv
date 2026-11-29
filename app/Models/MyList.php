<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MyList extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'my_list';

    protected $fillable = [
        'profile_id',
        'jellyfin_item_id',
        'added_at',
    ];

    protected function casts(): array
    {
        return [
            'added_at' => 'datetime',
        ];
    }

    /**
     * Perfil al que pertenece este favorito.
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    /**
     * Medio asociado en el catálogo.
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaCatalog::class, 'jellyfin_item_id', 'jellyfin_item_id');
    }
}
