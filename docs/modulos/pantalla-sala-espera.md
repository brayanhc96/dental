# Pantalla de sala de espera (TV)

Módulo para Smart TV en recepción: último llamado, historial, consultorios del día y carrusel multimedia. Inspiración UX: pantallas tipo clínica (código corto de consultorio, nombres abreviados).

## Rutas

| Uso | Ruta | Auth |
|-----|------|------|
| TV pública | `/tv/{codigo}?token=…` | Token en query (SHA-256 en BD) |
| Panel recepción/doctor | `/sala-espera` | Login + `appointments.manage` |
| Admin pantallas | `/configuracion/pantallas-tv` | `display_screens.manage` (admin) |

## Configuración inicial

1. **Configuración → Pantallas TV** (o enlace desde Sala de espera).
2. Crear pantalla: código URL (ej. `sala-principal`), consultorios visibles, texto del pie, intervalo de actualización (3–5 s).
3. Copiar el **token** al crear o al regenerar (solo se muestra una vez).
4. En el navegador del TV: `https://tu-dominio/tv/sala-principal?token=EL_TOKEN`.

## Demo local

```bash
php artisan db:seed --class=WaitingRoomDemoSeeder
```

- Pantalla: `sala-principal`
- Token fijo (solo desarrollo): `demo-tv-token-seed-only-local`

## Permisos

- Llamar / cambiar estados: `appointments.manage` (recepción, odontólogo, asistente según seed).
- CRUD pantallas y multimedia: `display_screens.manage`.

## Privacidad en TV

- Formato paciente: inicial + apellidos en mayúsculas (`TvDisplayName`).
- No se muestran DNI, nombre completo ni datos clínicos.

## Sonido y voz

- Timbre: `public/sounds/queue-bell.mp3` (añadir archivo MP3 en deploy).
- Voz: Web Speech API (`es-PE`), configurable por pantalla.
- Al llamar nuevo: animación del bloque «Último llamado» y atenuación del carrusel ~10 s.

## Hosting (Verpex)

- Actualización por `wire:poll` (sin WebSockets).
- YouTube en iframe puede requerir mute/autoplay según el navegador del TV.

## QA visual

- Resolución objetivo: **1920×1080**.
- Verificar contraste, leyenda de estados (Citado / En espera / En atención) y contador «En espera».
