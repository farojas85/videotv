# Informe de Rendimiento, Benchmarks A/B y Capacidad VPS — VideoTV

**Repositorio:** `https://github.com/ilandbz/videotv`  
**Fecha:** 2026-12-06  
**Objetivo:** Evaluar el rendimiento real de VideoTV en un VPS de **2 vCPUs / 8 GB RAM**, comparar **`main`** (sin caché, HTTP puro) frente a **`feat/redis-reverb`** (Redis Cache + Colas + Laravel Reverb WebSockets), y estimar los puntos de saturación de **CPU, Disco y RAM**.

---

## 1. Configuración del Benchmark (`k6`)

- **Dataset sintético (`database/seeders/LoadTestSeeder.php`):** `1,000` títulos en `media_catalog` (`700` películas, `300` series), `500` usuarios, `1,000` perfiles, `1,500` registros en `watch_history`, `1,000` en `my_list` y `500` tokens Sanctum.
- **Mock de Jellyfin (`benchmarks/jellyfin-mock.conf`):** Stub HTTP ligero en Nginx (`8096`) para `/PlaybackInfo` y `/Sessions/Playing*` con el fin de aislar el rendimiento de Laravel/PostgreSQL/Redis/Reverb sin ruido de `ffmpeg`.
- **Límite de recursos simulado (2.00 vCPUs totales):**
  - `main` (`benchmarks/docker-compose.bench.yml`): `app: 1.00`, `postgres: 0.75`, `nginx: 0.25`.
  - `feat/redis-reverb` (`benchmarks/docker-compose.reverb.yml`): `app: 0.75`, `postgres: 0.50`, `reverb: 0.25`, `redis: 0.15`, `queue: 0.15`, `nginx: 0.20`.
- **Escenarios `k6`:**
  - `catalog_home`: Ramp `10 → 50 → 100` VUs ejecutando `GET /api/home`.
  - `playback_progress`: Ramp `10 → 50 → 100` VUs ejecutando `GET /api/stream/{id}` + `POST /api/progress`.
  - `reverb_ws` *(solo en `feat/redis-reverb`)*: Ramp `10 → 50 → 100` VUs abriendo WebSockets contra Reverb (`/app/videotvkey123456`).

---

## 2. Resultados Medidos: `main` vs `feat/redis-reverb`

| Métrica | `main` (sin caché, HTTP puro) | `feat/redis-reverb` (Redis + Reverb + Queue) | Diferencia |
| :--- | :--- | :--- | :--- |
| **VUs máximos activos** | `185` (2 escenarios) | `276` (3 escenarios: HTTP + WS) | `+91` VUs (WebSockets) |
| **HTTP Requests totales** | `2,326` (`25.02 req/s`) | `1,917` (`19.96 req/s`) | `-20.2%` throughput HTTP |
| **Tasa de errores HTTP** | `0.00%` | `0.00%` | Igual (`100%` OK) |
| **`GET /api/home` `med` / `avg`** | `1.99 s` / `2.12 s` | `2.70 s` / `2.87 s` | `+0.75 s` |
| **`GET /api/home` `p(95)` / `max`** | **`4.52 s`** / `4.78 s` | **`6.30 s`** / `6.59 s` | **`+1.78 s`** |
| **`POST /api/progress` `med` / `avg`** | `2.29 s` / `2.24 s` | `3.70 s` / `3.48 s` | `+1.24 s` |
| **`POST /api/progress` `p(95)` / `max`** | **`4.50 s`** / `4.60 s` | **`6.39 s`** / `6.59 s` | **`+1.89 s`** |
| **Reverb WebSockets (`101`)** | — | **`460` sesiones**, `ws_connecting p(95) = 4.31 ms`, `100%` OK | Estable en WS |

### Lectura Arquitectónica de los Resultados
1. **Competencia por CPU en 2.00 vCPUs:** Para dar CPU a `reverb`, `queue` y `redis` dentro del mismo presupuesto de 2 vCPUs, `app` (PHP-FPM) pasó de `1.00` a `0.75 vCPU` (`-25%`) y `postgres` de `0.75` a `0.50 vCPU`.
2. **El cuello de botella principal es PHP-FPM, no solo SQL:** Bajo `100–200` VUs concurrentes, PHP-FPM arranca Laravel completo en cada petición. Además, usar `predis` (PHP puro frente a `ext-redis` en C), serializar/deserializar ~55 KB de payload JSON desde Redis y encolar 2 jobs por cada `POST /api/progress` (`ReportJellyfinProgressJob` + `PlaybackProgressUpdated`) consumió más CPU dentro de `app` (`0.75 vCPU`).
3. **Reverb rinde bien en WebSockets (`p95 = 4.31 ms` de conexión)**, pero añadir workers y Reverb en un VPS de **2 vCPUs** empeora la latencia HTTP si no se reduce primero el costo por request (por ejemplo usando **Laravel Octane / FrankenPHP**, `ext-redis` en C y un payload de `/api/home` más liviano sin `metadata` completo).

