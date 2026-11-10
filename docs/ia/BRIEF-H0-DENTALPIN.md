# Brief H0 – Mapa DentalPin -> Laravel (solo análisis)

Dueño: Brayan. Español. Coordina: bot "Coordinador clinica".

## Objetivo
Comparar los módulos de `referencia/clinicareferencia_extracted/dentalpin-main/backend/app/modules/` (Python, licencia BSL, uso privado del consultorio) con este sistema Laravel 12 + Livewire 3, para luego portar a Laravel lo que falte y sea útil.

## Salida (única)
Crear `docs/MAPA-DENTALPIN.md` con una tabla:
`módulo | qué hace (1 línea) | en Laravel: tengo / a medias / falta | prioridad (alta/media/baja/no aplica en Perú) | archivos Laravel relacionados`
Al final, una lista "Orden sugerido de port" con los 10 primeros.
Marca "no aplica en Perú" a: india_gst, razorpay, sdi_it, verifactu, nav_online, sistema_ts y similares de otros países.

## Cómo (evitar que se llene el contexto)
- Por módulo lee solo: `manifest.py` (o `__init__.py`) y los nombres de archivos (`ls`). Nada de leer archivos completos; máximo `head -40`.
- Laravel: mira `routes/`, `app/Models/` (nombres), `database/migrations/` (nombres) y `resources/views/livewire/pages/` (nombres).
- Escribe el md por partes (cada 10 módulos), no al final.

## Prohibido
- No escribir ni cambiar código, migraciones, tests ni config. Solo crear `docs/MAPA-DENTALPIN.md` y añadir una entrada en `docs/ia/CLAUDE-LOG.md`.
- No tocar odontograma MINSA NTS 188, colores, diseño ni roles.
- No commit, push ni merge. No arrancar servidores ni MySQL.
