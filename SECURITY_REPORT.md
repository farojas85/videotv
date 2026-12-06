# Security Audit Report — VideoTV

**Repositorio:** `https://github.com/ilandbz/videotv`  
**Fecha:** 2026-12-06  
**Run ID:** `run-1` · **Perfil:** `quick` *(pasada parcial: 1 ola de cazadores + 1 crítico de cobertura final + 9 verificadores independientes)*  
**Source Ref:** `8524c780ef7dca975e1d2fa76ce8063df93465ae` (`dirty: true`)  
**Política de ejecución:** Solo análisis de código fuente (`method: "source"`). La ejecución local controlada estuvo deshabilitada porque `vendor/bin/phpunit` y `node_modules/` no están presentes y no se verificó sandbox a nivel de SO.

---

## 1. Resumen de Postura de Seguridad

VideoTV combina un backend en **Laravel 13 (Sanctum)**, **PostgreSQL 16**, **Jellyfin Server**, **Cloudflare R2** y un frontend SPA en **Vue 3**. La autenticación básica (`POST /api/auth/login` con `throttle:10,1`), el scoping por propietario (`$request->user()->profiles()->where(...)`) y el hashing/ocultamiento de `Profile::$pin` están bien aplicados.

Sin embargo, se identificaron **9 leads con base en código fuente** (`needs_validation`) que requieren validación en entorno de pruebas o despliegue:
- **0 `confirmed`** (por ausencia de ejecución local acotada).
- **0 `rejected`**.
- **9 `needs_validation`** (sin severidad asignada hasta ser reproducidos/observados).

---

## 2. Tabla de Leads (`NEEDS VALIDATION`)

| # | Título (`fingerprint`) | Traza principal | Bloqueadores |
|---|---|---|---|
| 1 | **Exposición de `JELLYFIN_API_KEY` en URLs de stream enviadas al cliente** (`videotv.stream.jellyfin-api-key-exposure`) | `routes/api.php:41` → `StreamController.php:245` → `JellyfinClientService.php:301,319` → `StreamController.php:295` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente; alcance del key en Jellyfin no observable |
| 2 | **Bypass de control parental Kids vía contenido sin rating, `next_episode` y cambio de perfil sin PIN** (`videotv.stream.kids-parental-control-bypass`) | `routes/api.php:39` → `StreamController.php:53` → `StreamController.php:182` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente |
| 3 | **Bypass de PIN parental y modo Kids vía `PUT`/`DELETE /api/profiles/{id}` sin verificar PIN** (`videotv-profile-pin-bypass-via-update-or-delete`) | `routes/api.php:31` → `ProfileController.php:93` → `ProfileController.php:103,150` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente |
| 4 | **Falta de rate limiting en verificación de PIN de 4 dígitos (`verify-pin`)** (`videotv-verify-pin-missing-rate-limit`) | `routes/api.php:33` → `ProfileController.php:162` → `ProfileController.php:177` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente; reglas WAF/Nginx externas no observables |
| 5 | **Condición de carrera TOCTOU en `ProfileController::store` y `destroy` (límites 1..5 perfiles)** (`videotv-profile-limit-toctou-race`) | `routes/api.php:30` → `ProfileController.php:39` → `ProfileController.php:57` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente |
| 6 | **`episode_title` sin sanitizar y extensión/`Content-Type` sin allowlist en R2 Presigned URLs** (`videotv.admin-media.presigned-upload-key-and-type-validation`) | `routes/api.php:50` → `AdminMediaUploadController.php:87` → `AdminMediaUploadController.php:101` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente; política pública del bucket R2 no observable |
| 7 | **PostgreSQL (5432) y Jellyfin (8096) publicados en `0.0.0.0` con contraseña fallback débil** (`infra:docker-compose:exposed-db-and-jellyfin-ports-with-default-password`) | `deploy/docker-compose.yml:13` → `10` → `38` | `.env` real y reglas de firewall del host/nube no observables desde el repo |
| 8 | **Nginx escucha solo HTTP plano (puerto 80) sin TLS ni cabeceras de seguridad** (`infra:nginx:cleartext-http-without-tls-or-security-headers`) | `deploy/docker-compose.yml:78` → `deploy/nginx.conf:2` | Proxy/CDN TLS externo no observable desde el repo; sandbox SO no disponible |
| 9 | **Seeder aprovisiona y sobrescribe cuenta admin con contraseña fija `'admin123456'`** (`infra:seeder:hardcoded-admin-credentials-overwrite`) | `DatabaseSeeder.php:14` → `InitialAdminAndProfilesSeeder.php:19` → `62` | Sandbox SO no disponible; `vendor/bin/phpunit` ausente; ejecución de `db:seed` en prod no observable |

