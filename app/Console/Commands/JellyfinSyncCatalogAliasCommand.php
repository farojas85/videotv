<?php

namespace App\Console\Commands;

class JellyfinSyncCatalogAliasCommand extends SyncJellyfinCatalogCommand
{
    protected $signature = 'jellyfin:sync-catalog 
                            {--type= : Filtrar sincronización por tipo (Movie, Series)}
                            {--limit= : Límite de elementos a sincronizar}
                            {--force : Forzar actualización completa de metadatos}';

    protected $description = 'Alias de videotv:sync-catalog para sincronizar el catálogo desde Jellyfin Server';
}
