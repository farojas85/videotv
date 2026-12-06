# Informe Técnico — VideoTV

**Repositorio:** `https://github.com/ilandbz/videotv`  
**Fecha:** 2026-12-06  
**Alcance:** Revisión arquitectónica (Laravel PHP vs Laravel Go / Laravel Rust) y Code Review de API backend (`app/Http/Controllers/Api/`, `app/Models/Profile.php`, `routes/api.php`).

---

## Parte 1: Análisis Arquitectónico (Laravel PHP vs Laravel Go / Laravel Rust)

### 1. Responsabilidades actuales

El backend sigue un estilo **MVC / Transaction Script con Active Record** (Eloquent) apoyado en un Gateway externo (`JellyfinClientService`):

| Componente | Responsabilidad observada | Evidencia |
| :--- | :--- | :--- |
| **Ruteo y Auth** | API REST con Sanctum (`auth:sanctum`), throttling en login y Gate `manage-media` | `routes/api.php:14-53`, `app/Providers/AppServiceProvider.php:24` |
| **Controladores (`Api/`)** | Validación HTTP, reglas de negocio (límite de 5 perfiles, filtro Kids por rating, armado de rutas R2/Jellyfin), consultas Eloquent y respuesta JSON | `StreamController.php:32-120`, `ProfileController.php:35-75`, `AdminMediaUploadController.php:33-115` |
| **Gateway externo** | Cliente HTTP hacia Jellyfin REST API (autenticación `MediaBrowser`, reintentos, manejo de errores con `JellyfinApiException`) | `app/Services/JellyfinClientService.php:13-111` |
| **Sincronización CLI** | Comando `videotv:sync-catalog` que consulta Jellyfin y hace `upsert` hacia PostgreSQL | `app/Console/Commands/SyncJellyfinCatalogCommand.php:17-80` |
| **Frontend SPA** | Vue 3 + Pinia + Vite + HLS.js servido desde `welcome.blade.php` y `public/build/` | `routes/web.php:5-7` |

### 2. ¿Conviene mantener Laravel PHP o migrar a Laravel Go / Laravel Rust?

En la arquitectura actual del proyecto:
- **El I/O pesado de video** (transcodificación y entrega HLS) lo resuelve **Jellyfin** (`deploy/docker-compose.yml:25-41`).
- **La subida de archivos grandes** va directo del navegador a **Cloudflare R2** mediante Presigned URLs (`AdminMediaUploadController.php:94-119`).
- **Laravel** solo atiende API JSON ligera (auth, perfiles, catálogo, progreso cada 15s y firma S3).

| Criterio | Laravel 13 (PHP 8.4) actual | Laravel Go (beta, dic 2026) | Laravel Rust (beta, dic 2026) |
| :--- | :--- | :--- | :--- |
| **Estado y riesgo** | **Estable / Producción.** Funciona con Sanctum, Eloquent JSONB y `league/flysystem-aws-s3-v3`. | **Beta recién lanzada.** Posibles *breaking changes* y ecosistema aún madurando. | **Beta recién lanzada.** Riesgo de beta + mayor fricción de compilación/tipos. |
| **Huella en Docker** | Requiere `php-fpm` + `nginx`. | **Binario único** sobre `net/http`; reduce contenedores. | **Binario único** sobre Tokio/Axum; mínimo consumo de RAM. |
| **Adecuación actual** | **Óptima.** El cuello de botella no está en PHP porque el video no pasa por Laravel. | **Buena opción experimental** si buscas binario único en un VPS pequeño. | **Sobredimensionado (YAGNI)** para CRUD + proxy REST salvo latencia extrema. |

**Recomendación arquitectónica:** Mantener **Laravel 13 (PHP 8.4)** para producción y optimizar el cacheo/queries en `StreamController::home()`. Considerar **Laravel Go** solo como experimento paralelo (o futuro sidecar de proxy HLS autenticado) hasta que salga de beta.

---

## Parte 2: Code Review Report

### Scope reviewed

- **Target:** `app/Http/Controllers/Api/`, `app/Models/Profile.php`, `routes/api.php`
- **Base / revision:** `HEAD`
- **Mode:** `review` (solo lectura)
- **Not reviewed:** Vistas Vue (`resources/js/`) y migraciones SQL en detalle

### Verdict

**`request changes`**

El backend es limpio y legible, pero presenta fricción de rendimiento en el endpoint principal (`StreamController::home()`), dos brechas de seguridad (exposición de `JELLYFIN_API_KEY` en URLs devueltas al cliente y falta de rate-limiting en verificación de PIN) y una inconsistencia de filtrado Kids entre carruseles.

### Findings

