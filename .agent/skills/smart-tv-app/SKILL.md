---
name: smart-tv-app
description: Desarrolla aplicaciones cliente de VideoTV optimizadas para Smart TV (Android TV/Google TV con Flutter o Tizen/webOS con Vue 3), implementando navegación D-Pad por control remoto, diseño 10-foot UI y login por código PIN.
---

# Skill: Smart TV Client (VideoTV)

## Cuándo aplicar esta skill
Al construir la aplicación cliente para televisores (Android TV, Fire TV, Samsung Tizen o LG webOS) conectada al backend Laravel de VideoTV.

## Reglas de Diseño y UX para TV (10-Foot UI)
1. **Navegación Exclusiva por Control Remoto (D-Pad):**
   - Prohibido depender de eventos `hover`, `onClick` de mouse o gestos táctiles.
   - Todo elemento interactivo (perfiles, tarjetas de películas, botones de reproducir, controles del reproductor) debe ser enfocable (`Focusable`) y mostrar un indicador visual claro al recibir el foco (borde blanco/rojo de 3px y escala `1.05x`).
   - Intercepta siempre el botón físico **Atrás (`Back` / `Escape`)**: en el reproductor oculta controles o regresa al detalle; en el Home pide confirmación antes de salir de la app.
2. **Inicio de Sesión sin Teclado (Device Linking):**
   - Escribir contraseñas largas con el control remoto es frustrante. Implementa flujo estilo Netflix/YouTube: el TV muestra un código de 6 dígitos (`POST /api/tv/device-code`) y el usuario lo autoriza desde su celular o PC en `videotv.tudominio.com/activar`.
3. **Reproducción Nativa y Progreso:**
   - Usa reproductores nativos con soporte HLS y pistas múltiples (`media_kit` / `ExoPlayer` en Android TV; `AVPlay` en Tizen).
   - Reporta el avance cada 15 segundos a `POST /api/progress` igual que el cliente web para mantener sincronizado "Seguir viendo" entre celular, PC y TV.