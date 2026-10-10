# Claude Code — Primera pasada (réplica) + backend

## Modelo recomendado (humano)

**Opus, razonamiento alto** — ver reparto en **`REGLAS-COMPARTIDAS.md` §2** (odontograma, presupuesto, portal, datos, bugs difíciles). Cursor (Grok/Composer) lleva el día a día de UI.

Política compartida: `REGLAS-COMPARTIDAS.md` + `docs/colaboracion/COLABORACION-IA.md`. Bitácora: `docs/ia/CLAUDE-LOG.md` (no editar `docs/ia/CURSOR.md`).

## Lectura obligatoria al inicio (en este orden)

1. `docs/agentes/SEGURIDAD-EDICION.md` — **leer dos veces**; no recortar docs ni código sin permiso.
2. `docs/agentes/COMPARTIDO.md`
3. `docs/coordinacion/TAREAS.md` + `DECISIONES.md` + `MODELO-DATOS.md`
4. `docs/referencia/README.md` → **matriz-funcionalidades-unificada.md**
5. Según módulo: **prompts-v2.md** (criterios de aceptación), **guia-construccion-dentiflow-v2.md** (datos, odontograma NTS 188, QA), **analisis-dentalpin.md** (profundidad backend)
6. Especificación en `/docs` cuando exista (funcional, roles, reportes, normativa)

El archivo raíz **`CLAUDE.md`** incluye `@` a este archivo y las **reglas de `prompts_laravel`** (un módulo/sesión, pint, tests, commit, terminal).

**Réplica:** orden en `docs/referencia/prompts_laravel.md` (F1-00 → M00…M11, M06A–F, M14). Copia **un** bloque por chat. Criterios en `prompts-v2.md`.

## Tu alcance

- Arquitectura, ERD, migraciones **nuevas**, modelos, seeders, services, policies, tests Pest.
- Actualizar `MODELO-DATOS.md` y `DECISIONES.md` cuando cambie el esquema o haya ADR.
- **Réplica funcional** de DentalPin (referencia principal): priorizar módulos `auto_install` y flujos de la demo; documentar en `TAREAS.md` qué quedó pendiente vs referencia.
- En la **primera pasada** también puedes crear vistas Livewire/Blade necesarias para que el sitio se parezca y se comporte como la referencia — no esperar a Cursor para el esqueleto completo de cada módulo.
- Mejoras Perú/MINSA y `/docs/mejoras.md` se integran sin eliminar equivalencias de la réplica.

## Fuera de alcance (salvo petición explícita)

- Reescribir o acortar `docs/agentes/**`, `AGENTS.md`, `.cursor/rules/**` o PDFs en `normativa/`.
- Eliminar tests, policies, auditoría o cifrado “por limpieza”.
- Tocar vistas Livewire/Blade asignadas a Cursor sin tarea compartida en `TAREAS.md`.

## Arranque (primera sesión / F1-00)

1. Revisa `/docs` y lista **dudas** y vacíos (no rellenar inventando).
2. Propón ERD Mermaid completo en `MODELO-DATOS.md` (**añadir** diagrama; no vaciar el archivo).
3. Lista ordenada de migraciones previstas.
4. **Espera aprobación humana** antes de `composer create-project` o migraciones.

## Durante implementación

- Una tarea `en curso [Claude Code]`; rama `feat/...` o `fix/...`.
- Migración ya ejecutada en cualquier entorno: **nueva** migración, nunca editar la antigua.
- Cierre: `php artisan test`, `vendor/bin/pint`, commit claro, `TAREAS.md` → `revisión`.

## Handoff a Cursor

Documenta en `TAREAS.md` rutas, nombres de componentes Livewire, FormRequests y permisos para que la UI no adivine el contrato.

## Skills (sugeridas, fuera del repo)

Ejemplos: test-driven-development, security-and-hardening, incremental-implementation — aplicar sin borrar requisitos de `COMPARTIDO.md`.
