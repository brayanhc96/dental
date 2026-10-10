# Prompts Laravel — un módulo por sesión (Claude Code)

> **Antes de copiar un módulo:** lee las reglas en el **`CLAUDE.md` de la raíz** del repo.  
> **Criterios literales de aceptación:** `prompts-v2.md` (misma numeración). **Traducción stack:** `guia-construccion-dentiflow-v2.md` §2–3.

**Uso:** copia **solo un** bloque `## Módulo …` por chat/sesión. No encadenes varios módulos sin commit intermedio.

---

## Módulo F1-00 — Planificación (sin código)

**TAREA:** `docs/coordinacion/TAREAS.md` → F1-00 `en curso [Claude Code]`.

Implementa **solo** entregables de planificación (ver `prompt-arranque-claude.md` o reglas en `CLAUDE.md`):

- Dudas/vacíos, ERD en `MODELO-DATOS.md`, lista de migraciones, mapa Prompts 0–11 ↔ TAREAS, ADR en `DECISIONES.md`.
- **Prohibido:** `composer create-project`, migraciones, código de aplicación.
- **Cierre:** actualizar `TAREAS.md`; **sin commit** de código app (solo docs si los tocaste). Esperar humano: **«aprobado»**.

---

## Módulo M00 — Arranque (Prompt 0)

**TAREA:** F1-01 · Rama: `feat/base-bootstrap`

**Lee:** `prompts-v2.md` Diapositiva 5 · `guia-construccion-dentiflow-v2.md` §2–4 · `hosting-verpex.md`

**Implementa (Laravel 12):**

- Proyecto con Livewire 3, Tailwind, Pest, Pint, Spatie Permission (preparado).
- Tokens diseño en CSS/Tailwind (`guia` §3); fuentes Inter / Plus Jakarta / Space Grotesk.
- Migraciones acordadas en F1-00; tablas con `clinic_id`, `timestamps`; global scope clínica.
- `database/data/minsa_hallazgos.json` + seeder `catalogo_minsa` si el JSON existe; si no, seeder vacío + nota en TAREAS.
- `.env.example` (MySQL, Redis), README arranque local (Herd/Laragon).
- Tests mínimos: app bootea, scope clínica en un modelo de prueba.

**Réplica:** no UI completa aún; base alineada a esquema guía v2 (nombres en inglés en BD).

**Cierre:** pint → test → commit `feat(base): bootstrap Laravel, tokens, core migrations` → TAREAS F1-01 `revisión`.

---

## Módulo M01 — Layout (Prompt 1)

**TAREA:** F1-16 · Rama: `feat/layout-shell`

**Lee:** `prompts-v2.md` Diapositiva 8 · `informe-funcionalidades-saas-demo.md` §2 (nav)

**Implementa:**

- `resources/views/layouts/app.blade.php` + componentes: rail 60px (`--rail`), ítems Inicio / Seguimiento (badge) / Pacientes / Agenda / Finanzas (S/).
- Tema claro/oscuro (sesión o localStorage); breakpoint **900px** → bottom bar 5 ítems.
- `PageHeader`, `Card`, botones (primary navy, accent teal, whatsapp outline).
- Rutas placeholder autenticadas (middleware después en M02).

**Cierre:** pint → test (ej. layout renderiza) → commit `feat(layout): shell rail, theme, mobile nav` → TAREAS.

---

## Módulo M02 — Auth clínica + PIN usuario (Prompt 2)

**TAREA:** F1-03 + F1-17 · Rama: `feat/auth-pin`

**Lee:** `prompts-v2.md` Diapositiva 10 · `matriz` fila permisos

**Implementa:**

- Nivel 1: login clínica (email/password), sesión Laravel.
- Nivel 2: selector usuario + PIN (`pin_hash` bcrypt), cookie usuario 12h, `pin_intentos` rate limit.
- Spatie roles: admin, doctor, reception (+ assistant si en COMPARTIDO); `acceso_clinico` / «ve historiales».
- Middleware: sin cookie usuario → `/quien-eres`; policies base.
- Chip «Viendo como» (solo admin, solo filtros UI).

**Cierre:** pint → `php artisan test` (auth, policies) → commit `feat(auth): clinic login and staff PIN` → TAREAS.

---

## Módulo M03 — Inicio / tablero (Prompt 3)

**TAREA:** nueva fila o Fase 2 en matriz · Rama: `feat/dashboard-home`

**Lee:** `prompts-v2.md` Diapositiva 12 · informe §3.1

**Implementa:**

- `Livewire\Dashboard\Home`: saludo, fecha es-PE, buscador pacientes (combobox).
- Cards: acciones del día, semana, citas hoy, tratamientos por continuar (datos reales o seed).
- Wire poll 60s opcional; chip DEMO admin.

**Cierre:** pint → test → commit `feat(dashboard): home daily board` → TAREAS.

---

## Módulo M04 — Pacientes directorio + alta (Prompt 4)

**TAREA:** F1-05 + F1-06 · Rama: `feat/patients`

**Lee:** `prompts-v2.md` Diapositiva 14 · `analisis-dentalpin.md` §4.2

**Implementa:**

- CRUD backend: Service, FormRequest, Policy, paginación, búsqueda.
- UI: directorio A–Z, alta dos columnas (datos + ficha clínica), adulto/niño, DNI, +51.
- Ubigeo INEI si está en ERD; si no, ADR + campo texto.