| # | Severity | Location (`file:line`) | Principle or smell | Problem | Suggested fix |
|---|----------|------------------------|--------------------|---------|---------------|
| 1 | **major** | `app/Http/Controllers/Api/StreamController.php:243-246` | Security / Boundary leak | `show()` concatena `config('jellyfin.api_key')` (clave maestra de Jellyfin) en `hls_manifest_url` enviado al navegador. Cualquier usuario autenticado puede extraer la API key maestra inspeccionando la respuesta JSON. | Servir el stream detrás de un proxy autenticado (Nginx/Laravel) o emitir tokens de sesión de usuario Jellyfin de alcance limitado en lugar de la API key maestra. |
| 2 | **major** | `routes/api.php:33`, `app/Http/Controllers/Api/ProfileController.php:162-188` | Security / Fail fast | `POST /api/profiles/{id}/verify-pin` carece de `throttle` (a diferencia de `/auth/login`). Un PIN de 4 dígitos (10,000 combinaciones) queda expuesto a fuerza bruta desde una sesión activa. | Añadir `->middleware('throttle:5,1')` a la ruta `verify-pin`. |
| 3 | **major** | `app/Http/Controllers/Api/StreamController.php:63-130` | Performance / Query fan-out | `home()` ejecuta ~10 queries secuenciales por petición (`featured`, `WatchHistory::with('media')`, `myList`, `favoriteMedia`, `movies`, `series` y un bucle `foreach ($genresList)` con 5 `whereJsonContains` separados). Alto fan-out en el endpoint más visitado. | Cachear las secciones globales del catálogo (`featured`, `movies`, `series`, `genres`) con `Cache::remember` e invalidar al correr `videotv:sync-catalog`. |
| 4 | **major** | `app/Http/Controllers/Api/StreamController.php:50-55`, `71-99` | Correctness / DRY | El filtro `KIDS_ALLOWED_RATINGS` se aplica a `$query`, pero **no** a `continue_watching` (`WatchHistory::with('media')`) ni a `my_list` (`$profile->favoriteMedia()`). Además, `orWhereNull('rating')` deja pasar ítems sin clasificación al perfil infantil. | Extraer un scope `scopeAllowedForProfile` en `MediaCatalog` y aplicarlo de forma uniforme a todas las secciones de `home()`. |
| 5 | **minor** | `app/Http/Controllers/Api/StreamController.php:58-60`, `95-98` | Redundant query | `home()` consulta `my_list` dos veces: primero `$profile->myList()->pluck('jellyfin_item_id')` y luego `$profile->favoriteMedia()->get()`. | Consolidar en una sola consulta o reutilizar los IDs ya cargados. |
| 6 | **minor** | `app/Http/Controllers/Api/StreamController.php:276-287` | Blocking I/O / Latency | `show()` ejecuta hasta 3 `first()` secuenciales para `nextItem` y luego llama síncronamente a `reportPlaybackStart()` (`timeout=15`, `retries=3` en `JellyfinClientService`), retrasando la entrega de la URL HLS si Jellyfin tarda. | Unificar el fallback de `nextItem` en una query y despachar `reportPlaybackStart()` de forma asíncrona (Job) o con timeout corto. |
| 7 | **minor** | `app/Http/Controllers/Api/AdminMediaUploadController.php:232-235` | Blocking HTTP / Coupling | `syncCatalog()` ejecuta `Artisan::call('videotv:sync-catalog')` dentro del worker HTTP PHP-FPM; con catálogos grandes puede agotar el timeout de FastCGI/Nginx. | Extraer la sincronización a un Job en cola (`QUEUE_CONNECTION=database`) y devolver `202 Accepted` cuando el catálogo crezca. |
| 8 | **minor** | `app/Http/Controllers/Api/AdminMediaUploadController.php:204-205`, `247-248` | DRY | `catalog()` y `syncCatalog()` repiten 2 queries `count()` separadas para `Movie` y `Series`. | Extraer un helper con una sola query `GROUP BY type`. |
| 9 | **minor** | `app/Http/Controllers/Api/ProfileController.php:134-150` | Concurrency / Race condition | `destroy()` verifica `count() <= 1` fuera de una transacción con lock antes de `delete()`; dos peticiones simultáneas podrían eliminar el último perfil. | Envolver en `DB::transaction` con `lockForUpdate()`. |
| 10 | **nit** | `app/Http/Controllers/Api/AuthController.php:38-45`, `60-67` | DRY | `login()` y `user()` duplican el mapeo del array `user`. | Extraer a un método privado `formatUser(User $user)` o `UserResource`. |

### What is done well

- `WatchHistory::with('media')` en `StreamController.php:71` usa eager loading explícito, evitando N+1 por fila en "Seguir viendo".
- `Profile` oculta y hashea correctamente el PIN (`$hidden = ['pin']`, `'pin' => 'hashed'`) y expone `has_pin` mediante accessor (`app/Models/Profile.php:29-55`).
- `JellyfinClientService` centraliza cabeceras, timeouts, reintentos solo en `ConnectionException` / HTTP 5xx y errores tipados con `JellyfinApiException` (`app/Services/JellyfinClientService.php:74-111`).
- Verificación de propiedad del perfil (`$user->profiles()->where('id', ...)`) aplicada consistentemente antes de operar.

### Recommended next refactoring steps

1. **Add rate limiting** en `routes/api.php:33` (`throttle:5,1`).
2. **Extract Query Scope (`scopeAllowedForProfile`)** en `MediaCatalog` y aplicarlo en `StreamController.php:50-99`.
3. **Cache / Consolidate queries** en `StreamController.php:63-130`.
4. **Encapsulate Jellyfin stream proxy** para retirar `api_key=` de `StreamController.php:243-246`.

**Tests recomendados antes de refactorizar:** Pruebas Feature de API para `/api/home` (perfil adulto vs Kids), `/api/profiles/{id}/verify-pin` (rate limit) y `/api/stream/{itemId}` (autorización Kids y formato de respuesta).

### Out-of-scope observations

- `deploy/nginx.conf:14-30` no incluye un bloque `location` proxy hacia `jellyfin:8096`, lo que obliga al cliente a conectarse directamente al puerto `8096` salvo que se añada proxy inverso.
