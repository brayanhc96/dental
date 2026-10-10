# Colaboración entre Claude y Cursor

> Complementa `docs/agentes/REGLAS-COMPARTIDAS.md`. Si hay conflicto en **quién hace qué**, gana **REGLAS-COMPARTIDAS §2**; este archivo manda en **bitácoras, handoff y no tocar el archivo del otro**.

Origen: paquete Grok `colaboracion.zip` integrado al repo Clínica dental.

---

## Roles (resumen)

| Asistente | Rol |
|-----------|-----|
| **Cursor** (Grok / Composer) | Construcción **día a día**: pantallas Livewire, módulos rutinarios, tests, arreglos rápidos, **terminal** (composer, artisan, pint, pest). |
| **Claude** (Opus alto) | Lo **difícil**: odontograma MINSA, reglas de presupuesto, **portal** paciente, migraciones y esquema, seguridad, errores que Cursor no resuelve, revisión de módulos pesados. |

Ramas: `feat/cursor-<modulo>` · `feat/claude-<modulo>`. Nada directo a `main` sin el humano.

---

## Dos tipos de “tareas”

| Archivo | Uso |
|---------|-----|
| **`docs/coordinacion/TAREAS.md`** | Tablero kanban (estados, fases, ramas). Ambos leen; actualizan estado según `REGLAS-COMPARTIDAS`. |
| **`docs/ia/TAREAS.md`** | **Log cronológico compartido**: solo **añadir líneas al final**, con nombre del agente. Handoff rápido. |

---

## Bitácoras (una por asistente)

| Archivo | Solo escribe |
|---------|----------------|
| `docs/ia/CURSOR.md` | **Cursor** |
| `docs/ia/CLAUDE-LOG.md` | **Claude** |

Al terminar **cada** tarea, agregar al final de **tu** bitácora:

```markdown
## AAAA-MM-DD HH:MM (America/Lima) · <módulo / tarea>

- Qué hice:
- Archivos tocados:
- Decisiones tomadas y por qué:
- Pendientes / dudas para el otro asistente o el usuario:
- Tests: comando y resultado
```

Y una línea breve al final de `docs/ia/TAREAS.md`, por ejemplo:

`- [2026-10-09 21:00 Cursor] feat/patients-ui: listado Livewire listo; falta ubigeo → ver CLAUDE-LOG si migración.`

---

## Reglas obligatorias

1. **Nunca** editar, sobrescribir, renombrar ni borrar la bitácora del otro (`CURSOR.md` vs `CLAUDE-LOG.md`).
2. **Nunca** borrar ni recortar documentos de especificación. Cambios propuestos → tu bitácora + esperar aprobación; luego añadir sección «Cambio vN» **sin** quitar texto anterior (`SEGURIDAD-EDICION.md`).
3. Las bitácoras y `docs/ia/TAREAS.md` **solo crecen** (append); no reescribir entradas pasadas.
4. Antes de empezar: leer este archivo, **últimas entradas de la bitácora del otro**, `docs/coordinacion/TAREAS.md` y `docs/ia/TAREAS.md`.
5. **Un asistente a la vez** por módulo en curso (ver kanban).
6. Si el código del otro parece mal: **no reescribir en silencio** — anotar en tu bitácora y en `docs/ia/TAREAS.md` (y kanban si aplica).
7. No borrar archivos del proyecto sin aprobación explícita del usuario.
8. No copiar código de DentalPin u otros (BSL); solo especificación y diseño propio.
9. Odontograma: **NTS 188-MINSA/DGIESP-2022** (vigente; reemplaza a la RM 272-2019) según `guia-construccion-dentiflow-v2.md` / `docs/normativa/`. No inventar hallazgos; marcar «pendiente de confirmar».

---

## Fuentes de verdad (lectura; cambios con cuidado)

| Ruta en este repo |
|-------------------|
| `docs/agentes/COMPARTIDO.md` |
| `docs/coordinacion/MODELO-DATOS.md` |
| `docs/referencia/prompts_laravel.md` + `prompts-v2.md` |
| `docs/referencia/matriz-funcionalidades-unificada.md` |
| `docs/especificacion-funcional.md` *(cuando exista)* |
| `database/data/minsa_hallazgos.json` *(cuando exista)* |
| `docs/normativa/` |

---

## Herramientas

- **Cursor:** `.cursor/rules/` incluye `colaboracion.mdc` + `reglas-compartidas.mdc`.
- **Claude:** `CLAUDE.md` en la raíz del repo.