---

## 3. Detalle Técnico y Planes de Validación

### 3.1 `videotv.stream.jellyfin-api-key-exposure`
- **Causa raíz:** `StreamController::show` (`app/Http/Controllers/Api/StreamController.php:245`) y `JellyfinClientService::getMasterPlaylistUrl` / `getDirectStreamUrl` (`app/Services/JellyfinClientService.php:301,319`) incrustan `config('jellyfin.api_key')` en las URLs devueltas al navegador (`hls_manifest_url`, `direct_stream_url`).
- **Validación local:** Ejecutar Feature Test sobre `GET /api/stream/{itemId}` con un token Sanctum válido y `JELLYFIN_API_KEY` dummy para confirmar que `api_key` aparece en la respuesta JSON.
- **Validación en despliegue:** Verificar si `JELLYFIN_SERVER_URL` es accesible por clientes finales y qué permisos tiene `JELLYFIN_API_KEY` en Jellyfin.

### 3.2 `videotv.stream.kids-parental-control-bypass`
- **Causa raíz:** `StreamController::home` (`50-55, 70-99`) permite `orWhereNull('rating')` y omite filtro Kids en `continue_watching` y `my_list`; `StreamController::show` (`181-188, 279-284`) permite `rating === null` y no filtra `next_episode`; además ambos confían en `X-Profile-Id` / `profile_id` sin verificación de PIN o sesión de perfil en servidor.
- **Validación local:** Feature Test con perfil adulto (con PIN) y perfil Kids comprobando `200 OK` en ítems `rating=null`, `next_episode` adulto y cambio de `X-Profile-Id` sin verificar PIN.
- **Validación en despliegue:** Auditar `media_catalog` en PostgreSQL buscando filas con `rating IS NULL` y confirmar la política de PIN en API.

### 3.3 `videotv-profile-pin-bypass-via-update-or-delete`
- **Causa raíz:** `ProfileController::update` (`app/Http/Controllers/Api/ProfileController.php:93-117`) permite `clear_pin: true`, sobrescribir `pin` y cambiar `is_kids` sin validar el PIN actual ni la contraseña de la cuenta; `ProfileController::destroy` (`130-156`) elimina perfiles protegidos por PIN sin verificar `$profile->pin`.
- **Validación local:** Feature Test enviando `PUT /api/profiles/{id}` con `clear_pin: true` / `is_kids: false` y `DELETE /api/profiles/{id}` sin PIN.
- **Validación en despliegue:** Confirmar si la política del producto exige re-autenticación o PIN actual para mutar/eliminar perfiles.

### 3.4 `videotv-verify-pin-missing-rate-limit`
- **Causa raíz:** `routes/api.php:33` registra `POST /profiles/{id}/verify-pin` sin middleware `throttle` (a diferencia de `/auth/login` en línea 15), y `ProfileController::verifyPin` (`162-188`) no aplica `RateLimiter` sobre PINs de 4 dígitos (`^\d{4}$`).
- **Validación local:** Enviar >20 intentos fallidos seguidos a `POST /api/profiles/{id}/verify-pin` y verificar ausencia de `429 Too Many Requests`.
- **Validación en despliegue:** Revisar reglas de Nginx / Cloudflare / WAF para `/api/profiles/*/verify-pin`.

### 3.5 `videotv-profile-limit-toctou-race`
- **Causa raíz:** `ProfileController::store` (`39, 57`) y `ProfileController::destroy` (`134, 150`) verifican `$user->profiles()->count()` fuera de `DB::transaction` + `lockForUpdate()`.
- **Validación local:** Disparar 5 `POST /api/profiles` concurrentes (con 4 perfiles) y 2 `DELETE` concurrentes (con 2 perfiles) contra PostgreSQL.
- **Validación en despliegue:** Verificar nivel de aislamiento y ausencia de triggers/constraints en BD.