**Cierre:** pint → test (CRUD, policy otra clínica) → commit `feat(patients): directory and registration` → TAREAS.

---

## Módulo M05 — Ficha, historial, IHOS (Prompt 5)

**TAREA:** F1-09 parcial · Rama: `feat/patient-chart`

**Lee:** `prompts-v2.md` Diapositiva 16 · informe §3.7–3.8

**Implementa:**

- Ficha hub: cabecera, tarjetas visita/odontograma/presupuesto (placeholders OK).
- Drawer historial clínico; auditoría accesos HC.
- IHOS 6 piezas si en matriz F2 — puede quedar stub con ADR.

**Cierre:** pint → test → commit `feat(patients): chart and clinical history shell` → TAREAS.

---

## Módulo M06A — Odontograma base FDI (Prompt 6A)

**Rama:** `feat/odontogram-base` · **Lee:** `prompts-v2.md` Diapositiva 19 · `guia` §6.1

**Implementa:** modelos `odontogram`, dentición adulto/niño/mixta; UI lienzo FDI; migraciones.

**Cierre:** pint → test → commit `feat(odontogram): FDI base and dentition modes` → TAREAS.

---

## Módulo M06B — Catálogo MINSA (Prompt 6B)

**Rama:** `feat/odontogram-catalog` · **Lee:** Diapositiva 21

**Implementa:** `catalogo_minsa` completo; buscador; colores solo azul/rojo NTS.

**Cierre:** pint → test → commit `feat(odontogram): MINSA catalog seed and picker` → TAREAS.

---

## Módulo M06C — Modos de marcado (Prompt 6C)

**Rama:** `feat/odontogram-marking` · **Lee:** Diapositiva 23

**Implementa:** pieza, zona, entre piezas, lápiz (persistencia `hallazgo`).

**Cierre:** pint → test → commit `feat(odontogram): marking modes` → TAREAS.

---

## Módulo M06D — Reglas automáticas (Prompt 6D)

**Rama:** `feat/odontogram-rules` · **Lee:** Diapositiva 25 · `guia` §6.3

**Implementa:** CE/CD, RR, extracción, etc. en Service.

**Cierre:** pint → test (reglas unitarias) → commit `feat(odontogram): auto finding rules` → TAREAS.

---

## Módulo M06E — Presupuesto desde odontograma (Prompt 6E)

**Rama:** `feat/budget-from-chart` · **Lee:** Diapositiva 27 · Fase 2 matriz

**Implementa:** sugerencias tratamiento, líneas presupuesto, subtotales.

**Cierre:** pint → test → commit `feat(budget): lines from odontogram findings` → TAREAS.

---

## Módulo M06F — QA odontograma (Prompt 6F)

**TAREA:** F1-10/F1-11 · Rama: `feat/odontogram-qa`

**Lee:** Diapositiva 29 · `guia` §6.5 — casos **QA-01…14** en Pest.

**Implementa:** tests que fallen si regresión; completar UI colores MINSA NTS 188-MINSA/DGIESP-2022 (reemplaza RM 272-2019) donde aplique.

**Cierre:** pint → `php artisan test` (suite odontograma) → commit `test(odontogram): QA-01 through QA-14` → TAREAS.

---

## Módulo M07 — Agenda (Prompt 7)

**TAREA:** F1-07 + F1-08 · Rama: `feat/appointments`

**Lee:** Diapositiva 31 · informe §3.3–3.4

**Implementa:** FullCalendar mes+día, estados cita, color doctor, cumpleaños (si F2, stub OK).

**Cierre:** pint → test → commit `feat(agenda): calendar and appointment states` → TAREAS.

---

## Módulo M08 — Seguimiento CRM (Prompt 8)

**Rama:** `feat/crm-followup` · **Lee:** Diapositiva 33 · informe §3.5

**Implementa:** 4 pestañas, `contacto_log`, secuencia 0/20/65 días, badge sidebar.

**Cierre:** pint → test → commit `feat(crm): contact queues and metrics` → TAREAS.

---

## Módulo M09 — Finanzas (Prompt 9)

**TAREA:** F1-12 + F1-13 · Rama: `feat/finance`

**Lee:** Diapositiva 35 · informe §3.13–3.14

**Implementa:** resumen mes, caja básica, métodos PEN; candados plan (flags).

**Cierre:** pint → test → commit `feat(finance): summary and cash register` → TAREAS.

---

## Módulo M10 — Ajustes (Prompt 10)

**TAREA:** F1-04 · Rama: `feat/settings`

**Lee:** Diapositiva 37

**Implementa:** clínica, servicios/precios, usuarios, plantillas mensaje, horarios.

**Cierre:** pint → test → commit `feat(settings): clinic services users templates` → TAREAS.

---

## Módulo M11 — Móvil + PWA (Prompt 11)

**Rama:** `feat/mobile-pwa` · **Lee:** Diapositiva 39

**Implementa:** responsive <900px, manifest opcional, safe-area.

**Cierre:** pint → test → commit `feat(ui): mobile polish and PWA manifest` → TAREAS.

---

## Módulo M14 — PDF receta y consentimiento (COMPARTIDO F1)

**TAREA:** F1-14 + F1-15 · Rama: `feat/pdf-clinical`

**Lee:** COMPARTIDO §5 · DentalPin `prescriptions` / `documents`

**Implementa:** DomPDF, inmutabilidad receta emitida, consentimientos.

**Cierre:** pint → test → commit `feat(pdf): prescription and consent templates` → TAREAS.
