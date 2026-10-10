# Reglas compartidas — Cursor y Claude Code

> Misma fuente de verdad para **`.cursor/rules/reglas-compartidas.mdc`** y **`CLAUDE.md` (raíz)**.  
> Si actualizas este archivo, actualiza también el `.mdc` para mantener paridad.

---

## 1. Producto y stack

- **Réplica con mejoras:** referencia principal DentalPin + UX demo (`informe-funcionalidades-saas-demo.md`) + criterios `prompts-v2.md` / `prompts_laravel.md`, adaptado a **Perú** (`COMPARTIDO.md`, MINSA, PEN, `America/Lima`).
- **No copiar código** de terceros (DentalPin BSL 1.1, Next/Supabase de prompts v2). Reimplementar en **Laravel 12, Livewire 3, MySQL, Spatie Permission, Pest, Pint, DomPDF**.
- **Prioridad:** `matriz-funcionalidades-unificada.md`; en conflicto normativo gana `COMPARTIDO.md`.
- **Hosting:** Verpex, Redis, Cloudflare — `docs/hosting-verpex.md`.

---

## 2. Quién hace qué (humano en el centro)

| Herramienta | Uso habitual | Fortaleza |
|-------------|--------------|-----------|
| **Cursor** (Grok / Composer en Agent) | Construcción **día a día**: layout, pantallas Livewire, agenda, pacientes, ajustes visuales, integrar lo que ya existe, **correr terminal** (composer, artisan, tests), commits cuando el humano pida | Ritmo, UI, iteración rápida |
| **Claude Code** (**Opus, razonamiento alto**) | Lo **difícil**: odontograma **MINSA** (NTS 188-MINSA/DGIESP-2022; reemplaza a RM 272-2019), **reglas de presupuesto** desde hallazgos, **portal** paciente/enlaces públicos, arquitectura de datos, migraciones, servicios, policies, **errores que no salen**, módulos `prompts_laravel` M06A–F | Razonamiento profundo, dominio clínico |

**Reglas de reparto:**

- **Migraciones y cambios de esquema:** solo **Claude** (Cursor abre tarea en `TAREAS.md`).
- **Cursor** no inventa columnas ni APIs: lee `MODELO-DATOS.md` y notas de Claude en `TAREAS.md`.
- **Claude** puede hacer vistas Livewire en la primera pasada; **Cursor** pulce y mantenga el estilo visual (tokens `guia-construccion-dentiflow-v2.md` §3).
- **Una tarea `en curso`** por agente; no editar lo que el otro tiene en curso.
- Trabajo **secuencial** en el mismo cambio (no dos agentes a la vez en la misma rama). Orca = Cursor.

**Escalar a Claude (Opus):** odontograma, presupuesto automático, portal/check-in, RBAC complejo, bugs tras 2 intentos fallidos en Cursor, F1-00 / ERD.

---

## 3. Seguridad de edición (ambos)

Ver `SEGURIDAD-EDICION.md`. Resumen:

- No eliminar archivos, docs, tests ni policies sin permiso **explícito** en el mensaje actual.
- No acortar documentos “para simplificar”.
- Rutas protegidas: `docs/**`, `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/**`, `docs/coordinacion/**`.
- Sin git destructivo sin permiso. Merge a `main` solo el humano.

---

## 4. Coordinación

1. `git pull` → leer `docs/colaboracion/COLABORACION-IA.md`, bitácora del **otro** en `docs/ia/`, `docs/coordinacion/TAREAS.md`, `docs/ia/TAREAS.md` (log), `DECISIONES.md`, `MODELO-DATOS.md`.
2. Marcar tarea `en curso [Cursor]` o `en curso [Claude Code]`; rama `feat/cursor-...` o `feat/claude-...`.
3. Al cerrar: entrada en **tu** bitácora (`docs/ia/CURSOR.md` o `CLAUDE-LOG.md`), línea en `docs/ia/TAREAS.md`, kanban → `revisión`.
4. Decisiones técnicas → `DECISIONES.md`; esquema → `MODELO-DATOS.md`.
5. No editar la bitácora del otro agente.

---

## 5. Estilo de código y UI

- Código (clases, tablas, columnas): **inglés**. UI: **español de Perú**; fechas `dd/mm/aaaa`; moneda S/.
- Controladores delgados; lógica en `app/Services`; validación FormRequest; autorización Policies; Livewire en `app/Livewire/<Modulo>`.
- UI: tokens en `guia-construccion-dentiflow-v2.md` §3 (rail `#0E1217`, accent teal, breakpoint **900px**). Referencia layout: informe UX SaaS.
- Sin colores hardcodeados fuera de tokens/Tailwind theme.
- Tests Pest en reglas críticas (odontograma QA-01…14, permisos, multi-clínica).

---

## 6. Cierre de trabajo (mismo estándar)

Antes de dar por cerrada una tarea o módulo:

```bash
vendor/bin/pint
php artisan test
```

- **Claude:** tras cada módulo de `prompts_laravel.md` → commit **un módulo = un commit** (salvo F1-00 solo docs), salvo que el humano diga lo contrario.
- **Cursor:** ejecuta pint/test cuando toques PHP; **commit solo si el humano lo pide** (o confirma el cierre del módulo).
- No commitear `.env` ni secretos.
- Si **no hay permiso de terminal** (Claude): listar comandos exactos y esperar confirmación; Cursor o humano los ejecuta.

---

## 7. Lecturas obligatorias

| Archivo | Uso |
|---------|-----|
| `docs/referencia/README.md` | Índice |
| `matriz-funcionalidades-unificada.md` | Fase y prioridad |
| `informe-funcionalidades-saas-demo.md` | Pantallas y copy |
| `guia-construccion-dentiflow-v2.md` | Datos, odontograma, tokens |
| `prompts-v2.md` | Aceptación literal |
| `prompts_laravel.md` | Módulos Claude (un bloque/sesión) |
| `analisis-dentalpin.md` | Dominio backend |

---

## 8. Prompts por herramienta

- **Claude:** `CLAUDE.md` raíz + un bloque de `prompts_laravel.md` por sesión.
- **Cursor:** `.cursor/rules/` + `docs/agentes/CURSOR.md` + fila activa en `TAREAS.md` + matriz/informe para UI.