### 3.6 `videotv.admin-media.presigned-upload-key-and-type-validation`
- **Causa raíz:** `AdminMediaUploadController::generatePresignedUrl` sanitiza `title` (`55`), pero concatena `episode_title` sin sanitizar `/` o `..` (`87-90`) y no restringe extensiones ni `content_type` con allowlist (`57-58, 101-110`).
- **Validación local:** Feature Test como usuario `manage-media` enviando `../` en `episode_title` y `.html` / `text/html`.
- **Validación en despliegue:** Revisar si el bucket R2 (`CLOUDFLARE_R2_URL`) es accesible públicamente por HTTP.

### 3.7 `infra:docker-compose:exposed-db-and-jellyfin-ports-with-default-password`
- **Causa raíz:** `deploy/docker-compose.yml:10,14,39,63` publica `5432:5432` y `8096:8096` en `0.0.0.0` con fallback `DB_PASSWORD:-password123@P`.
- **Validación local:** Ejecutar `docker compose -f deploy/docker-compose.yml config` con `.env` vacío.
- **Validación en despliegue:** Revisar `.env` en producción y reglas de firewall/security groups para `5432` y `8096`.

### 3.8 `infra:nginx:cleartext-http-without-tls-or-security-headers`
- **Causa raíz:** `deploy/nginx.conf:2` solo configura `listen 80;` sin bloque SSL `443` ni cabeceras de seguridad, pese a mapear `443:443` en `deploy/docker-compose.yml:80`.
- **Validación local:** Revisar `nginx -T` en contenedor aislado.
- **Validación en despliegue:** Confirmar si un proxy/CDN externo (p. ej. Cloudflare/Traefik) termina TLS delante de `videotv-nginx`.

### 3.9 `infra:seeder:hardcoded-admin-credentials-overwrite`
- **Causa raíz:** `DatabaseSeeder::run` (`database/seeders/DatabaseSeeder.php:14`) invoca sin guarda de entorno a `InitialAdminAndProfilesSeeder`, que usa `User::updateOrCreate` (`19-25`) sobrescribiendo la contraseña de `admin@videotv.app` a `admin123456` y creando el perfil Kids con PIN `1234`.
- **Validación local:** Ejecutar el seeder dos veces tras cambiar la contraseña del admin en BD de pruebas.
- **Validación en despliegue:** Confirmar que `db:seed` no se ejecuta en producción y que la contraseña inicial fue rotada.

---

## 4. Notas de Hardening (No-Findings)

- `config/sanctum.php:53`: `expiration => null` mantiene los tokens válidos indefinidamente; configurar TTL finito.
- `app/Http/Controllers/Api/ProfileController.php:48,95`: Validar `avatar_url` con esquema `https`/`http` (`url:http,https`).
- `app/Http/Controllers/Api/ProfileController.php:197`: `exists:profiles,id` antes del check de propiedad filtra existencia de UUIDs (`422` vs `403`).
- `app/Http/Controllers/Api/AdminMediaUploadController.php:172`: Validar prefijo `movies/` o `shows/` en `notifyUploadComplete` y añadir `throttle` a `/api/admin/media/*`.
- `resources/js/views/HomeView.vue:24`: Escapar `heroBackdropUrl` antes de interpolar en CSS `url('...')`.
- `resources/js/stores/authStore.js:36,51`: Mover credenciales demo de `DEV` a variables de entorno locales; evaluar cookies `HttpOnly` de Sanctum SPA en lugar de `localStorage`.
- `deploy/nginx.conf`: Añadir `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` y `Content-Security-Policy`.

---

## 5. Resumen de Cobertura (`coverage-ledger.json`)

- **Total de unidades:** 9 (`covered`: 2, `candidate`: 4, `deferred`: 3, `blocked`: 0, `out_of_scope`: 0)
- **Diferidas por el crítico final (`quick_profile_final_critic`):**
  1. `app/Console/Commands/SyncJellyfinCatalogCommand.php#handle` (`Injection`)
  2. `routes/api.php#POST /api/progress` (`StreamController::updateProgress`, `Access control`)
  3. `routes/web.php#GET /{any?}` (`resources/views/welcome.blade.php#app`, `Obvious things`)
