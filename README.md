# 🎬 VideoTV - Plataforma Privada de Streaming Multimedia

<p align="center">
  <img src="https://images.unsplash.com/photo-1574375927938-d5a98e8ffe85?auto=format&fit=crop&w=1200&q=80" width="100%" alt="VideoTV Banner" style="border-radius: 12px; max-height: 380px; object-fit: cover;" />
</p>

**VideoTV** es una plataforma de streaming multimedia de alto rendimiento inspirada en Netflix. Diseñada para operar en servidores VPS y nubes privadas, combina un backend en **Laravel 13 (PHP 8.4+)**, base de datos relacional **PostgreSQL 16**, motor multimedia **Jellyfin Server** (vía API REST sin tocar su SQLite interno), almacenamiento ilimitado sin costos de egreso en **Cloudflare R2** montado con **rclone VFS cache**, y una interfaz moderna en **Vue 3 (Composition API)** con streaming adaptativo mediante **HLS.js**.

---

## 📑 Tabla de Contenidos

1. [Características Principales](#-características-principales)
2. [Arquitectura y Stack Tecnológico](#-arquitectura-y-stack-tecnológico)
3. [Requisitos Previos](#-requisitos-previos)
4. [Estructura de Carpetas en Cloudflare R2](#-estructura-de-carpetas-en-cloudflare-r2)
5. [Configuración del Almacenamiento en el VPS (Rclone + Systemd)](#-configuración-del-almacenamiento-en-el-vps-rclone--systemd)
6. [Regla Crítica de Optimización en Jellyfin](#-regla-crítica-de-optimización-en-jellyfin)
7. [Despliegue en el VPS con Docker Compose](#-despliegue-en-el-vps-con-docker-compose)
8. [Despliegue Tradicional (Bare-Metal / Sin Docker)](#-despliegue-tradicional-bare-metal--sin-docker)
9. [Carga de Videos con Presigned URLs (R2)](#-carga-de-videos-con-presigned-urls-r2)
10. [Comandos de Sincronización](#-comandos-de-sincronización)
11. [Credenciales por Defecto](#-credenciales-por-defecto)

---

## 🌟 Características Principales

- **Gestión Multi-Perfil (Estilo Netflix):** Hasta 5 perfiles por cuenta, soporte para perfiles infantiles (**Kids**) con filtrado automático de contenidos por edad y **PIN de 4 dígitos** opcional para control parental.
- **Catálogo Agrupado:** Hero Banner con tráiler y sinopsis, carruseles de *"Seguir viendo"* con barra de progreso roja en la base, *"Mi Lista"* (Watchlist) y categorías por género.
- **Reproductor HLS Adaptativo:** Basado en `hls.js` con controles de salto rápido (`-10s` / `+10s`), selección en vivo de pistas de audio (Dolby Digital 5.1 / Stereo) y subtítulos extraídos desde Jellyfin, botón de *"Siguiente episodio"* y telemetría de progreso cada 15 segundos hacia PostgreSQL.
- **Carga Directa a la Nube:** Generador de **Presigned URLs** S3/R2 para que los administradores suban archivos `.mkv` o `.mp4` de decenas de GBs directamente al bucket sin saturar el ancho de banda del VPS, disparando el refresco automático de Jellyfin (`POST /Library/Refresh`).

---

## 🛠 Arquitectura y Stack Tecnológico

| Capa | Tecnología | Descripción |
| :--- | :--- | :--- |
| **Backend** | PHP 8.4+ / Laravel 13 | API RESTful, Clean Architecture, Sanctum, Jobs |
| **Base de Datos** | PostgreSQL 16 | UUIDs v4, columnas `JSONB` para preferencias y metadatos |
| **Motor Multimedia** | Jellyfin Server | Transcodificación HLS y metadatos vía API REST oficial |
| **Almacenamiento** | Cloudflare R2 | Object Storage S3 compatible (0$ egress fees) |
| **FUSE Mount** | Rclone VFS Cache | Montaje con `--vfs-cache-mode full` y chunks de 16MB |
| **Frontend** | Vue 3 + Pinia + Vite | Composition API (`<script setup>`), tema oscuro `#141414` |
| **Estilos & UI** | Bootstrap 5 + FA 6 + SweetAlert2 | Componentes responsivos, iconos y alertas modales |
| **Reproductor** | HLS.js | Streaming con bitrate adaptativo (ABR) |

---

## 📋 Requisitos Previos

En tu VPS (recomendado Ubuntu 22.04 LTS o 24.04 LTS):
- **Docker** y **Docker Compose v2** (o PHP 8.4+, Composer, Node.js 20+ y PostgreSQL 16).
- **Rclone** instalado (`curl https://rclone.org/install.sh | sudo bash`).
- Un bucket creado en **Cloudflare R2** (ejemplo: `videotv-media`) junto con un API Token R2 con permisos de lectura y escritura.

---

## 📁 Estructura de Carpetas en Cloudflare R2

Para que el scanner de Jellyfin organice correctamente las carátulas, actores y metadatos, los medios dentro del bucket deben seguir rigurosamente esta jerarquía:

### Películas (`movies/`)
```text
movies/
└── Nombre de la Película (Año)/
    ├── Nombre de la Película (Año).mkv
    ├── Nombre de la Película (Año).es.srt (opcional)
    └── poster.jpg (opcional)
```
*Ejemplo:* `movies/Inception (2010)/Inception (2010).mkv`

### Series (`shows/`)
```text
shows/
└── Nombre de la Serie (Año)/
    ├── Season 01/
    │   ├── Nombre de la Serie - S01E01 - Nombre del Episodio.mkv
    │   └── Nombre de la Serie - S01E02 - Nombre del Episodio.mkv
    └── Season 02/
        └── Nombre de la Serie - S02E01 - Nombre del Episodio.mkv
```
*Ejemplo:* `shows/Breaking Bad (2008)/Season 01/Breaking Bad - S01E01 - Pilot.mkv`

---

## ☁️ Configuración del Almacenamiento en el VPS (Rclone + Systemd)

### Paso 1: Configurar Rclone en el VPS
Ejecuta el asistente interactivo o crea directamente el archivo `/etc/rclone/rclone.conf`:

```ini
[r2-remote]
type = s3
provider = Cloudflare
access_key_id = TU_R2_ACCESS_KEY_ID
secret_access_key = TU_R2_SECRET_ACCESS_KEY
endpoint = https://<ACCOUNT_ID>.r2.cloudflarestorage.com
acl = private
```

Prueba la conexión listando tu bucket:
```bash
rclone lsd r2-remote:
```

### Paso 2: Crear el directorio de montaje
```bash
sudo mkdir -p /mnt/videotv-media
```

### Paso 3: Instalar y habilitar el servicio Systemd
El repositorio incluye el archivo preconfigurado `deploy/videotv-r2.service`:

```bash
sudo cp deploy/videotv-r2.service /etc/systemd/system/videotv-r2.service
sudo systemctl daemon-reload
sudo systemctl enable --now videotv-r2.service
```

Verifica el estado del montaje:
```bash
sudo systemctl status videotv-r2.service
ls -la /mnt/videotv-media
```

> **Parámetros clave aplicados:**
> - `--vfs-cache-mode full`: Permite la lectura aleatoria y *seek* en archivos de video bajo demanda.
> - `--read-only`: Protege el bucket de modificaciones directas desde el host.
> - `--vfs-cache-max-size 50G` y `--dir-cache-time 72h`: Optimiza la velocidad de arranque y evita descargas redundantes.

---

## ⚠️ Regla Crítica de Optimización en Jellyfin

> [!CAUTION]
> **OBLIGATORIO PARA EVITAR DESCARGAS MASIVAS Y COLAPSO DE DISCO:**
>
> Al usar almacenamiento en la nube montado con Rclone, **debes desactivar la extracción de imágenes de capítulos y miniaturas de búsqueda (Trickplay)** en Jellyfin:
>
> 1. Ingresa a Jellyfin: **Dashboard > Bibliotecas (Libraries)**.
> 2. Haz clic en los tres puntos de cada biblioteca (`Películas` y `Series`) y selecciona **Administrar biblioteca**.
> 3. En **Extractores de imágenes de capítulos**: desmarca **Extractor de imágenes de pantalla (Screen grabber)**.
> 4. En **Imágenes de previsualización de capítulos (Trickplay / BIF)**: selecciona **Ninguno (None)**.
> 5. Guarda los cambios.

---

## 🚀 Despliegue en el VPS con Docker Compose

El método más rápido y recomendado para desplegar en tu VPS es usar el stack incluido en `deploy/docker-compose.yml`.

### 1. Clonar el repositorio en el VPS
```bash
cd /opt
git clone https://github.com/tu-usuario/videotv.git
cd videotv
```

### 2. Configurar las variables de entorno
```bash
cp .env.example .env
nano .env
```
Ajusta `APP_URL`, `DB_PASSWORD`, tus credenciales de Cloudflare R2 y el API Key de Jellyfin.

### 3. Levantar los contenedores
```bash
cd deploy
docker compose up -d --build
```

Esto iniciará:
- **`videotv-postgres`:** PostgreSQL 16 expuesto internamente en el puerto 5432.
- **`videotv-jellyfin`:** Jellyfin Server expuesto en el puerto 8096, con `/mnt/videotv-media` montado en `/media:ro`.
- **`videotv-app`:** PHP 8.4-FPM con la aplicación Laravel 13.
- **`videotv-nginx`:** Nginx atendiendo peticiones HTTP/HTTPS en el puerto 80/443.

### 4. Inicializar la base de datos y llaves
```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
```

---

## 💻 Despliegue Tradicional (Bare-Metal / Sin Docker)

Si prefieres ejecutar los servicios directamente en el sistema anfitrión:

```bash
# 1. Instalar dependencias PHP y Node.js
composer install --no-dev --optimize-autoloader
npm install
npm run build

# 2. Configurar entorno
cp .env.example .env
php artisan key:generate

# 3. Migrar y poblar la base de datos PostgreSQL
php artisan migrate --force
php artisan db:seed --force

# 4. Iniciar el servidor
php artisan serve --host=0.0.0.0 --port=8000
```

---

## 📤 Carga de Videos con Presigned URLs (R2)

Los administradores pueden subir películas, episodios y subtítulos (`.srt`/`.vtt`) directamente desde el panel web **`/admin/upload`** (que gestiona la carga por Presigned URL, notifica a Jellyfin y dispara la sincronización automática vía `POST /api/admin/media/sync-catalog`), o mediante la API REST:

### 1. Solicitar Presigned URL PUT
```http
POST /api/admin/media/presigned-upload-url
Authorization: Bearer <TOKEN_ADMIN>
Content-Type: application/json

{
  "type": "movie",
  "title": "Interstellar",
  "year": 2014,
  "filename": "Interstellar.mkv",
  "content_type": "video/x-matroska"
}
```

**Respuesta:**
```json
{
  "status": "success",
  "target_path": "movies/Interstellar (2014)/Interstellar (2014).mkv",
  "method": "PUT",
  "upload_url": "https://<account>.r2.cloudflarestorage.com/videotv-media/movies/...",
  "expires_at": "2026-11-29T20:00:00Z"
}
```

### 2. Subir directamente desde el navegador o cliente
```bash
curl -X PUT -T "Interstellar.mkv" \
     -H "Content-Type: video/x-matroska" \
     "<upload_url>"
```

### 3. Notificar finalización (Dispara escaneo en Jellyfin)
```http
POST /api/admin/media/notify-upload-complete
Authorization: Bearer <TOKEN_ADMIN>
Content-Type: application/json

{
  "target_path": "movies/Interstellar (2014)/Interstellar (2014).mkv"
}
```

---

## 🔄 Comandos de Sincronización

Sincroniza el catálogo de Jellyfin hacia la tabla local `media_catalog` en PostgreSQL:

```bash
# Sincronización completa
php artisan videotv:sync-catalog

# Sincronizar solo películas
php artisan videotv:sync-catalog --type=Movie

# Sincronizar solo series
php artisan videotv:sync-catalog --type=Series

# Forzar actualización de metadatos
php artisan videotv:sync-catalog --force

# Alias equivalente
php artisan jellyfin:sync-catalog
```

> **Nota:** También puedes disparar el escaneo y sincronización desde el panel web `/admin/upload` o vía `POST /api/admin/media/sync-catalog`. Los ítems recién añadidos en Jellyfin sin clasificación (`OfficialRating` / `CommunityRating`) se sincronizan correctamente con `rating = null`.

---

## 🔑 Credenciales por Defecto (Entorno Inicial)

Tras ejecutar `php artisan db:seed`, se crean los siguientes datos de acceso:

- **Usuario Administrador:** `admin@videotv.app`
- **Contraseña:** `admin123456`
- **Perfiles iniciales:**
  1. `Principal`: Perfil adulto con acceso ilimitado.
  2. `Kids`: Perfil infantil con PIN de control parental: **`1234`**.

---

## 📜 Licencia

Este proyecto está bajo la licencia [MIT](LICENSE).
