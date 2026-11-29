---
name: jellyfin-api-bridge
description: Especificación y guía de integración con la API REST de Jellyfin Server para VideoTV.
---

# Jellyfin API Bridge

Este documento detalla las directrices, autenticación, endpoints clave y la estrategia de sincronización entre el backend Laravel de **VideoTV** y el servidor multimedia **Jellyfin**.

> [!IMPORTANT]
> **REGLA DE ORO:** Nunca interactuar directamente con la base de datos interna SQLite de Jellyfin (`jellyfin.db`). Toda comunicación, consulta de metadatos, estado de reproducción y acceso a streams debe realizarse estrictamente a través de la API REST oficial de Jellyfin.

---

## 1. Reglas de Autenticación y Encabezados

Jellyfin requiere el encabezado estándar `Authorization` con esquema `MediaBrowser` para validar el origen y la sesión del cliente en cada solicitud HTTP.

### Formato del Encabezado `Authorization`

```http
Authorization: MediaBrowser Client="VideoTV", Device="Web", DeviceId="<unique-device-uuid>", Version="1.0.0", Token="<access-token-or-api-key>"
```

### Componentes:
- `Client`: Nombre de la aplicación cliente (`VideoTV`).
- `Device`: Tipo o plataforma del dispositivo (`Web`, `Mobile`, `BackendService`).
- `DeviceId`: Identificador único persistente para la instancia o navegador.
- `Version`: Versión actual de la aplicación cliente (`1.0.0`).
- `Token`: Token de autenticación retornado tras el login de usuario (`AccessToken`) o API Key de administrador para tareas de backend.

---

## 2. Endpoints Core de Jellyfin

### 2.1 Autenticación de Usuario
- **Ruta:** `POST /Users/AuthenticateByName`
- **Propósito:** Iniciar sesión con credenciales de Jellyfin y obtener el `AccessToken` y el `UserId`.
- **Payload:**
  ```json
  {
    "Username": "usuario",
    "Pw": "contraseña"
  }
  ```
- **Respuesta:** Objeto JSON con `AccessToken`, `User.Id`, y permisos del usuario.

---

### 2.2 Consulta de Catálogo y Elementos
- **Ruta:** `GET /Users/{userId}/Items`
- **Propósito:** Listar películas, series y colecciones accesibles para el usuario especificado.
- **Parámetros habituales:**
  - `IncludeItemTypes`: `Movie,Series`
  - `Recursive`: `true`
  - `Fields`: `Overview,Genres,Studios,MediaSources,Path,DateCreated`
  - `SortBy`: `SortName`
  - `SortOrder`: `Ascending`

---

### 2.3 Obtención de Imágenes y Recursos Visuales
- **Ruta:** `GET /Items/{itemId}/Images/{imageType}`
- **Propósito:** Servir imágenes optimizadas asociadas al elemento.
- **Parámetros:**
  - `{itemId}`: ID de 32 caracteres del elemento.
  - `{imageType}`: `Primary`, `Backdrop`, `Banner`, `Logo`, `Thumb`.
  - Parámetros query opcionales: `maxWidth`, `maxHeight`, `quality`, `fillWidth`, `fillHeight`.

---

### 2.4 Información de Reproducción (Playback Info)
- **Ruta:** `POST /Items/{itemId}/PlaybackInfo`
- **Propósito:** Negociar y consultar capacidades de códec, pistas de audio, subtítulos y determinar si el medio puede transmitirse en Direct Play o requiere transcodificación.
- **Payload:**
  ```json
  {
    "UserId": "{userId}",
    "DeviceProfile": {
      "MaxStreamingBitrate": 10000000,
      "DirectPlayProfiles": [
        { "Container": "mp4,mkv,webm", "Type": "Video", "VideoCodec": "h264,hevc,vp9,av1", "AudioCodec": "aac,mp3,opus,flac" }
      ]
    }
  }
  ```

---

### 2.5 Stream de Video HLS
- **Ruta:** `GET /Videos/{itemId}/master.m3u8`
- **Propósito:** Proporcionar la lista de reproducción adaptativa HLS (HTTP Live Streaming) para su consumo en el reproductor web (HLS.js).
- **Parámetros comunes:**
  - `MediaSourceId`: ID de la fuente multimedia.
  - `PlaySessionId`: Identificador de sesión para rastreo.
  - `VideoCodec`: `h264`
  - `AudioCodec`: `aac`
  - `TranscodingMaxAudioChannels`: `2`
  - `SegmentContainer`: `ts` o `fmp4`

---

## 3. Comando de Sincronización hacia `media_catalog`

Para evitar latencias y peticiones redundantes hacia Jellyfin durante la navegación de los usuarios, Laravel mantiene una tabla de caché local (`media_catalog`).

### Comando Artisan
```bash
php artisan jellyfin:sync-catalog
```

### Opciones recomendadas
- `--force`: Reescribe todos los metadatos aunque no hayan cambiado.
- `--type=movies|shows`: Sincroniza selectivamente un tipo de biblioteca.

### Flujo de Ejecución del Comando
1. Conecta con Jellyfin utilizando la API Key del administrador en el encabezado `Authorization: MediaBrowser ...`.
2. Invoca `GET /Items` de forma paginada con `IncludeItemTypes=Movie,Series&Recursive=true`.
3. Mapea cada elemento al esquema de `media_catalog` en PostgreSQL:
   - `jellyfin_item_id` (string 32 caracteres) <- `Item.Id`
   - `name` <- `Item.Name`
   - `type` <- `Item.Type` (`Movie` | `Series`)
   - `year` <- `Item.ProductionYear`
   - `overview` <- `Item.Overview`
   - `metadata` (JSONB) <- Géneros, duración en ticks (`RunTimeTicks`), resolución, clasificación por edad (`OfficialRating`), rutas de imágenes, etc.
   - `synced_at` <- `now()`
4. Ejecuta un `upsert` por lotes (evitando duplicados mediante la clave primaria `jellyfin_item_id`).