---

## 3. Análisis de Capacidad Máxima en VPS (2 vCPUs / 8 GB RAM)

Orden en que se saturan los recursos hasta el **100%**: **1° CPU → 2° Disco (HDD/SSD) → 3° RAM**.

### 3.1 CPU (2 vCPUs) — *Primer recurso en saturarse*
- **API Laravel (PHP-FPM):** Se satura alrededor de **20–25 req/s sostenidas** (equivalente a **~40–60 usuarios** abriendo `/api/home` al mismo segundo, o **~150–250 usuarios activos** navegando + reportando progreso cada 15s, con `p95 > 4.5 s`).
- **Jellyfin con Transcodificación de video (`ffmpeg` por CPU):** Llega al **100% de los 2 vCPUs con solo 1 a 2 streams simultáneos** (ocurre con `.mkv` HEVC/H.265 o subtítulos quemados ASS/PGS sin aceleración GPU).
- **Jellyfin en Direct Play (H.264 + AAC + `.vtt`/`.srt`):** Consumo mínimo de CPU; permite **10–20+ reproducciones simultáneas** antes de saturar red o disco.

### 3.2 Disco / HDD / SSD — *Riesgo de llenado por Rclone VFS*
- En `deploy/videotv-r2.service`, Rclone está configurado con **`--vfs-cache-max-size 50G`**.
- **Consumo estimado:** SO + Docker (`8–12 GB`) + caché VFS de Rclone (hasta **`50 GB`** al ver películas distintas) + `/cache` temporal de Jellyfin (`5–15 GB`).
- **Punto de saturación:** Un VPS con **60–80 GB** de disco puede llegar al **100%** en cuanto Rclone alcance su tope de `50G` (o de inmediato si en Jellyfin no se desactiva *Trickplay / Screen Grabber*, ya que intenta leer todo el bucket R2). Se recomienda **≥ 100–120 GB SSD/NVMe** o bajar `--vfs-cache-max-size` a `20G`.

### 3.3 RAM (8 GB) — *Recurso más holgado*
- **Consumo base del stack:** `~1.5 – 2.5 GB` (o `~2.0 – 2.8 GB` con Redis + Reverb).
- **Pico bajo carga máxima de 2 vCPUs:** PHP-FPM (`~1.5 – 2.5 GB` para 30–50 workers) + Jellyfin/`ffmpeg` (`~1.0 – 2.0 GB`) + PostgreSQL/Redis/Reverb (`~0.8 – 1.2 GB`).
- **Punto de saturación:** En 2 vCPUs normalmente se agota antes el CPU que los 8 GB de RAM (salvo que se configure `pm.max_children > 100` en PHP-FPM o corran 4+ transcodificaciones pesadas a la vez).

---

## 4. Recomendaciones Priorizadas para Producción (2 vCPUs / 8 GB RAM)

1. **Forzar Direct Play en los medios subidos:** Usar contenedores `MP4`/`MKV` con video **H.264**, audio **AAC** y subtítulos externos `.vtt`/`.srt` para evitar `ffmpeg` en CPU.
2. **Evaluar Laravel Octane (FrankenPHP/Swoole) + `ext-redis` (C)** antes de añadir Reverb si se esperan >50 usuarios concurrentes en API.
3. **Reducir el payload de `GET /api/home`:** Excluir campos pesados de `metadata` (como `MediaStreams` completos) que solo se necesitan en `GET /api/stream/{itemId}` (actualmente `55 KB` con 7 ítems y aún mayor con catálogos grandes).
4. **Ajustar disco de Rclone:** Reducir `--vfs-cache-max-size` en `deploy/videotv-r2.service` según el disco real del VPS y confirmar que *Trickplay* / extracción de miniaturas estén desactivados en Jellyfin.
