# Inicio de sesión (handoff vivo)

> **Cartel en la puerta** para cada chat nuevo (Cursor y Claude).  
> Mantén corto: solo estado actual. El detalle va en `docs/ia/CURSOR.md` / `docs/ia/CLAUDE-LOG.md`.

**Quién actualiza:** quien cierre un commit o un bloque commiteable debe refrescar la sección **Estado vivo** (y la fecha). No borres secciones fijas de este archivo.

---

## Lectura obligatoria al arrancar (tarea no trivial)

1. Esta sección **Estado vivo**
2. Fila `en curso` en [`docs/coordinacion/TAREAS.md`](../coordinacion/TAREAS.md)
3. Últimas **2–3** entradas de [`docs/ia/CURSOR.md`](../ia/CURSOR.md) (Cursor) o, si eres Claude, también esas entradas + tu [`docs/ia/CLAUDE-LOG.md`](../ia/CLAUDE-LOG.md)
4. Si tocas permisos o datos: [`docs/coordinacion/DECISIONES.md`](../coordinacion/DECISIONES.md)

Checklist de cierre de fase M0: [`CURSOR-CHECKLIST-FASES.md`](CURSOR-CHECKLIST-FASES.md).

Ritual abrir/cerrar chat (frases copiables, commit vs stash): [`GUIA-CHATS-Y-CIERRE.md`](GUIA-CHATS-Y-CIERRE.md).

Nueva cuenta Cursor o perfil Windows (reinstalar hooks/skills): [`CURSOR-NUEVO-USUARIO.md`](CURSOR-NUEVO-USUARIO.md).

---

## Estado vivo

| Campo | Valor |
|-------|--------|
| **Actualizado** | 2026-10-11 (America/Lima) — Oleada 10 portal M12B en `feat/integration` (Composer 2.5; no Haiku en oleadas réplica). Ver commit en bitácora `docs/ia/CURSOR.md`. |
| **Modelo réplica (oleadas 9–10)** | **Composer 2.5** (pedido humano 2026-10-11). La fila F1-18 citaba «Haiku» por error de routing; corregido en kanban. |
| **Oleada 0 (2026-10-10, worker)** | rama `feat/integration` desde `329ade9`: backup verificado en local (F1-SEC-03 en revisión), nav `cash.session`, README seeders. **GATE-0 BLOQUEADO** por PHPStan (11 errores fuera del carril; ver `docs/ia/CURSOR.md`). ODO congelado hasta GATE-O |
| **Rama de trabajo** | `feat/cursor-seguridad` (Oleada 0 en `feat/integration`) |
| **Último commit** | `7293b62` (docs); bloque seguridad 10 commits hasta `f8ed1f2`; odontograma previo `e0a8430` |
| **Kanban en curso** | F1-11 rediseño odontograma (partes b–f pendientes; esperar «sigue») |
| **Kanban en revisión** | F1-01…F1-13 + parche seguridad |
| **Working tree** | fuera de seguridad: `.cursor/rules/*`, `AGENTS.md`, WIP presupuesto odontograma (sin commit) |

### Ya hecho (no rehacer)

- Laravel 12 + Breeze Livewire, login español, tokens UI, rail 60px, `/_componentes` (local)
- PHPStan 6, páginas error 403–500, CI en `.github/workflows/ci.yml` (sin push a remoto)
- `spatie/laravel-permission`: 4 roles, 36 permisos, `RolesAndPermissionsSeeder`, `Gate::before` admin
- Admin demo: `admin@consultorio.test` / `password`
- Columnas de `users` (perfil, PIN nullable, soft delete) y `audit_logs` con listeners `auth.login` / `auth.login_failed` / `auth.logout`. Sin `can_view_clinical` ni `clinic_id`. Hora en UTC.
- M1 usable: Equipo, auditoría (hora Lima), throttle 5/10 min, cambio obligatorio de contraseña, PIN solo en `trusted_devices`. 2FA no se hizo (el prompt lo deja opcional).
- F1-02: `clinics` (id 1) y `clinic_id` en usuarios, auditoría y PCs habilitadas. Scope por clínica del usuario logueado. Sin sedes.
- Catálogo odontograma: `minsa_findings` + `CatalogoMinsaSeeder` desde `database/data/minsa_hallazgos.json` (38 NTS + `extraccion_indicada`).
- F1-04 backend: rooms, clinic_hours, professional_schedules, schedule_exceptions, catálogo servicios/precios + seeders. COP en `users` (Equipo). Sin sedes. Sin pantallas Settings Livewire.
- F1-05 backend: `sequences`+`SequenceService`, `patients`/`medical_histories`/`patient_files`, Create/Archive/Unarchive, `PatientPolicy`. Sin MergePatients ni seed ubigeo.
- F1-06 UI: `/pacientes` listado, alta/edición y ficha. Búsqueda sin tilde y por celular. Anamnesis solo con `clinical.view`.
- F1-07 backend: `appointments` + `appointment_plan_items` (sin FK de plan), estados, solape servidor, horario/feriado Lima, `public_code`. Sin FullCalendar.
- F1-08 UI: `/agenda` (Volt `pages/appointments/index`) con FullCalendar MIT en `resources/js/agenda.js` (carga aparte desde `window.agendaCalendar`). Filtros, diálogo crear/editar/estado/cancelar, arrastrar con validación del servidor. `AgendaPageTest` (11). Sin DayBoard ni WhatsApp.
- F1-09 backend: notas clínicas cifradas, diagnóstico CIE-10, auditoría `clinical_record.viewed`, soft delete solo de nota sin firmar. Catálogo dental en `database/data/cie10.json` + `cie10:import`. Sin pantalla.
- F1-10 backend: odontograma inicial y evolución (`OdontogramService`) y hallazgos MINSA append-only. Sin lienzo ni reglas automáticas.
- F1-11 UI: `/patients/{patient}/clinical` (notas, firma, CIE-10) y `/pacientes/{patient}/odontograma` (grilla FDI, catálogo MINSA, colores `--odonto-blue`/`--odonto-red`). Sin SVG NTS completo ni presupuesto.
- Zip DentalPin fuera de git; no `laravel new` otra vez

