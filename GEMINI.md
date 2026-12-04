# VideoTV - Especificación de Arquitectura Core

## 1. Visión General del Proyecto
**VideoTV** es una plataforma de streaming multimedia privada diseñada con arquitectura modular de alto rendimiento, inspirada en plataformas modernas como Netflix. Permite gestión multi-perfil, listas de seguimiento personalizadas, sincronización de progreso en tiempo real y transmisión fluida mediante streaming adaptativo (HLS).

---

## 2. Pila Tecnológica (Tech Stack)

### Backend
- **Framework:** Laravel 13 (PHP 8.4+)
- **Patrón Arquitectónico:** API RESTful / Clean Architecture (Servicios, Repositorios, DTOs)
- **Cola y Trabajos Asíncronos:** Redis / Laravel Queues para sincronización de catálogo y procesamiento de eventos

### Base de Datos Principal
- **Motor:** PostgreSQL 16
- **Responsabilidad:**
  - Gestión de usuarios y autenticación (Sanctum con `uuidMorphs`).
  - Gestión de perfiles multi-usuario (estilo Netflix, PIN hasheado).
  - Lista personal ("Mi Lista" / `my_list`) por perfil.
  - Progreso de reproducción (`watch_history`) por perfil e ítem.
  - Caché estructurado del catálogo multimedia (`media_catalog`).
- **Convenciones y Estándares de Datos:**
  - **Identificadores (IDs):** UUID v4 para tablas de usuarios, perfiles, listas y progreso.
  - **Preferencias y Metadatos:** Columnas de tipo `JSONB` para configuraciones de perfil, preferencias de audio/subtítulos y metadatos extendidos.
  - **Enlace Multimedia:** `jellyfin_item_id` como clave de tipo string (longitud fija 32 caracteres) para mapear elementos de Jellyfin con las tablas locales.

### Motor Multimedia
- **Servidor:** Jellyfin Server
- **Integración:** Exclusivamente a través de su **API REST** oficial.
- **Protocolo de Autenticación:** Encabezado `Authorization: MediaBrowser ...` (mediante token de usuario o API Key).
- **Regla Estricta:** **PROHIBIDO interactuar directamente con la base de datos interna SQLite de Jellyfin**. Todas las consultas, metadatos y solicitudes de streaming se gestionan vía API.

### Almacenamiento de Medios (Cloud Storage)
- **Proveedor:** Cloudflare R2 (Object Storage compatible con S3, sin costos de egreso).
- **Integración en SO:** Montado en el servidor Linux anfitrión mediante **rclone** utilizando el modo de caché:
  `--vfs-cache-mode full`
  junto con parámetros optimizados de lectura y buffering.

### Frontend
- **Framework:** Vue 3 con Composition API (`<script setup>`)
- **Estilos y Componentes:** Bootstrap 5 + Bootstrap Icons / FontAwesome 6 Free
- **Notificaciones y Modales:** SweetAlert2
- **Reproductor de Video:** HLS.js integrado con controles personalizados para streaming de bitrate adaptativo (ABR)

---

## 3. Modelo de Datos en PostgreSQL 16

### Esquema Conceptual

```mermaid
erDiagram
    USERS ||--o{ PROFILES : owns
    PROFILES ||--o{ WATCHLIST : has
    PROFILES ||--o{ PLAYBACK_PROGRESS : tracks
    MEDIA_CATALOG ||--o{ WATCHLIST : references
    MEDIA_CATALOG ||--o{ PLAYBACK_PROGRESS : references

    USERS {
        uuid id PK
        string email
        string password
        jsonb settings
        timestamp created_at
    }

    PROFILES {
        uuid id PK
        uuid user_id FK
        string name
        string avatar_url
        boolean is_kids
        jsonb preferences
        timestamp created_at
    }

    MEDIA_CATALOG {
        string jellyfin_item_id PK "char(32)"
        string name
        string type "Movie | Series | Episode"
        integer year
        text overview
        jsonb metadata
        timestamp synced_at
    }

    WATCHLIST {
        uuid id PK
        uuid profile_id FK
        string jellyfin_item_id FK "char(32)"
        timestamp added_at
    }

    PLAYBACK_PROGRESS {
        uuid id PK
        uuid profile_id FK
        string jellyfin_item_id FK "char(32)"
        bigint position_ticks
        float percentage
        boolean completed
        timestamp updated_at
    }
```

---

## 4. Flujo de Reproducción y Streaming

1. **Catálogo & Metadatos:** El cliente frontend consulta la API de Laravel (respaldada por la tabla `media_catalog` sincronizada de Jellyfin).
2. **Obtención de Playback Info:** Al iniciar un contenido, Laravel solicita a Jellyfin los datos de reproducción (`/Items/{itemId}/PlaybackInfo`).
3. **Entrega del Stream:** Jellyfin genera la lista de reproducción HLS (`/Videos/{itemId}/master.m3u8`).
4. **Reproducción Frontend:** Vue 3 inicializa HLS.js con el flujo `master.m3u8`.
5. **Reporte de Progreso:** Durante la reproducción, el cliente envía pings de posición a Laravel para actualizar `playback_progress` y sincronizar el estado de visualización.
