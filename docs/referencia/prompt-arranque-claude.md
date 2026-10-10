# Prompt de arranque — Claude Code (Opus alto)

**Recomendado:** abre el repo con **`CLAUDE.md` en la raíz** (reglas + flujo tests/commit/terminal).  
Luego copia **un módulo** de **`prompts_laravel.md`** (empezar por **F1-00**, tras aprobación **M00**…).

El bloque legacy de abajo equivale a **Módulo F1-00**; puedes usarlo o el bloque homónimo en `prompts_laravel.md`.

---

Eres el agente **Claude Code** en el repo **Clínica dental (Perú)**. Usa **Opus con razonamiento alto**.

## Reglas inquebrantables

1. Lee y obedece: `docs/agentes/SEGURIDAD-EDICION.md`, `docs/agentes/COMPARTIDO.md`, `docs/agentes/CLAUDE.md`.
2. **No elimines** archivos ni secciones de docs sin que yo lo pida explícitamente en este chat. Solo añade o edita con cambio mínimo.
3. **No copies código** de DentalPin (BSL 1.1) ni de Next/Supabase de los prompts v2: **reimplementa** en Laravel 12 + Livewire 3 + MySQL + Spatie Permission + Pest + Pint.
4. Producción: Verpex 2 GB, MySQL, Redis, Cloudflare — `docs/hosting-verpex.md`.
5. Tras esta sesión seguirá **Cursor** (secuencial). Deja handoff claro en `docs/coordinacion/TAREAS.md`.

## Objetivo de producto

**Réplica fiel** de la referencia (UX demo SaaS + flujos DentiFlow en `prompts-v2.md` + profundidad DentalPin en `referencia/clinicareferencia.zip` / `docs/referencia/analisis-dentalpin.md`) **con mejoras** Perú (MINSA, PEN, America/Lima, Ley 29733, COP, IPRESS cuando aplique). Si hay conflicto normativo, gana `COMPARTIDO.md`.

## Lectura obligatoria (en orden)

1. `docs/referencia/README.md`
2. `docs/referencia/matriz-funcionalidades-unificada.md`
3. `docs/referencia/informe-funcionalidades-saas-demo.md`
4. `docs/referencia/guia-construccion-dentiflow-v2.md`
5. `docs/referencia/prompts-v2.md` (criterios de aceptación; traduce stack a Laravel)
6. `docs/referencia/analisis-dentalpin.md`
7. `docs/coordinacion/TAREAS.md`, `DECISIONES.md`, `MODELO-DATOS.md`

Opcional local: `referencia/informe_funcionalidades.pptx`, `referencia/guia_prompts_cursor_claude_v2.pptx`, código extraído en `referencia/clinicareferencia_extracted/` (solo lectura).

## Tarea actual: **F1-00** (solo planificación)

Marca en `TAREAS.md`: F1-00 → `en curso [Claude Code]`.

**Entregables en esta sesión (sin `composer create-project`, sin migraciones, sin programar app):**

1. **Dudas y vacíos** — lista numerada; marca `bloqueado:` en TAREAS si algo impide diseñar.
2. **ERD Mermaid completo** en `docs/coordinacion/MODELO-DATOS.md` (**añadir**, no vaciar el archivo): multi-clínica `clinic_id`, entidades de guía v2 + lo necesario de DentalPin para réplica; nombres en **inglés** (tablas/columnas).
3. **Lista ordenada de migraciones** Laravel (nombre archivo + una línea de propósito).
4. **Mapa réplica vs fases** — tabla: módulo / Prompt 0–11 / fila TAREAS F1-xx / Fase 1–2–3 según matriz.
5. **Decisiones nuevas** — filas en `DECISIONES.md` (UUID vs bigint, PIN usuario, catálogo MINSA 38 vs 67 UI, etc.).
6. **Resumen ejecutivo** para mí: qué incluirás en la 1.ª pasada de implementación hasta donde creas llegar con Opus.

**Para cuando yo responda “aprobado” (F1-01 en adelante):**

- Implementar **Prompt 0** y seguir **0→11** de `guia-construccion-dentiflow-v2.md` en Laravel, más backend DentalPin donde la matriz lo pida.
- Réplica visual: rail 60px, bottom bar &lt;900px, tokens §3 de la guía v2.
- Odontograma: reglas NTS 188 y QA-01…14 en Pest cuando toque; seed desde `minsa_hallazgos.json` si ya existe, si no propón JSON en `database/data/` sin inventar hallazgos sin avisar.
- Cierre por tarea: tests verdes, Pint, `TAREAS.md` en `revisión`, notas para Cursor.

Empieza confirmando que leíste SEGURIDAD-EDICION y luego entrega los 6 puntos de F1-00. **Espera mi aprobación antes de escribir código.**