### Siguiente bloque recomendado

1. **Revisión humana F1-01…F1-11** antes de merge a `main`. Probar en navegador: ficha paciente → Historia clínica / Odontograma (`admin@consultorio.test`).
2. **Kanban siguiente:** F1-12 backend caja (Claude) o pulido odontograma (SVG 6A, modos 6C) si priorizas UX clínica.
3. **Pendientes de agenda (backend, Claude):** método de servicio para editar motivo y notas; guard de estado en `reschedule`; cambio simultáneo de hora y profesional; `slots()`; DayBoard.

### Handoff — siguiente chat (2026-10-10)

**Objetivo inmediato:** F1-08 según fila en [`docs/coordinacion/TAREAS.md`](../coordinacion/TAREAS.md). Depende de F1-07 (ya commiteado).

**Modelo sugerido:** Auto / Composer 2.5 para F1-08 (Livewire + FullCalendar, rutas, filtros). F1-09+ historia/odontograma → Claude Opus o Grok, no por defecto Composer.

**Backend agenda ya listo (no rehacer):**

| Pieza | Ruta |
|-------|------|
| Migración | `database/migrations/2026_10_10_180000_create_appointments_tables.php` |
| Modelo + scope `visibleTo` | `app/Models/Appointment.php` |
| Enums estado/origen | `app/Enums/AppointmentStatus.php`, `AppointmentSource.php` |
| Policy | `app/Policies/AppointmentPolicy.php` (descubrimiento Laravel; permisos `appointments.view_all` / `view_own` / `manage`) |
| Servicios | `app/Services/AppointmentBookingService.php`, `AvailabilityService.php` (`slots()` vacío a propósito) |
| Tests | `tests/Feature/Appointments/AppointmentBookingTest.php` (7 tests, mensajes de solape literales en spec) |

**Commits recientes en la rama (orden):** `9657e2f` pacientes UI → `4136cf5` agenda backend. Antes: `c61276e` pacientes backend, `2cb481c` config, `68f2990` docs.

**Cierre de bloque (igual que chats anteriores):** `vendor/bin/pint` → `php artisan test` → `vendor/bin/phpstan analyse` → actualizar esta sección **Estado vivo** → append `docs/ia/CURSOR.md` + línea `docs/ia/TAREAS.md` → commit sin push. UI nueva: verificar en navegador (`admin@consultorio.test` / `password`).

**Git en esta PC:** `git commit` puede fallar (`unknown option trailer`). Workaround: `git add …` → `$tree = git write-tree` → `$parent = git rev-parse HEAD` → `& "C:\Program Files\Git\mingw64\bin\git.exe" commit-tree $tree -p $parent -m "msg"` → `git update-ref refs/heads/feat/claude-base $commit`. PowerShell: `;` no `&&`. No tocar `git config`.

**Datos locales (no van en git):** BD app puede tener paciente de prueba María Pérez HC-000001 (`php artisan migrate` aplicó hasta `180000`). Tests usan `clinica_dental_test` y factories.

**Riesgos / deuda conocida:** `appointment_plan_items` sin FK a plan de tratamiento; colisión rara de `public_code` en alta concurrente; feriados móviles hardcodeados 2026–27 en `HolidaysSeeder`; sin test de dos PDO a la vez en Windows.

**Plantilla copiable para el chat nuevo:**

```text
Modo Agent. Lee docs/agentes/INICIO-SESION.md (Estado vivo + Handoff) y kanban en docs/coordinacion/TAREAS.md.
Rama: feat/claude-base. ESTE CHAT SOLO: F1-08 UI agenda FullCalendar, reprogramación y filtros; usar AppointmentBookingService existente.
NO: rehacer F1-07, migraciones nuevas de citas, odontograma (F1-09/10), push.
Marca F1-08 en curso al empezar. Cierre: pint, test, phpstan, Estado vivo, bitácora, commit sin push; navegador si hay UI.
```

### Entorno local

- MySQL Laragon; tests: BD `clinica_dental_test` (`phpunit.xml`)
- Composer: `C:\laragon\bin\composer\composer.bat` si `composer` no está en PATH
- Cierre PHP: `vendor/bin/pint`, `php artisan test`, `vendor/bin/phpstan analyse`
- Git 2.31 en esta PC: si `git commit` falla por `--trailer`, usar `commit-tree` + `update-ref` (ver bitácora Cursor)

### Plantilla para un chat nuevo (copiar y ajustar)

```text
Modo Agent. Lee docs/agentes/INICIO-SESION.md (Estado vivo) y obedece kanban.
Rama: feat/claude-base. ESTE CHAT SOLO: [una frase]. NO: [fuera de alcance].
Cierre: pint, test, phpstan, actualizar Estado vivo en INICIO-SESION.md, bitácora, commit (sin push).
```

---

## Reglas fijas (resumen)

- Una tarea `en curso` en kanban; no tocar la del otro agente sin acuerdo en `TAREAS.md`
- UI español Perú; código e identificadores en inglés
- No copiar código de `referencia/clinicareferencia.zip` (BSL)
- Historia clínica en recepción: permiso directo `clinical.view` (no columna `can_view_clinical`)
- Bitácoras: Cursor → `docs/ia/CURSOR.md`; Claude → `docs/ia/CLAUDE-LOG.md`; log corto → `docs/ia/TAREAS.md`
