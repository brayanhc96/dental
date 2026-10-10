# Referencias funcionales (solo diseño)

Material para **definir** el producto Perú (Laravel). **No copiar código** de terceros; reimplementar con criterio propio y normativa MINSA.

| Fuente | Archivo | Qué aporta |
|--------|---------|------------|
| Especificación base del repo | `docs/agentes/COMPARTIDO.md` §5–7 | Módulos, fases MVP, stack, Perú |
| Código de referencia (DentalPin) | `analisis-dentalpin.md` + `referencia/clinicareferencia.zip` | Profundidad de dominio, entidades, módulos opcionales |
| Auditoría UX demo SaaS (oct 2026) | `informe-funcionalidades-saas-demo.md` + `referencia/informe_funcionalidades.pptx` | Pantallas, flujos, CRM/reactivación, finanzas |
| Guía construcción v2 (mismo sistema) | `guia-construccion-dentiflow-v2.md` + `prompts-v2.md` + `referencia/guia_prompts_cursor_claude_v2.pptx` | Modelo de datos, design tokens, prompts 0–11, odontograma NTS 188, QA |
| **Matriz unificada** | `matriz-funcionalidades-unificada.md` | Prioridad y fase al combinar las fuentes |
| **Prompts Laravel (Claude)** | `prompts_laravel.md` + **`CLAUDE.md` raíz** | Un módulo/sesión; tests + commit al cerrar |

**Orden de lectura para agentes:** `COMPARTIDO.md` → `matriz-funcionalidades-unificada.md` → el análisis de la fuente que toque la tarea.

**Claude Code:** reglas en `CLAUDE.md` (raíz); copiar un bloque de `prompts_laravel.md` por sesión.

**Colaboración Cursor ↔ Claude:** `docs/colaboracion/COLABORACION-IA.md` y bitácoras en `docs/ia/`.

## Subido el 2026-10-09 (fuente principal)

| Archivo | Para qué |
|---------|----------|
| `docs/especificacion/especificacion.md` | Funciones, mejoras, roles y permisos, reportes (**fuente principal**) |
| `docs/especificacion/modelo_datos.md` | Modelo de datos de referencia |
| `docs/especificacion/prompts_laravel.md` | Prompts M0–M14 (versión completa; la de esta carpeta es la corta de Cursor) |
| `docs/normativa/NTS188-MINSA-2022.pdf` | NTS N.° 188-MINSA/DGIESP-2022 (odontograma) |
| `docs/normativa/minsa_hallazgos.json` | 38 hallazgos; se copiará a `database/data/` en F1-01 |

## Pendiente de subir al repo (humano)

> Histórico: los 4 primeros ítems ya están cubiertos por la tabla anterior.

| Archivo | Para qué |
|---------|----------|
| `database/data/minsa_hallazgos.json` | Seed catálogo NTS 188 (38 hallazgos) — citado en guía v2 y Prompt 0 |
| `docs/especificacion-funcional.md` | Autoridad producto Perú (complementa matriz) |
| `docs/mejoras.md` | Mejoras explícitas vs réplica |
| `docs/normativa/*.pdf` | PDFs MINSA oficiales |
| Opcional: regenerar `prompts-v2.md` | `python docs/referencia/_build_prompts_v2.py` si cambias el pptx v2 |

Binarios ya en `referencia/`: `clinicareferencia.zip`, `informe_funcionalidades.pptx`, `guia_prompts_cursor_claude_v2.pptx`. Carpeta extraída `clinicareferencia_extracted/` — local, no obligatoria en git.
