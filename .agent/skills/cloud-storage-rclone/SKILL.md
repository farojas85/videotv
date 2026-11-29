---
name: cloud-storage-rclone
description: Guía de configuración y almacenamiento multimedia en Cloudflare R2 montado con rclone VFS para Jellyfin.
---

# Cloud Storage con Cloudflare R2 y Rclone

Este documento establece las directrices de almacenamiento de medios en Cloudflare R2, la estructura requerida de carpetas para Jellyfin y la configuración óptima del montaje en Linux mediante `rclone` con VFS cache.

---

## 1. Estructura de Directorios para Jellyfin

Para garantizar que el scanner de Jellyfin reconozca de manera rápida, ordenada y unívoca todos los contenidos y metadatos, los medios almacenados en Cloudflare R2 deben seguir rigurosamente la siguiente nomenclatura y jerarquía:

### 1.1 Películas (`movies/`)
```text
movies/
└── Nombre de la Película (Año)/
    ├── Nombre de la Película (Año).mkv
    ├── Nombre de la Película (Año).es.srt (opcional, subtítulos externos)
    └── poster.jpg (opcional, arte local)
```
*Ejemplo:*
```text
movies/
└── Inception (2010)/
    └── Inception (2010).mkv
```

### 1.2 Series de Televisión (`shows/`)
```text
shows/
└── Nombre de la Serie (Año)/
    ├── Season 01/
    │   ├── Nombre de la Serie - S01E01 - Nombre del Episodio.mkv
    │   └── Nombre de la Serie - S01E02 - Nombre del Episodio.mkv
    └── Season 02/
        └── Nombre de la Serie - S02E01 - Nombre del Episodio.mkv
```
*Ejemplo:*
```text
shows/
└── Breaking Bad (2008)/
    ├── Season 01/
    │   ├── Breaking Bad - S01E01 - Pilot.mkv
    │   └── Breaking Bad - S01E02 - Cat's in the Bag....mkv
    └── Season 02/
        └── Breaking Bad - S02E01 - Seven Thirty-Seven.mkv
```

---

## 2. Parámetros de Montaje Rclone (VFS Cache)

El almacenamiento se monta en el sistema de archivos del servidor Linux anfitrión utilizando `rclone` con el modo `--vfs-cache-mode full`. Esto permite que Jellyfin lea los archivos de video como si fueran locales, descargando y cacheando fragmentos bajo demanda con soporte completo de seek (búsqueda temporal en streaming).

### Comando de Montaje de Referencia

```bash
rclone mount r2-remote:videotv-media /mnt/media \
    --config=/etc/rclone/rclone.conf \
    --allow-other \
    --read-only \
    --vfs-cache-mode full \
    --vfs-cache-max-size 50G \
    --vfs-cache-max-age 24h \
    --vfs-read-chunk-size 16M \
    --vfs-read-chunk-size-limit 256M \
    --vfs-read-ahead 32M \
    --dir-cache-time 72h \
    --buffer-size 32M \
    --attr-timeout 1m \
    --log-level NOTICE \
    --log-file /var/log/rclone-mount.log
```

### Explicación de Parámetros Críticos
- `--vfs-cache-mode full`: **Requerido**. Permite lectura y escritura aleatoria segura mediante caché local en disco para archivos abiertos.
- `--read-only`: Previene modificaciones accidentales o escrituras no autorizadas sobre el bucket desde el host.
- `--vfs-cache-max-size 50G`: Límite máximo del almacenamiento local reservado para la caché de video.
- `--vfs-read-chunk-size 16M` / `--vfs-read-ahead 32M`: Optimiza el prefetching secuencial para inicio rápido de reproducción y buffering suave.
- `--dir-cache-time 72h`: Mantiene en memoria el árbol de directorios para evitar llamadas innecesarias a la API de R2.

---

## 3. Regla Crítica: Desactivar Extracción de Imágenes de Capítulos

> [!CAUTION]
> **REGLA MANDATORIA DE CONFIGURACIÓN EN JELLYFIN:**
> Debe **desactivarse por completo la extracción de imágenes de capítulos** (*Chapter Image Extraction*) y la generación de miniaturas de búsqueda (*Trickplay / Bif*) en todas las bibliotecas de Jellyfin.

### Motivos Técnicos
1. **Sobrecarga de E/S y Lecturas Masivas:** Para generar miniaturas de capítulos, Jellyfin debe decodificar todo el archivo de video de principio a fin.
2. **Saturación de Caché Rclone:** Descargaría gigabytes o terabytes completos a la caché local de rclone, colapsando el disco del servidor.
3. **Llamadas API Excesivas:** Aunque Cloudflare R2 no cobra por egreso de datos, las operaciones de lectura masiva de bloques generan miles de solicitudes innecesarias y ralentizan drásticamente los escaneos de biblioteca.

### Procedimiento en el Panel de Jellyfin
1. Acceder a **Dashboard > Bibliotecas (Libraries)**.
2. Editar cada biblioteca configurada (`Películas` y `Series`).
3. En la sección **Extractores de imágenes de capítulos (Chapter Image Extractors)**:
   - Desmarcar **Extractor de imágenes de pantalla (Screen grabber)**.
4. En la sección **Trickplay / BIF**:
   - Configurar **Habilitar extracción de imágenes de previsualización (Trickplay)** en **Ninguno (None)**.
5. Guardar los cambios.
