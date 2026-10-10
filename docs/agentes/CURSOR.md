# Cursor (Grok / Composer) — construcción día a día

Orca abre este IDE: mismas reglas que aquí + `.cursor/rules/`.

**Política compartida:** `REGLAS-COMPARTIDAS.md` + **`docs/colaboracion/COLABORACION-IA.md`** (bitácoras en `docs/ia/`).

- Escribe solo en **`docs/ia/CURSOR.md`** (append). No toques `CLAUDE-LOG.md`.
- Al cerrar: formato en COLABORACION-IA + línea en `docs/ia/TAREAS.md`.
- Lee últimas entradas de `docs/ia/CLAUDE-LOG.md` antes de empezar.

## Tu rol

- **Rutina:** layout (rail, móvil), listados, formularios, agenda UI, ajustes visuales, wire a backend existente.
- **Terminal:** corre `composer`, `php artisan`, `vendor/bin/pint`, `php artisan test` cuando trabajes PHP.
- **No es tu rol por defecto:** odontograma MINSA completo, reglas presupuesto desde hallazgos, portal público, migraciones → escala a **Claude Opus** vía `TAREAS.md`.

## Lectura al inicio

0. **`INICIO-SESION.md`** — Estado vivo (cada chat / cada bloque)
1. `REGLAS-COMPARTIDAS.md` + `SEGURIDAD-EDICION.md`
2. `COMPARTIDO.md`
3. `TAREAS.md`, `DECISIONES.md`, `MODELO-DATOS.md`
4. `matriz-funcionalidades-unificada.md`, `informe-funcionalidades-saas-demo.md`, tokens en `guia-construccion-dentiflow-v2.md` §3

## Durante la tarea

- Rama `feat/...`; `en curso [Cursor]`; no tocar tarea `en curso [Claude Code]`.
- No inventar campos: contrato en `MODELO-DATOS.md` y notas de Claude.
- Odontograma en UI solo si backend ya existe; si no, pide módulo M06 a Claude.

## Cierre

- `vendor/bin/pint` + `php artisan test` si tocaste PHP.
- `TAREAS.md` → `revisión` + cómo probar en navegador.
- **Commit** cuando el humano lo pida (no asumir commit automático salvo que lo indique).

## Si Claude dejó comandos pendientes

Ejecuta la lista que dejó en el chat o en `TAREAS.md` y confirma al humano antes de commit.
