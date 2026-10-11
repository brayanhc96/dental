# AGENTS.md — Índice del proyecto (Clínica dental, Perú)

Punto de entrada para humanos y herramientas. El contenido **completo** del producto y la coordinación está en `docs/agentes/` (no resumir ni eliminar secciones allí).

## Lectura rápida

| Orden | Archivo | Quién |
|-------|---------|--------|
| 1 | [`docs/agentes/REGLAS-COMPARTIDAS.md`](docs/agentes/REGLAS-COMPARTIDAS.md) | **Cursor + Claude + Grok** — mismo estilo (`.cursor/rules` + `CLAUDE.md`) |
| 2 | [`docs/agentes/SEGURIDAD-EDICION.md`](docs/agentes/SEGURIDAD-EDICION.md) | **Todos** — no borrar sin permiso |
| 3 | [`docs/agentes/COMPARTIDO.md`](docs/agentes/COMPARTIDO.md) | Todos — contexto, stack, MINSA, fases |
| 4 | [`docs/agentes/CURSOR.md`](docs/agentes/CURSOR.md) | Cursor (Grok/Composer) — día a día |
| 4 | [`docs/agentes/CLAUDE.md`](docs/agentes/CLAUDE.md) | Claude Opus — odontograma, presupuesto, portal, datos |
| 5 | [`docs/coordinacion/TAREAS.md`](docs/coordinacion/TAREAS.md) | Tablero kanban |
| 6 | [`docs/colaboracion/COLABORACION-IA.md`](docs/colaboracion/COLABORACION-IA.md) | Bitácoras `docs/ia/` + handoff |
| 7 | [`docs/agentes/CURSOR-CHECKLIST-FASES.md`](docs/agentes/CURSOR-CHECKLIST-FASES.md) | Cierre de fase: tests + navegador; qué ya está en M0 y qué no rehacer |
| 0 | [`docs/agentes/INICIO-SESION.md`](docs/agentes/INICIO-SESION.md) | **Cada chat nuevo:** estado vivo (rama, commit, en curso, siguiente bloque) — Cursor + Claude + Grok |
| — | [`docs/agentes/GUIA-CHATS-Y-CIERRE.md`](docs/agentes/GUIA-CHATS-Y-CIERRE.md) | **Humano:** abrir/cerrar chat, commit vs stash, frases copiables |
| — | [`docs/agentes/CURSOR-NUEVO-USUARIO.md`](docs/agentes/CURSOR-NUEVO-USUARIO.md) | **Nueva cuenta Cursor / perfil Windows:** qué viaja en el repo y cómo reinstalar Ponytail, Agent Skills, Caveman, UI |

## Herramientas

- **Claude Code:** lee `CLAUDE.md` en la raíz (incluye `@` a los MD de `docs/agentes/`).
- **Cursor / Orca:** reglas en [`.cursor/rules/`](.cursor/rules/) + guías anteriores.
- **Grok CLI (Orca, Super Grok):** lee este AGENTS.md; antes de trabajar lee siempre docs/agentes/INICIO-SESION.md, REGLAS-COMPARTIDAS.md y SEGURIDAD-EDICION.md, y sigue CURSOR.md como guía del día a día.

## Flujo humano habitual

**Cursor** (Grok/Composer) rutina UI + terminal; **Claude Opus** lo difícil. Secuencial; una tarea `en curso`. Ver `REGLAS-COMPARTIDAS.md` §2. Grok (Orca) puede hacer el mismo trabajo que Cursor, siempre de forma secuencial y con una sola tarea en curso.

## Coordinación viva

- [`docs/coordinacion/DECISIONES.md`](docs/coordinacion/DECISIONES.md) — ADR
- [`docs/coordinacion/MODELO-DATOS.md`](docs/coordinacion/MODELO-DATOS.md) — ERD Mermaid
- [`docs/coordinacion/SEGURIDAD-SAAS-ROADMAP.md`](docs/coordinacion/SEGURIDAD-SAAS-ROADMAP.md) — fases A/B/C (plataforma, por módulo, pre-GA) + checklist deploy
- [`docs/operaciones/RESPUESTA-INCIDENTES.md`](docs/operaciones/RESPUESTA-INCIDENTES.md) — respuesta a incidentes (rellenar contactos)

## Especificación de producto (cuando la subas)

`docs/especificacion-funcional.md`, `mejoras.md`, `roles-permisos.md`, `reportes.md`, `docs/normativa/*.pdf`

## Hosting producción

Verpex (2 GB), MySQL, Redis, Cloudflare — [`docs/hosting-verpex.md`](docs/hosting-verpex.md)

## Referencias de producto (réplica + mejoras)

Índice completo: [`docs/referencia/README.md`](docs/referencia/README.md)

| Prioridad | Fuente |
|-----------|--------|
| 1 | `docs/agentes/COMPARTIDO.md` + `matriz-funcionalidades-unificada.md` |
| 2 | UX demo: `informe-funcionalidades-saas-demo.md` + `referencia/informe_funcionalidades.pptx` |
| 3 | Datos/prompts: `guia-construccion-dentiflow-v2.md` + `prompts-v2.md` + pptx v2 |
| 4 | Dominio profundo: `analisis-dentalpin.md` + `referencia/clinicareferencia.zip` |

Primera pasada: **Claude Opus (alto)** — reglas en [`CLAUDE.md`](CLAUDE.md), un módulo de [`prompts_laravel.md`](docs/referencia/prompts_laravel.md) por sesión (tests + commit). Luego **Cursor**.

---

*El texto íntegro que antes vivía solo en este archivo está preservado en `docs/agentes/COMPARTIDO.md`.*

**Único índice en raíz:** solo este `AGENTS.md`. Claude entra por `CLAUDE.md` → `docs/agentes/*` (no hay segundo AGENTS).
