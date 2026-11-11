# Bitácora de Cursor

> Solo **Cursor** escribe aquí. **No editar** `CLAUDE-LOG.md`.  
> Formato de cada entrada: `docs/colaboracion/COLABORACION-IA.md`.

---

<!-- Las entradas nuevas van debajo de esta línea -->

## 2026-10-09 23:10 (America/Lima) · Handoff F1-01 / Prompt 0 (M0) — inventario sin tocar código

- Qué hice: revisé estado tras corte de Claude (tokens). Confirmé rama `feat/claude-base`, commit único `617fcc2` (solo docs en `main`); **todo el proyecto Laravel sigue sin commitear** (untracked + `.gitignore` modificado). Corrí `php artisan test`: **46 passed**. `vendor/bin/pint --test`: **falla** (8 archivos, sobre todo `AmountInWords.php` y `lang/es/*`). `phpstan`: sin `phpstan.neon` (Larastan instalado pero no configurado).
- Archivos tocados (solo docs): `docs/coordinacion/TAREAS.md`, `docs/ia/TAREAS.md`, este archivo. **Sin cambios en código app.**
- Decisiones / hallazgos:
  - **Sala limpia:** `.gitignore` ignora `referencia/clinicareferencia.zip` y `referencia/clinicareferencia_extracted/`; zip intacto en disco.
  - **Prompt 0 (spec completo):** gran parte hecha en working tree (Support, casts, bootstrap API, traducciones `es`, tokens Tailwind/CSS, layout rail, componentes, Volt ui-kit, Livewire fail→toast).
  - **Foco primer error:** `form-error-summary` ya no usa `x-init`; comentario apunta a `resources/js/app.js` — hook `livewire:commit` + `submittedForm.querySelector('[aria-invalid=true]')`. Es el fix que Claude describía; **falta QA manual** en `/_componentes` (enviar vacío vs regla de negocio en `birth_date`) y `npm run build` si se prueba assets compilados.
  - **Pendiente vs `docs/especificacion/prompts_laravel.md` Prompt 0:** `spatie/laravel-permission`, `propaganistas/laravel-phone`, `spatie/laravel-pdf`, Sail/docker+mailpit, `.github/workflows/ci.yml`, páginas 403/404/419/429/500 web, `pest-plugin-livewire` (opcional en lock).
  - **Pendiente vs `docs/referencia/prompts_laravel.md` M00:** migraciones acordadas F1-00 (solo migraciones default users/cache/jobs), global scope clínica, `database/data/minsa_hallazgos.json` + seeder `catalogo_minsa` (JSON hoy en `docs/normativa/minsa_hallazgos.json`).
  - **Residual:** carpeta `_app/` (solo `.gitignore`); probable resto del `create-project` temporal.
- Pendientes para continuar (orden sugerido): 1) `pint` + config `phpstan.neon` + CI; 2) cerrar gap deps si el humano quiere paridad literal al spec; 3) migraciones base + seeder MINSA; 4) QA foco + commit `feat(base): …` en `feat/claude-base`; 5) pedir a Claude bitácora en `CLAUDE-LOG.md` (no la escribí yo).
- Tests: `php artisan test` → 46 passed (5.45s).

## 2026-10-09 23:20 (America/Lima) · Commit bootstrap M0 en feat/claude-base

- Qué hice: `vendor/bin/pint` (8 archivos de estilo). Tests otra vez en verde. Añadí `docs/agentes/CURSOR-CHECKLIST-FASES.md` y fila en `AGENTS.md`. Ignoré `_app/` (residuo de create-project) y `.claude/` (ruta PHP local). Commit del skeleton para que Claude no vuelva a crear el proyecto.
- Archivos tocados: app Laravel (antes untracked), `.gitignore`, checklist, kanban F1-01, bitácoras. **Sin borrados de código.**
- Decisiones: F1-01 sigue `en curso`; el commit no cierra el Prompt 0. Pendiente listado en el checklist («Qué sigue»).
- Pendientes: phpstan + CI, páginas de error web, paquetes del Prompt 0, migraciones + `catalogo_minsa`. QA manual del checklist de navegador aún no corrido en esta sesión.
- Tests: `vendor/bin/pint` OK; `php artisan test` → 46 passed.

## 2026-10-09 23:25 (America/Lima) · PHPStan 6 + páginas de error

- Qué hice: `phpstan.neon` nivel 6 (`app`, `bootstrap`, `routes`). Tipos en `MoneyCast`. Verificación de correo usa `EmailVerificationRequest::fulfill()` (mismo evento `Verified`). Vistas `resources/views/errors/{403,404,419,429,500}` en español, sin Vite, para que un 500 no dependa del build.
- Archivos tocados: `phpstan.neon`, `app/Casts/MoneyCast.php`, `app/Http/Controllers/Auth/VerifyEmailController.php`, `resources/views/errors/*`, `tests/Feature/ErrorPagesTest.php`, checklist y kanban.
- Decisiones: no activé `MustVerifyEmail` en `User` (el modelo lo deja comentado; cambiarlo altera el middleware `verified`). Sail no se instala: Laragon es el entorno acordado.
- Pendientes: CI; paquetes `permission` / `phone` / `pdf` cuando el módulo los use; esquema y `catalogo_minsa` para Claude.
- Tests: `vendor/bin/phpstan analyse` OK; `ErrorPagesTest` + `EmailVerificationTest` 8 passed.

## 2026-10-09 23:40 (America/Lima) · CI GitHub Actions

- Qué hice: `.github/workflows/ci.yml` — PHP 8.3, MySQL 8.0, `npm ci && npm run build`, pint, phpstan, `php artisan test --parallel`. `npm run build` local OK (artefactos en `public/build`, ignorados).
- Archivos tocados: workflow, checklist, kanban, esta bitácora.
- Decisiones: contraseña de MySQL solo en el job de CI (`password`); phpunit local sigue con root sin clave. Sin push: el workflow no está corrido en GitHub.
- Pendientes: checklist de navegador. Esquema y `catalogo_minsa` para Claude.
- Tests: build de Vite OK. Suite Pest no se reejecutó (sin cambio PHP).

## 2026-10-09 23:50 (America/Lima) · Checklist de navegador F1-01

- Qué hice: recorrí `http://localhost:8000` con sesión de Test User. Escritorio (949 px): rail visible, ítems sin ruta dicen «próximamente», sin scroll horizontal. 390 px: rail oculto, barra inferior de 64 px, sin scroll horizontal. `/_componentes`: Guardar vacío muestra 5 errores en español y el foco queda en `name`. La regla de negocio marcaba `birth_date` pero no enfocaba, porque `app.js` solo miraba el `submit`. Ahora también un clic en un botón dentro del formulario. Tras rebuild, el foco cae en `birth_date`. Toast «Aviso informativo.», tema claro/oscuro, logout a `/login`, clave mala en español, login correcto a `/inicio`.
- Archivos tocados: `resources/js/app.js` (build en `public/build`, ignorado). **Aún sin commit.**
- Decisiones: el foco no se mueve en `wire:model.blur`, solo tras botón del formulario.
- Pendientes: no probé cortar la red ni el flujo completo de «olvidé mi contraseña» (el enlace sí está).
- Tests: verificación manual en el navegador. Sin cambio PHP.

## 2026-10-09 23:55 (America/Lima) · M1 arranque: roles Spatie

- Qué hice: `spatie/laravel-permission` 8.3. Seeder con 36 permisos y 4 roles (admin, dentist, receptionist, assistant). Admin de demo `admin@consultorio.test` / `password`. `Gate::before` da todo al admin. El asistente no tiene caja ni presupuestos; recepción no tiene `clinical.view` salvo permiso directo.
- Archivos tocados: `composer.json`, `composer.lock`, migración de permisos, `config/permission.php`, `app/Enums/UserRole.php`, `RolesAndPermissionsSeeder`, `User`, `AppServiceProvider`, tests, kanban. También queda en el mismo commit el foco de `resources/js/app.js` de la prueba de navegador.
- Decisiones: no agregué la columna `can_view_clinical`; la historia de recepción es el permiso directo `clinical.view`.
- Pendientes de M1: columnas extra de `users`, auditoría, PIN, pantalla de equipo.
- Tests: `php artisan test` → 56 passed. PHPStan OK.

## 2026-10-10 00:05 (America/Lima) · Handoff INICIO-SESION.md

- Qué hice: `docs/agentes/INICIO-SESION.md` (estado vivo + plantilla chat nuevo). Regla `.cursor/rules/inicio-sesion.mdc` (alwaysApply). Enlaces en `AGENTS.md`, `CLAUDE.md` (@), `proyecto.mdc`, `docs/agentes/CURSOR.md`.
- Archivos tocados: los anteriores. **Sin borrados** en docs largos.
- Decisiones: el MD se actualiza al cerrar cada commit; las bitácoras siguen siendo el detalle.
- Pendientes: siguiente bloque F1-03 (users + audit_logs) — ver Estado vivo en INICIO-SESION.
- Tests: no aplica (solo docs/reglas).

## 2026-10-10 00:09 (America/Lima) · F1-03 columnas de usuario y auditoría

- Qué hice: migración nueva de perfil en `users` (teléfono, colegiatura, color, flags, locale, preferencias, PIN, `last_login_at`, soft delete). Tabla `audit_logs` sin `updated_at` y sin FK de `actor_patient_id`. `AuditLogger` más listeners de login, login fallido y logout. El login exitoso escribe `users.last_login_at`.
- Archivos tocados: migraciones `2026_10_10_120000` y `120001`, `User`, `AuditLog`, `AuditLogger`, tres listeners, `tests/Feature/Auth/AuditLogTest.php`, aserción de borrado de perfil, kanban F1-03, Estado vivo, esta bitácora.
- Decisiones tomadas y por qué: no existe `users.can_view_clinical` ni `clinic_id`. `must_change_password` queda en false por defecto para no romper el factory de Breeze; el true es de altas hechas por admin, más adelante. Hora con `now()` (app en UTC), no `ClinicClock`. Acciones: `auth.login`, `auth.login_failed`, `auth.logout`. El fallo no guarda la contraseña. Borrar la cuenta del perfil ahora es soft delete (`assertSoftDeleted`): `fresh()` ignora el scope y veía la fila. Las dos migraciones quedaron dentro de `2c6b931` (el commit de handoff las barrió); este commit cierra modelo, listeners y tests.
- Pendientes / dudas para el otro asistente o el usuario: PIN y `trusted_devices`, throttle de 5/10 min, middleware `EnsurePasswordChanged`, pantalla Equipo, listado de auditoría en hora Lima, validaciones COP/color, último admin.
- Tests: `vendor/bin/pint` OK. `php artisan test` → 60 passed. `vendor/bin/phpstan analyse --memory-limit=512M --no-progress` OK.

## 2026-10-10 00:36 (America/Lima) · F1-03 Equipo, auditoría, PIN

- Qué hice: pantalla Equipo (alta/edición, COP, color único, último admin, casilla de agenda de todos). Auditoría filtrable, 50 por página, hora Lima. Throttle de login 5 intentos / 10 min. Middleware que obliga a cambiar la clave temporal. PIN de 4 a 6 dígitos solo si la PC está en `trusted_devices`. Sesión 480 min y «recordarme» 30 días.
- Archivos tocados: middleware, `LoginForm`, Volt de Equipo y auditoría, perfil (celular, color, PIN), `PinLogin`, migración `trusted_devices`, tests, kanban, Estado vivo, esta bitácora.
- Decisiones tomadas y por qué: recepción sin `clinical.view` recibe 403 en `/patients/{id}/clinical`; el asistente ya tiene el permiso por rol (no volví a crear `can_view_clinical`). `trusted_devices` sin `clinic_id`. El perfil ya no muestra «eliminar cuenta»; desactivar está en Equipo. Trait `Auditable` no: ningún modelo audita create/update/delete todavía.
- Pendientes / dudas: 2FA opcional del prompt. Policies de pacientes cuando exista el módulo. Citas futuras al desactivar siguen vacías hasta la agenda. No pude recorrer la UI en el navegador (el llenado del login quedó bloqueado); lo cubren los tests HTTP.
- Tests: `vendor/bin/pint` OK. `php artisan test` → 71 passed. PHPStan OK.

## 2026-10-10 01:15 (America/Lima) · F1-02 clinics y scope

- Qué hice: tabla `clinics` (una fila, id 1, con `ipress_code`) y `clinic_id` en `users`, `audit_logs` y `trusted_devices`. Trait `BelongsToClinic`: filtra y rellena la clínica del usuario ya autenticado. El login sigue viendo el usuario porque el scope no corre si la sesión todavía no tiene usuario.
- Archivos tocados: migraciones `140000` y `140001`, `Clinic`, `BelongsToClinic`, `User`, `AuditLog`, `TrustedDevice`, factory, `tests/Feature/ClinicScopeTest.php`, kanban, Estado vivo, `MODELO-DATOS.md`, esta bitácora.
- Decisiones tomadas y por qué: no hay tabla `branches` (ADR: sedes fuera de F1). `users.email` sigue único global. `clinic_id` no es fillable. Catálogos Spatie y tablas de sistema sin `clinic_id`.
- Pendientes / dudas: 2FA sigue opcional. Policies de pacientes y citas futuras esperan esos módulos. Siguiente menor: seeder `catalogo_minsa`.
- Tests: `vendor/bin/pint` OK. `php artisan test` → 74 passed. PHPStan OK.

## 2026-10-10 10:45 (America/Lima) · F1-01 catálogo MINSA (`catalogo_minsa`)

- Qué hice: copié `docs/normativa/minsa_hallazgos.json` → `database/data/`. Migración `minsa_findings`, modelo `MinsaFinding`, `CatalogoMinsaSeeder` (38 hallazgos NTS + extra `extraccion_indicada`). Test `CatalogoMinsaSeederTest`. Kanban F1-01 y Estado vivo actualizados.
- Archivos tocados: `database/data/minsa_hallazgos.json`, migración `150000`, `app/Models/MinsaFinding.php`, `database/seeders/CatalogoMinsaSeeder.php`, test, `TAREAS.md`, `INICIO-SESION.md`, esta bitácora. **Sin borrados.**
- Decisiones: catálogo global sin `clinic_id` (ADR MODELO-DATOS). Seeder no va en `DatabaseSeeder` todavía — se invoca en test y en `php artisan db:seed --class=CatalogoMinsaSeeder` cuando haga falta.
- Pendientes: F1-04 (Claude, servicios/precios). Revisión humana F1-01…03. WIP docs/rules en working tree sin commitear (Asana, GUIA-CHATS, etc.).
- Tests: pint OK; `php artisan test` → 75 passed; PHPStan OK.

## 2026-10-10 10:50 (America/Lima) · Commit WIP docs/rules

- Qué hice: commit `68f2990` — `GUIA-CHATS-Y-CIERRE.md`, `CURSOR-NUEVO-USUARIO.md`, Asana CSV, reglas Ponytail full / caveman / ui-ux-pro-max, ADR borrado `AGENTS (1).md`. Sin push.
- Archivos tocados: `.cursor/rules/*`, `AGENTS.md`, docs agentes/coordinación. **Borrado autorizado:** `AGENTS (1).md` (ADR 2026-10-10).
- Pendientes: F1-04 con Cursor si el humano lo pide (kanban decía Claude).
- Tests: no aplica (solo docs).

## 2026-10-10 11:00 (America/Lima) · F1-04 backend config clínica

- Qué hice: migraciones schedule + catálogo; modelos con `BelongsToClinic`; enums ChargeMode/IgvAffectation/ScheduleExceptionType; `PriceResolver`, `QuantityResolver`, `ClinicHoursGuard`; seeders `ClinicScheduleSeeder`, `HolidaysSeeder`, `ServiceCatalogSeeder` (4 precios + resto NULL). Tests 7 nuevos. F1-04 → revisión.
- Archivos tocados: migraciones `160000`/`160001`, modelos, enums, services, seeders, tests, kanban, Estado vivo, esta bitácora. **Sin borrados.**
- Decisiones: sin sedes; sin UI Livewire/plantillas/series/tributario (Prompt 2 UI queda pendiente). COP profesionales = columnas `users` ya hechas en F1-03. Seeders no en `DatabaseSeeder` aún (invocar por clase).
- Pendientes: UI Settings (horarios, sillones, catálogo) o F1-05 pacientes backend.
- Tests: pint OK; `php artisan test` → 82 passed; PHPStan OK.

## 2026-10-10 11:15 (America/Lima) · F1-05 backend pacientes

- Qué hice: `sequences` + `SequenceService` (HC-000001…); migraciones patients/medical_histories/patient_files + FK `audit_logs.actor_patient_id`; enums documento/sexo/estado/archivo; modelo Patient (fullName, age, alerts); actions Create/Archive/Unarchive; `PatientPolicy`; factory + 6 tests. F1-05 → revisión.
- Archivos tocados: migraciones `170000`/`170001`, models/actions/policy/enums/factory/tests, kanban, Estado vivo, esta bitácora. **Sin borrados.**
- Decisiones: sin UI Livewire (F1-06); sin MergePatients ni UbigeoSeeder; disco archivos `local` (private en UI después).
- Pendientes: F1-06 UI pacientes.
- Tests: pint OK; `php artisan test` → 88 passed; PHPStan OK.

## 2026-10-10 11:30 (America/Lima) · F1-06 UI pacientes

- Qué hice: Volt `/pacientes`, `/pacientes/nuevo`, ficha y edición. Búsqueda sin tilde y por celular, filtro de estado, paginado 25. Alta usa `CreatePatient`. Ficha muestra alertas; anamnesis solo con `clinical.view`. Archivar/reactivar. Rail ya apunta a `patients.index`.
- Archivos tocados: vistas Volt, rutas, `Patient::scopeSearch`, `PatientStatus::color()`, tests, kanban, Estado vivo, esta bitácora. **Sin borrados.**
- Decisiones: sin subida de archivos, merge ni pestañas de citas/pagos. Middleware de ficha usa permiso `patients.view` (el `can:view,patient` devolvía 403 en rutas Volt).
- Pendientes: F1-07 agenda backend.
- Tests: pint OK; `php artisan test` → 92 passed; PHPStan OK. Navegador: login admin, alta María Pérez → HC-000001, búsqueda `perez` la encuentra.

## 2026-10-10 11:40 (America/Lima) · F1-07 backend agenda

- Qué hice: migración `appointments` y `appointment_plan_items` (ítem de plan sin FK: el plan de tratamiento aún no existe). Estados y transiciones. `AppointmentBookingService` crea, reprograma, cambia recursos y transiciona dentro de transacción con `lockForUpdate` (odontólogo, sillón, paciente). Solape en servidor: profesional, sillón y paciente; cancelada e inasistencia no bloquean; el borde que se toca sí cabe. Horario profesional + consultorio y feriado/bloqueo. Código público de 8 caracteres. `last_visit_on` al completar. F1-07 → revisión.
- Archivos tocados: migración `180000`, enums, `Appointment`, policy, `AvailabilityService`, `AppointmentBookingService`, `@property` en `ScheduleException`, tests, kanban, Estado vivo, esta bitácora. **Sin borrados.**
- Decisiones: sin UI FullCalendar (F1-08). `slots()` devuelve vacío hasta el prompt de huecos. Sin prueba de dos conexiones a la vez (Windows, un solo proceso; el lock está en el servicio). Mensaje genérico de solape si quien agenda no ve la otra cita.
- Pendientes: F1-08 UI agenda.
- Tests: pint OK; `php artisan test` → 99 passed; PHPStan OK. Sin navegador (no hay pantalla nueva).

## 2026-10-10 11:45 (America/Lima) · Handoff a chat nuevo (humano sigue con F1-08)

- Qué hice: cerré F1-07 con commit `4136cf5` en `feat/claude-base`, working tree limpio, sin push. Amplié **Estado vivo** + sección **Handoff — siguiente chat** en `docs/agentes/INICIO-SESION.md` (tabla de archivos F1-07, plantilla copiable, git commit-tree, modelo sugerido, riesgos).
- Estado kanban: F1-01…F1-07 en **revisión**; **en curso** ninguna hasta que el próximo chat marque F1-08.
- Siguiente agente: leer INICIO-SESION (Handoff), últimas entradas de esta bitácora, fila F1-08 en `docs/coordinacion/TAREAS.md`. Implementar UI FullCalendar consumiendo `AppointmentBookingService` / policy; no reabrir backend de solapes salvo bug.
- Tests al cierre del próximo bloque: esperar ≥99 passed + phpstan; F1-08 suele sumar tests de página/API.
- **Sin borrados** en docs; solo adiciones/ediciones puntuales en Estado vivo y esta entrada.

## 2026-10-10 11:50 (America/Lima) · Commit handoff docs

- Qué hice: commit de `INICIO-SESION.md` (Handoff F1-08), `docs/ia/CURSOR.md` y `docs/ia/TAREAS.md`. Sin push.
- Pendientes: chat nuevo → F1-08.

## 2026-10-10 12:10 (America/Lima) · F1-08 UI agenda FullCalendar

- Qué hice: `/agenda` (Volt `pages.appointments.index`): vista día, semana y mes con FullCalendar MIT (`@fullcalendar/*` + luxon3, zona Lima). Filtros profesional y sillón (solo los visibles para el usuario). Clic en un hueco o "Nueva cita" abre el diálogo de alta; clic en una cita abre edición, botones de estado según la máquina de estados y cancelación con motivo. Arrastrar y estirar llama a `moveAppointment`; si el servidor rechaza (solape, horario, feriado o permiso) la cita vuelve a su sitio con aviso. Feriados, vacaciones y bloqueos como fondo; horario del profesional en `businessHours`. Alerta médica en el evento solo con `clinical.view`. FullCalendar se carga aparte (import dinámico desde `window.agendaCalendar`).
- Archivos tocados: `routes/web.php` (ruta `agenda`), `resources/views/livewire/pages/appointments/index.blade.php` (nuevo), `resources/js/agenda.js` (nuevo), `resources/js/app.js`, `resources/css/app.css` (tokens del tema), `package.json` y `package-lock.json` (`@fullcalendar/*` 6.1.21 y `luxon` 3.7.2, MIT), `tests/Feature/Appointments/AgendaPageTest.php` (11 tests nuevos), kanban, Estado vivo, esta bitácora. **Sin borrados.**
- Decisiones: sin plugins de pago de FullCalendar (resource-timegrid); las columnas por profesional quedan como filtro. Reglas de solape y horario siguen en `AppointmentBookingService` (sin cambios). `moveAppointment` devuelve el texto de error en vez de lanzar, para que FullCalendar revierta. Cambio de hora y de profesional en dos pasos (`reschedule` + `changeResources`) dentro de transacción.
- Pendientes: editar motivo y notas de una cita existente (hoy solo al crear; falta método de servicio); guard de estado en `reschedule` a nivel servicio (la UI ya lo bloquea); cambio simultáneo de hora y profesional valida primero con el profesional anterior; `slots()` de huecos; DayBoard del Prompt 5 y WhatsApp (fuera de F1-08).
- Tests: pint OK; `php artisan test` 110 passed (99 + 11); PHPStan OK; `npm run build` OK. Navegador (servidor local 127.0.0.1:8000, admin): `/agenda` renderiza con los tokens del tema; clic en el lunes 10:00 abre "Nueva cita" con fecha 2026-10-05 y hora 10:15; el feed responde desde JS; Escape cierra el diálogo. La BD de desarrollo no tiene sillones, odontólogos ni citas: no se guardó nada. Arrastrar no se probó en navegador (sin citas).

## 2026-10-10 12:50 (America/Lima) · F1-09 historia y F1-10 odontograma (backend)

- Qué hice: notas clínicas cifradas, diagnósticos CIE-10, auditoría al abrir la HC, descarte solo si la nota no está firmada. Odontograma inicial (uno vigente) y evolución que cierra el anterior. Hallazgos contra el catálogo MINSA: color fijo, pieza FDI según dentición, caras, arcada, anulación con motivo. Sin pantalla.
- Archivos tocados: migraciones `2026_10_10_190000_create_clinical_record_tables` y `2026_10_10_190001_create_odontogram_tables`; modelos, enums, `ClinicalNoteService`, `OdontogramService`, `Cie10Catalog`, comando `cie10:import`, `database/data/cie10.json` (8 códigos dentales, no el CIE-10 oficial), policies, tests `ClinicalRecordTest` y `OdontogramChartTest`, kanban, Estado vivo, MODELO-DATOS. **Sin borrados.**
- Decisiones: `treatment_plan_id` y `resolved_by_procedure_id` sin FK (esas tablas no existen). La evolución no copia hallazgos. El asistente marca y no anula (`odontogram.void_finding` solo admin).
- Pendientes: F1-11 UI. Reglas automáticas del odontograma y presupuesto desde hallazgos (fase 2). Deuda de agenda (motivo/notas, guard de `reschedule`, `slots()`).
- Tests: pint OK; `php artisan test` 115 passed; PHPStan OK. BD de desarrollo migrada y CIE-10 sembrado. Commit en `feat/claude-base`, sin push.

## 2026-10-10 13:45 (America/Lima) · F1-11 UI historia clínica y odontograma

- Qué hice: pantalla historia (`patients/{patient}/clinical`): auditoría al abrir, listado de notas, alta, firma, descarte y diagnóstico CIE-10 con búsqueda. Odontograma (`pacientes/{patient}/odontograma`): abrir inicial, grilla FDI por dentición (`App\Support\Fdi`), catálogo MINSA, registro de hallazgos vía `OdontogramService`, colores NTS en tokens CSS, evolución y anulación (permiso). Enlaces desde ficha paciente.
- Archivos tocados: Volt `clinical` y `odontogram`, `routes/web.php`, `Patient` (relaciones), `Fdi.php`, tests `ClinicalRecordPageTest`, `OdontogramPageTest`, `AccessControlTest`, kanban, Estado vivo, esta bitácora. **Sin borrados.**
- Decisiones: MVP sin lienzo SVG NTS 6A, modos 6C, reglas 6D ni presupuesto; la ruta clínica sigue en inglés (`patients/.../clinical`) por tests y stub previo; odontograma en español `pacientes/.../odontograma`.
- Pendientes: SVG/caras oclusales (prompt 6A), QA-01…14, presupuesto F1-18; navegador no recorrido en este bloque.
- Tests: pint OK; `php artisan test` 118 passed; PHPStan OK. Commit sin push.

## 2026-10-10 14:10 (America/Lima) · F1-12 + F1-13 caja y cobros

- Qué hice: backend M9 (`cash_sessions` por usuario+sillón, `payments` RC-AAAA-NNNNNN vía `SequenceService`, `payment_allocations`, stub `quotes` para imputación). Servicios `PaymentService`, `CashSessionService`, `PatientBalance` con Money/brick. UI: cobro desde ficha (`/pacientes/{patient}/cobro`), cierre (`/finanzas/caja`), recibo imprimible. Rutas `routes/modules/cashier.php`. `CashPermissionsSeeder` (`payments.view`; asistente sin caja). Sin SUNAT.
- Archivos tocados: migraciones `2026_10_11_100000`–`100003`, modelos/enums/policies/services, Volt cash/payment/receipt, ficha paciente, tests `PaymentServiceTest`/`CashierPageTest`, kanban, esta bitácora. **Sin borrados** en layouts ni `app.css`.
- Decisiones: «sede» = `room_id` (sin `branches` F1). Presupuesto completo queda F1-18; tabla `quotes` mínima solo para abonos. Lista KPI caja / estado de cuenta / WhatsApp fuera de este bloque.
- Pendientes: F1-14 PDF; enlace rail a caja (navigation protegida); sembrar `CashPermissionsSeeder` en deploy.
- Tests: pint OK; `php artisan test` 126 passed; PHPStan OK (512M). Sin commit hasta que el humano lo pida.

## 2026-10-10 14:58 (America/Lima) — F1-11 UI odontograma SVG (fases 1 y 2)

- Qué hice: odontograma SVG por pieza con 5 caras clicables (vestibular, lingual o palatino, mesial, distal, oclusal o incisal), raíces arriba o abajo según la arcada y formas de incisivo, canino, premolar y molar. Panel de registro con catálogo MINSA filtrado; al elegir un hallazgo completo se guarda y se pinta en azul `#1C4FD1` (bueno o realizado) o rojo `#C0271F` (malo o pendiente) con su figura NTS 188. Selector de dentición (permanente 11–48, temporal 51–85, mixta) limitado a lo que admite el odontograma, leyenda bajo el gráfico y arcadas con desplazamiento horizontal en celular. Sin cambios en modelos, migraciones ni API.
- Archivos tocados: `app/Support/OdontogramCanvas.php` (nuevo), `resources/views/components/odontogram/tooth.blade.php`, `span.blade.php` y `legend.blade.php` (nuevos), `resources/views/livewire/pages/patients/odontogram.blade.php`, `resources/css/app.css` (bloque `.odo-*` al final), `tests/Feature/Odontogram/OdontogramSvgPageTest.php` y `tests/Unit/OdontogramCanvasTest.php` (nuevos). **Sin borrados.**
- Commits en `feat/cashier` (sin push): `7955d56` «feat(odontogram): UI SVG con caras y hallazgos» y `1ceafef` «feat(odontogram): página completa rediseñada». Creados con `commit-tree` porque el wrapper de `git commit --trailer "Co-authored-by: Cursor <cursoragent@cursor.com>"` inyecta `--trailer`. La caja (F1-12/13) ya estaba commiteada (`b483fd3`, `def5ed6`) y no entró en estos commits.
- Decisiones: el selector cambia solo la vista; no altera el odontograma ni la validación de hallazgos. Una arcada (p. ej., edéntulo total) se dibuja en cada fila de su arcada; en la mixta, permanente y temporal. Fusión y geminación como anillo sobre el número. Sellantes como contorno (aproximación: la norma pide el recorrido de la fisura). Figuras NTS 188 aproximadas: falta revisión clínica.
- Pendientes: en celular el panel de registro queda debajo del gráfico (sin bottom sheet). Navegador: verificación con vista previa estática (sin login ni BD de desarrollo); el panel lateral en escritorio no quedó revisado visualmente.
- Tests: pint OK; `php artisan test` 146 passed; PHPStan OK en `OdontogramCanvas.php`; `npm run build` OK.

## 2026-10-10 15:40 (America/Lima) · Auditoría seguridad F1 (hardening)

- Qué hice: cierre del plan de auditoría — registro público off, `clinic_id` sin default en users/audit/trusted_devices, PIN y PCs por clínica con expiración y revocación, pagos con void/duplicados, HC (firmar/borrar, `signed_by`), `#[Locked]` en Volt sensibles, scope tenant fail-closed en HTTP, login/PIN throttle y contraseñas staff, `SecurityHeaders`, alertas médicas sin `clinical.view`, auditoría de vistas, `$guarded` en modelos críticos, ADR en DECISIONES, roles (recepción sin `payments.void`, dentista `odontogram.void_finding`).
- Archivos tocados: ver `git status` en rama `feat/cashier` (migraciones `2026_10_11_120000`–`120001`, servicios auth/pagos/PIN, policies, middleware, tests `PinClinicIsolationTest`, `ClinicalNoteAuthorizationTest`, `SecurityHeadersTest`, etc.). **Sin borrados** de docs largos.
- Decisiones: `AuditLogger` siempre escribe `clinic_id` (actor, auditable o email); sin actor en consola el scope de clínica no filtra (seed/artisan); colas deben impersonar clínica o usar `withoutGlobalScope` explícito.
- Pendientes: **commits temáticos** (~10) si el humano lo pide; push; revisión navegador post-CSP.
- Tests: `vendor/bin/pint` OK; `php artisan test` **160 passed**; `composer audit` sin CVE (2 paquetes abandoned informativos).


## 2026-10-10 16:00 (America/Lima) — F1-11 rediseño odontograma, parte (a)

- Qué hice: cabecera sticky (paciente, edad, HC, DNI, alertas en rojo, selector de versión Inicial/Evolución N, botones Historia clínica / Imprimir MINSA (deshabilitado) / Nueva evolución); pestañas Odontograma / Presupuesto / Evolución / Historial (solo Odontograma activa); layout 65/35 en ≥1280px; notas (especificaciones y observaciones) con autoguardado y auditoría; resumen de la boca con conteos y hallazgos agrupados por pieza/arcada; versiones anteriores en solo lectura.
- Capturas de referencia (commit separado \90cfcee\): \docs/referencia/ref-odontograma/\. Del análisis: DentalPin manda en la interacción (resumen → ficha de pieza → catálogo); NTS 188 manda en símbolos y colores. No se copió código, textos ni íconos.
- Archivos: \pp/Services/OdontogramService.php\ (saveNotes, solo adiciones), \
esources/views/livewire/pages/patients/odontogram.blade.php\, \	ests/Feature/Odontogram/OdontogramHeaderTabsTest.php\ (10 tests).
- Verificación visual: vista renderizada con sesión real del demo (BD aislada) en 1440px: cabecera, pestañas, columnas y resumen correctos. El login del navegador no funcionó (diagnóstico pendiente, no bloquea); la captura se hizo con HTML generado y un marco temporal, ya borrados.
- Pendientes detectados (no resueltos en (a)): en 1440px la fila de piezas (geometría fija de 48 px por celda) no cabe en la columna 65% y hace scroll horizontal; decidir si escalar la geometría (parte f) o aceptar scroll.
- Decisiones: "Editar" en el resumen abre la pieza (los hallazgos son inmutables, NTS 5.6: corregir = anular y registrar de nuevo). "Crear presupuesto" queda deshabilitado sin pendientes en rojo.
- Tests: Pest 160 passed (BD aislada \clinica_dental_test_cursor\); pint OK.
- Commits en \eat/cashier\ (sin push): \90cfcee\ (docs referencia) y \e0a8430\ (parte a). Docs de coordinación no commiteados (tenían cambios previos de otro trabajo).
- Modelo: sigue Composer 2.5 para la UI; partes (d) presupuesto y migraciones pasan a Claude/Grok según \model-routing\.

## 2026-10-10 16:30 (America/Lima) · Unificar odontograma REAL (feat/cursor-odontograma)

- Qué hice: rama `feat/cursor-odontograma` desde `feat/cashier`. Prototipo `_tmp-odo-verify.html` **no está en el repo** ni respondió en `127.0.0.1:8123` (búsqueda en disco y Synology vacía). El diseño con dientes SVG ya vive en la ruta real: `x-odontogram.tooth`, `OdontogramCanvas`, CSS `.odo-*` en `resources/css/app.css` (commits `7955d56`, `1ceafef`, `e0a8430`). Añadí borrador de **Presupuesto** desde hallazgos en rojo + autoguardado al elegir estado/sigla/caras cuando el hallazgo ya está completo.
- Archivos tocados: `app/Support/OdontogramBudgetPreview.php` (nuevo), `resources/views/livewire/pages/patients/odontogram.blade.php`, `tests/Unit/OdontogramBudgetPreviewTest.php` (nuevo), `tests/Feature/Odontogram/OdontogramHeaderTabsTest.php`, `docs/ia/CURSOR.md`, `docs/ia/TAREAS.md`. **Sin borrados** (incl. no se tocó `_tmp-odo-verify.html` porque no existe en el workspace).
- Decisiones: presupuesto = vista borrador (mapeo fijo hallazgo→código de servicio + `PriceResolver`); F1-18 sigue para presupuesto formal. Colores NTS: `#1C4FD1` / `#C0271F` vía tokens `--odonto-blue` / `--odonto-red`.
- Pendientes / humano: copiar `_tmp-odo-verify.html` y assets al repo si hay diff visual vs producción; `npm run build` si solo ves números (CSS viejo); `php artisan db:seed --class=ServiceCatalogSeeder` para precios en presupuesto; **esperar «aprobado»** antes de borrar prototipo o merge.
- Tests: `php artisan test --filter=Odontogram` → **35 passed**. Navegador: `http://127.0.0.1:8000/pacientes/1/odontograma` — piezas SVG, caras V/L/M/D/O, leyenda NTS, pestañas. Suite completa: fallos previos en BD test (`permissions` / catálogo); no revalidada entera en este bloque.

## 2026-10-10 16:35 (America/Lima) · Roadmap seguridad SaaS (ops + fases)

- Qué hice: roadmap aplicado (no solo propuesta) — `docs/coordinacion/SEGURIDAD-SAAS-ROADMAP.md` (fases A/B/C), `docs/operaciones/RESPUESTA-INCIDENTES.md`, ampliación `docs/hosting-verpex.md` (backups, monitoreo, deploy), filas `F1-SEC-01`…`F1-SEC-08` en TAREAS, ADR en DECISIONES, enlaces en `AGENTS.md`; comando `php artisan security:production-smoke` + tests + paso en CI; `scripts/backup-mysql.example.sh`.
- Pendientes humanos: backups/restore mensual, uptime `/up`, contactos en incidentes, merge/deploy `feat/cursor-seguridad`.
- Tests: `SecurityProductionSmokeTest` + suite según cierre.


## 2026-10-10 17:00 (America/Lima) — F1-11 rediseño odontograma, parte (b)

- Qué hice: selector de hallazgos en tarjetas (componente odontogram/finding-card) con pestañas por área clínica (App\Support\OdontogramSpecialties: caries y restauración, pulpa y endodoncia, ausencias y prótesis, ortodoncia y posición, otros), búsqueda, bloque Recientes (últimos 5 en sesión), popover de ubicación y notas al pasar el cursor o enfocar, pincel (solo hallazgos de pieza completa), atajos /, B, Esc.
- Flujo: hallazgo + pieza guardan solos cuando no falta nada (dos clics); siglas obligatorias si hay varias; caras múltiples y rango ya existían y se mantienen.
- Commit: e2abf65 en eat/cashier (sobre e0a8430). Incluye solo odontograma.blade, OdontogramSpecialties, finding-card y OdontogramSelectorTest (9 tests).
- Incidente: al commitear, git rev-parse HEAD tomó el HEAD de la rama de checkout (eat/cursor-seguridad, de otro agente), y eat/cashier quedó temporalmente en 8674cbc, mal construido. Corregido creando e2abf65 sobre e0a8430 y moviendo la rama con verificación del valor anterior. 8674cbc queda solo en reflog. No se tocó la rama de seguridad.
- Fuera de este commit (no mío, en working tree): pp/Support/OdontogramBudgetPreview.php y su test unitario (sin trackear), y el cambio en 	ests/Feature/Odontogram/OdontogramHeaderTabsTest.php (test de presupuesto). Pertenecen al trabajo de presupuesto.
- Verificación visual 1440px: pestañas en varias líneas, tarjetas con siglas, resumen y registro correctos. Popover y pincel cubiertos por tests, no revisados visualmente.
- Pendientes detectados: la fila de piezas sigue sin caber en la columna 65% a 1440px (geometría fija). Parte (c): símbolos NTS 188 y leyenda exacta.
- Tests: Pest 176 passed (BD aislada); Pint OK; PHPStan OK en OdontogramSpecialties.

## 2026-10-10 18:00 (America/Lima) - F1-11 rediseño odontograma, parte (c): símbolos NTS 188

- Rama: `feat/cursor-odontograma` (creada por fast-forward desde `e0a8430` hasta `642efe5`, la punta de `feat/cursor-seguridad`, que ya trae presupuesto). Comparé `e2abf65` (`feat/cashier`) con `642efe5`: los archivos del selector son idénticos, así que no hubo nada que traer. `feat/cashier` no se tocó. No hay merge a `main`.
- Qué hice: sellantes (6.1.35) pasa de contorno a recorrido de fisuras en la oclusal (`fissure`, CSS sin relleno); fusión (6.1.11) pasa a hallazgo de dos piezas (`entre_piezas` en el JSON) y se dibuja con dos óvalos que se cruzan, uno por número; fractura (6.1.10) es una línea simple sin zig-zag; extracción indicada deja de dibujar aspa MINSA (sigue como convención de la clínica, solo sigla); leyenda con etiquetas NTS; seeder de catálogo guarda la primera página cuando el numeral tiene varias (ej. corona 6–7).
- Ya cumplían y no cambié: color fijo por `color_regla` (validado en `OdontogramService::conditionFor`, la UI pide estado solo en A/R), siglas obligatorias por lista de `abbreviations`, corona temporal en rojo con CT, pulpotomía PP aparte, espigo-muñón, clavija, erupción, extruida/intruida, supernumeraria, transposición, aparato fijo, puentes, removible, completa, edéntulo, geminación (anillo CSS sobre el número), DES.
- Pendiente: giroversión (6.1.13) necesita sentido horario/antihorario; no hay campo para elegirlo y no lo inventé. Los óvalos de fusión son aplanados (rx 26, ry 11) porque con 48 px entre piezas no se cruzan círculos.
- Archivos (commit `515a4ea`): `app/Support/OdontogramCanvas.php`, `resources/views/components/odontogram/{tooth,span,legend}.blade.php`, `resources/css/app.css`, `database/seeders/CatalogoMinsaSeeder.php`, `database/data/minsa_hallazgos.json`, `tests/Unit/OdontogramCanvasTest.php` (test de fusión/geminación actualizado), `tests/Feature/Odontogram/OdontogramSymbolsTest.php` (nuevo). Sin borrados.
- Tests: Pest 181 passed (BD aislada `clinica_dental_test_cursor`); Pint OK; PHPStan OK en OdontogramCanvas.
- Pendiente humano: `npm run build` para ver el CSS nuevo; `php artisan db:seed --class=CatalogoMinsaSeeder` en bases con catálogo viejo (la fusión cambió de tipo de marcado); decidir el sentido de la giroversión.
- Nota de repo: `docs/ia/CURSOR.md` y `docs/ia/TAREAS.md` tenían cambios sin commit de otro agente; esta entrada queda sin commit para no mezclarlos.

## 2026-10-10 19:00 (America/Lima) — Cierre rama `feat/cashier` vs `feat/cursor-odontograma`

- Rama activa: **`feat/cursor-odontograma`** @ `515a4ea` (sin cambios de código en este bloque).
- Comparación selector **`e2abf65`** (`feat/cashier`, parte b) vs punta viva (`515a4ea`):
  - `git diff e2abf65 HEAD` en `odontogram.blade.php`, `OdontogramSpecialties.php`, `finding-card.blade.php`, `OdontogramSelectorTest.php` → **idénticos** (sin diff).
  - Lo que `e2abf65` tenía y la viva **no** necesita recuperar del commit aislado:
    - Nada en el selector: el mismo contenido ya está en `642efe5` (mismo diff de esos cuatro archivos entre `e2abf65` y `642efe5` = vacío).
    - `OdontogramHeaderTabsTest.php` en `e2abf65` era **peor** (pestaña Presupuesto «Disponible próximamente»); la viva tiene test con `ServiceCatalogSeeder`, líneas y total (`642efe5`+).
  - La viva añade respecto a `e2abf65`: seguridad SaaS (11 commits), `OdontogramBudgetPreview` + pestaña presupuesto, símbolos NTS (`515a4ea`), etc.
- **`git log feat/cursor-odontograma..feat/cashier --oneline`**: un solo commit → `e2abf65` (conteo `rev-list` = 1). No hay otros commits únicos en la antigua `feat/cashier`.
- Acción: **`git branch -m feat/cashier archivo/cashier`** (rama conservada, tip `e2abf65`; no borrada). Ningún cherry-pick ni merge: nada útil que portar.
- Siguiente trabajo: solo en `feat/cursor-odontograma` (partes d–f del rediseño cuando el humano diga «sigue»).

## 2026-10-10 19:15 (America/Lima) — Commit docs + cierre parte (c) NTS

- Commit **`8827fb1`** `docs: reglas y bitacoras`: `.cursor/rules/{caveman-full,skills-global,caveman-ultra}.mdc`, `docs/ia/CURSOR.md`, `docs/ia/TAREAS.md` (incluye inventario ramas, renombre `archivo/cashier`, entradas partes b/c).
- Parte (c) — remate commit **`f7e04c5`** (sobre `8827fb1`):
  - Giroversión 6.1.13: catálogo `sigla` H/A + `requiere_variante` sentido; UI «Sentido del giro»; flecha espejada si A.
  - Leyenda: nota extracción indicada (EX, sin figura NTS).
  - Seeder `extraccion_indicada`: texto de dibujo aclaratorio.
- Rama activa: `feat/cursor-odontograma`.

## 2026-10-10 17:10 (America/Lima) — RTK + Graphify (tokens)

- Qué hice: `winget install rtk-ai.rtk` (v0.50.0); `rtk init --global --agent cursor --auto-patch` (hook `preToolUse` + matcher `Shell` en `%USERPROFILE%\.cursor\hooks.json`, convive con Ponytail y hooks Orca).
- Graphify: `graphify install --platform cursor`; `graphify update . --no-cluster` → `graphify-out/graph.json` (1579 nodos, 2894 aristas, AST sin LLM). Regla `.cursor/rules/graphify.mdc` actualizada por CLI (`alwaysApply: true`, query antes de Grep).
- Política repo: nuevo `.cursor/rules/rtk.mdc`; `stack-liviano.mdc` y `skills-global.mdc` con RTK+Graphify; `docs/agentes/CURSOR-NUEVO-USUARIO.md` §2b/2c.
- Verificación: `rtk gain` sin datos aún (normal); `graphify god-nodes` OK. Commit en rama `feat/cursor-odontograma` (mensaje `docs(cursor): politica RTK y Graphify…`).
- Referencia: [RTK README_es](https://github.com/rtk-ai/rtk/blob/develop/README_es.md).

## 2026-10-10 17:40 (America/Lima) - Oleada 0 (worker): GATE-0 bloqueado por PHPStan; backup verificado

- Rama: `feat/integration` creada desde la punta actual de `feat/cursor-odontograma` (`329ade9`). Nota: el brief indicaba HEAD `515a4ea`; la rama ya tenía 3 commits posteriores (`8827fb1`, `f7e04c5`, `329ade9`), no se rehizo nada. Odontograma no tocado. `feat/cursor-odontograma` no se movió.
- Paso 0.2 (backup): `scripts/backup-mysql.example.sh` ampliado (`--single-transaction --quick --routines --triggers --no-tablespaces`, `.sql.gz`, `.partial` + trap, retención 30 días, `MYSQL_DEFAULTS_FILE`/`MYSQLDUMP_BIN`/`BACKUP_DIR` por entorno). Nuevo `scripts/backup-files.example.sh` (tar.gz de `storage/app/private`, retención 30 días). Sin credenciales en repo.
- Ejecución local (Git Bash, `mysqldump` de Laragon `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\`; MySQL 8.4.3 ya estaba escuchando en 3306): dump `clinica_dental` -> 20 KB; adjuntos -> 1.0 KB (solo `.gitignore`). Fuera del repo: `C:\Users\BRAYAN\dentiflow-backups-test\`.
- Restore en `clinica_dental_restore_test`: 42 tablas = 42; users 3=3; patients 1=1; appointments 1=1; diferencias de conteo en las 42 tablas: 0; 481 columnas con mismo tipo/nulabilidad/collation. Diferencia cosmética solo en el DDL (`CHARACTER SET utf8mb4` explícito en la copia), no semántica.
- App contra la BD restaurada (`DB_DATABASE` sobrescrito solo en esa ejecución): `artisan tinker` lee datos; `artisan serve` responde 200 en `/login` y `/up`; admin demo existe y su contraseña verifica.
- Lección operativa: un `$env:APP_ENV='local'` dejado en la sesión de PowerShell hizo fallar 8 tests (Livewire no registra macros fuera de `testing`). Limpiar variables de entorno tras cada prueba.
- Paso 0.3 (nav): `resources/views/livewire/layout/navigation.blade.php`, `cash.index` -> `cash.session` (ruta real `finanzas/caja`, permiso `cash.open_close`). Placeholders (`recalls`, `sales-documents`, `reports`) siguen como «próximamente» en escritorio y fuera de la barra móvil (5 accesos = `grid-cols-5`). No comprobado con capturas 390/1440 px (sin navegador en esta pasada).
- Paso 0.4: README.md, sección «Clínica dental: arranque local y seeders de demo» (añadida al final).
- Tests: `vendor/bin/pint --test` passed; `php artisan test` **183 passed** (base 181, no bajó); `npm run build` OK; `security:production-smoke` OK.
- **GATE-0: BLOQUEADO** por `vendor/bin/phpstan analyse`: 11 errores en código de otros carriles (no tocados): `app/Auth/ClinicAwareUserProvider.php` (return.type x2), `app/Console/Commands/SecurityProductionSmokeCommand.php` (larastan.noEnvCallsOutsideOfConfig), `app/Models/Concerns/BelongsToClinic.php` (deadCode), `app/Services/AuditLogger.php` (is_numeric x2), `app/Services/PaymentService.php` (nullCoalesce.offset), `app/Services/PinLogin.php` (property.notFound `TrustedDevice::$clinic_id`), `app/Support/OdontogramBudgetPreview.php` (nullsafe.neverNull, identical.alwaysFalse x2; ruta Odontogram*, congelada). Con PHP 128M falla por memoria; con `-d memory_limit=1G` salen estos 11.
- Pendiente humano: decidir quién corrige PHPStan (auth/seguridad, cashier, odontograma congelado).
- F1-SEC-03 a `revisión` (no hecho hasta restore en Verpex real + cron + off-site).
- Odontograma: sin tocar.

## 2026-10-10 18:40 (America/Lima) - GATE-0: corrección PHPStan (11 errores) en feat/integration

- Decisión humana: corregir los 11 errores ahora. Sin cambiar comportamiento de auth, scopes `clinic_id`, auditoría ni cifrado; sin borrar tests.
- Correcciones (cambios mínimos):
  1. `app/Auth/ClinicAwareUserProvider.php` (return.type x2): `first()` se narra con `instanceof Authenticatable` antes de devolver. Misma consulta, mismo `withoutGlobalScope('clinic')`.
  2. `app/Console/Commands/SecurityProductionSmokeCommand.php` (larastan.noEnvCallsOutsideOfConfig): `env('LOG_LEVEL')` pasa a `config('logging.channels.stack.level')`, que lee la misma variable.
  3. `app/Models/Concerns/BelongsToClinic.php` (deadCode.unreachable): el chequeo de «modelo User» compara la tabla (`users`) en lugar de `instanceof`. Misma lógica: el login sigue sin filtrar por clínica.
  4. `app/Services/AuditLogger.php` (function.alreadyNarrowedType x2): `is_numeric` sobre `getAttribute('clinic_id')` (tipo mixto) en vez de la propiedad tipada. Mismo resultado.
  5. `app/Services/PaymentService.php` (nullCoalesce.offset): `$data['method']` sin `?? null`; la forma del array ya lo exige.
  6. `app/Services/PinLogin.php` (property.notFound `TrustedDevice::$clinic_id`): `@property int $clinic_id` en `app/Models/TrustedDevice.php` (la columna existe).
  7. `app/Support/OdontogramBudgetPreview.php` (nullsafe.neverNull, identical.alwaysFalse x2): **no tocado** (ODO congelado). Excepción documentada en `phpstan-baseline.neon` (incluido desde `phpstan.neon`), solo para ese archivo, con `count` por identificador. Quitar al corregir en GATE-O.
- Verificación: `vendor/bin/pint --test` passed; `php -d memory_limit=1G vendor/bin/phpstan analyse --memory-limit=1G` exit 0 (sin errores fuera de la excepción); `php artisan test` **183 passed**; `npm run build` OK.
- Nota: PHPStan con el límite de 128 MB de PHP falla por memoria en el worker paralelo; para CI usar `--memory-limit=1G` o `php -d memory_limit=1G`.
- GATE-0: **OK** (con la excepción documentada del odontograma).

## 2026-10-10 19:30 (America/Lima) - Oleada 1 (carriles SET y SHELL) en feat/integration

- Secuencial, un solo working tree. Sin tocar odontograma, API pública de citas ni presupuesto F1-18.
- **Carril SET**
  - `/configuracion/servicios` (`pages/settings/services/index`): categorías, servicios con modo de cobro, afectación IGV, duración, reservable en línea y precio de lista Normal (usa `Service`, `ServiceCategory`, `ServicePrice`, `PriceList`; `PriceResolver` no se cambió). Permiso `services.manage` (ya existía; solo admin). Autorización en ruta `can:` y en cada acción con `abort_unless`. Desactivar, no borrar.
  - `/configuracion/horarios` (`pages/settings/schedule/index`): turnos de la clínica con `ClinicHoursGuard` (sin cruce), sillones con nombre único por clínica, excepciones (feriado/vacaciones/bloqueo/horario reducido) con hora de Lima → UTC vía `ClinicClock`, y horario por profesional solo para usuarios con rol odontólogo. Permiso `settings.manage` (ya existía; solo admin).
  - Tarjetas Servicios y Horarios en `pages/settings/index` con `@can`.
  - Tests: `ServicesSettingsTest` (7), `ScheduleSettingsTest` (7). Cubren listado, crear/editar, código duplicado, recepción/asistente → 403, aislamiento entre clínicas, feriado de día completo en UTC.
- **Carril SHELL**
  - `navigation.blade.php`: ítems con permiso (Caja solo `cash.open_close`; Ajustes si tiene alguna sección). Antes el asistente veía enlaces que daban 403. Caja marca activo también para `patients.payment` y `payments.*` (cobros y recibo). Placeholders intactos. Tests `NavigationVisibilityTest` (3).
  - Tema claro/oscuro: ya existía (script en `partials/head` antes de pintar + toggle en rail escritorio). No se cambió.
- **Bug encontrado y corregido:** `addException` usaba `??` con «Hasta» vacío (`''`), la fecha de fin quedaba vacía y la excepción de un día fallaba. Ahora `?:`.
- **Verificación**
  - `pint --test` passed. `phpstan analyse --memory-limit=1G` exit 0. `npm run build` OK.
  - `php artisan test`: 200 passed (base 183; +17 nuevos).
  - Navegador (BD de desarrollo, admin): `/configuracion/servicios` y `/configuracion/horarios` renderizan a escritorio (screenshot), y la barra móvil muestra 5 accesos (Inicio, Agenda, Pacientes, Caja, Ajustes). Verificación de 390 px incompleta: la captura no quedó bien encuadrada tras la emulación. Login/pacientes/agenda/caja: cubiertos por los tests existentes (`AgendaPageTest`, `PatientPagesTest`, `CashierPageTest`), no revisados a mano en navegador.
- **Riesgo observado:** un test de `ServicesSettingsTest` falló una vez con `Deadlock found` en `model_has_roles` (transitorio, la segunda corrida pasó). Revisar si vuelve.
- **Pendientes / no hecho:** auditoría de cambios de servicios y horarios (`AuditLogger`); toggle de tema en móvil (dentistas y asistentes no ven Ajustes en móvil); IGV del catálogo solo por servicio, sin ajuste global (`tax_settings.manage` sin modelo); revisión de contraste y foco de tablas con last-20-percent y web-design-guidelines sin completar.

## 2026-10-10 20:00 (America/Lima) - Oleada 2: HUB paciente + deudas de Oleada 1 en feat/integration

- **Ficha `/pacientes/{id}`** (`pages/patients/show`): pestañas Resumen · Datos · Administración · Galería · Timeline. Estado en URL (`?tab=`, `#[Url]`), tab desconocido cae en Resumen. Accesible: `role=tablist`/`tab`/`tabpanel`, `aria-selected`, roving tabindex, flechas izquierda/derecha por Alpine. Scroll horizontal en móvil.
  - Resumen: alertas médicas solo con `clinical.view` (a recepción se le muestra un aviso, no las alertas). Próxima cita y última atención con `Appointment::visibleTo`. Saldo con `PatientBalance` solo con `payments.view`. Enlaces HC y odontograma (solo enlace, la pestaña odontograma no se tocó). Acciones Agendar, Cobrar, Editar.
  - Datos: documento, apodo (`preferred_name`), nacimiento y edad, sexo, celular, correo, dirección, distrito, ubigeo, ocupación, apoderado. Todo viene de columnas que ya existían en `patients`; no hay migración nueva.
  - Administración: estado y archivo/reactivación (`archive`). Antecedentes solo con `clinical.view`. Actividad reciente paginada (10) de `audit_logs` solo con `audit.view`.
  - Galería: solo con `clinical.view`, lista de `patient_files` con estado vacío. La subida de archivos no existe aún.
  - Timeline: stub con estado vacío.
  - Se quitaron de la cabecera «Cobrar» y «Editar» porque ya están en Resumen (evitar duplicados).
- **Alta/edición**: campos apodo, ocupación, dirección y distrito, en dos columnas en escritorio y una en móvil. Se guardan en `CreatePatient` y en la actualización. Las reglas de validación de `PatientPolicy` y de `CreatePatient` no cambian.
- **Deuda Oleada 1**
  - Auditoría: `settings.services.created|updated` en guardar, activar y categorías; `settings.schedule.updated` en turnos, sillones, excepciones y horario por profesional. Tests que comprueban el registro.
  - Tema en móvil: franja superior `nav:hidden` en flujo normal, con `x-theme-toggle`. No tapa contenido.
  - Deadlock `model_has_roles`/`permissions`: `SHOW ENGINE INNODB STATUS` muestra dos transacciones de `Permission::findOrCreate` del seeder de roles, a la vez, sobre `clinica_dental_test` (`insert into permissions ... patients.view` vs `patients.update`). Causa: dos procesos de pruebas en paralelo sobre la misma BD de test. No es código de la app. Mitigación: no lanzar dos `php artisan test` a la vez; el seeder de roles sigue en `beforeEach`. No se cambió la estrategia de BD.
- **Bugs encontrados y corregidos en esta oleada**
  - En tests, un texto no coincidía con mayúsculas (`No tienes permiso…`).
  - Al editar scripts de tests con PowerShell (`Set-Content -Encoding UTF8` sobre contenido leído en ANSI) se doblemente codificaron acentos en tres archivos de test. Corregido releyendo los bytes, y ya no hay `Ã` en el repo.
  - `PatientPagesTest` esperaba el texto «No tienes permiso para ver la anamnesis» en la ficha. Se mantiene en el resumen para quien no tiene permiso clínico.
- **Verificación**
  - `pint` passed. `php artisan test`: **209 passed** (antes 200). `phpstan analyse --memory-limit=1G`: exit 0. `npm run build`: OK.
  - Navegador en `127.0.0.1:8032`, admin con BD de desarrollo: Resumen, Datos y Administración en escritorio (1440 aprox.); en móvil (390), barra inferior de 5 accesos, franja con tema y pestaña Administración con paginación. La captura de móvil no quedó bien encuadrada, así que no confirmo visualmente el scroll de pestañas a 390.
  - No se probó navegador como recepción. La cobertura de permisos está en `PatientHubTest`.
- **Pendientes / no hecho**: chips de antecedentes/alergias en el formulario; selector de ubigeo (falta catálogo); `Agendar` lleva a la agenda sin preseleccionar paciente (la agenda no lee query); timeline real; subida de archivos a la galería; contraste y foco revisados por código, no con herramienta de accesibilidad.

## 2026-10-11 00:20 (America/Lima) - Oleada 3: plan de tratamiento y presupuesto en feat/integration

- Sin tocar odontograma ni sugerencias desde hallazgos (ODO / Prompt 6E). Ítems manuales desde catálogo; pieza o zona en texto libre (`tooth_fdi`).
- **3a backend** (migraciones nuevas; ninguna migración antigua editada)
  - `2026_10_12_100000_create_treatment_plan_tables`: `treatment_plans` (status draft/pending/active/completed/closed, closure_reason) y `treatment_plan_items` (status pending/accepted/done, quantity, unit_price y discount en DECIMAL(12,2)).
  - `2026_10_12_100001_extend_quotes_for_budgets`: amplía `quotes` (plan_id, sent_at, expires_at, decision_reason) y crea `quote_items`. El stub de F1-12 y `payment_allocations` no cambian.
  - `2026_10_12_100002_add_plan_item_foreign_key`: FK `appointment_plan_items.treatment_plan_item_id`, la que F1-07 dejó pendiente. La tabla estaba vacía; si hubiera huérfanos, la migración fallaría.
  - Estados de presupuesto: los valores del stub se conservan (draft, accepted, cancelled) y se añaden sent, rejected, expired. `QuoteStatus::label()` en español.
  - Servicios: `TreatmentPlanService` (crear, añadir/quitar ítem, confirmar, marcar ítem, cerrar) y `QuoteService` (crear desde plan, sincronizar borrador, enviar, aceptar, rechazar, cancelar, caducar). Transiciones con `lockForUpdate`. Importes con `Money` (cantidad × precio, descuento, redondeo HALF_UP a 2 decimales). Precio desde `PriceResolver`; sin precio en lista Normal el servicio se rechaza.
  - Caducidad a 30 días desde el envío. Al caducar, el plan vuelve a borrador y puede generar nueva versión. Versiones: mismo número, `version + 1`.
  - Auditoría con `AuditLogger`: plan.created, plan.item_added/removed, plan.confirmed, plan.activated, plan.completed, plan.closed, plan.returned_to_draft, quote.sent/accepted/rejected/cancelled/expired, plan.item_status.
  - Permisos: se añadieron `plans.view`, `quotes.view` y `quotes.send` (la BD ya tenía `plans.manage`, `quotes.manage` y `quotes.accept`). Admin: todos. Odontólogo: ver, gestionar planes y presupuestos, enviar, aceptar. Recepción: ver, enviar y aceptar presupuestos (no gestiona planes). Asistente: solo ver. `RolesAndPermissionsTest` pasa de 36 a 39 permisos.
  - Policies nuevas: `TreatmentPlanPolicy`, `QuotePolicy`.
- **3b UI**: pestaña «Plan y presupuesto» en la ficha. Componente `livewire/patients/plan-panel` con planes, ítems, confirmación con resumen, presupuestos con Enviar / Aceptar / Rechazar / Cancelar y cierre de plan. Errores de negocio en `form`. Verificado en navegador a 1440 (estructura y render); 390 sin captura.
- **3c finanzas**: el cobro ya imputa solo a presupuestos aceptados (`PaymentService`). Los presupuestos que nacen de un plan aparecen en `suggestAllocations` sin cambios. El saldo sigue en Resumen (`PatientBalance`).
- **Tests**: `TreatmentBudgetFlowTest` (12) cubre flujo feliz, edición bloqueada tras envío, rechazo con nueva versión, caducidad, cancelación con motivo, cálculo de montos y descuento, permisos por rol, aislamiento por clínica y el flujo plan → presupuesto → abono. `PlanPanelTest` (4).
- **Bugs corregidos**
  - `PaymentServiceTest` y el flujo de cobro usaban `now()` en UTC; a partir de ~19:00 Lima la fecha caía en mañana y fallaba «fecha futura». Ahora usan `ClinicClock::today()`.
  - Un plan creado con `create()` perdía `clinic_id` por estar en `$guarded`; en tests se usa `forceFill`.
  - La caducidad se revertía al lanzar excepción dentro de la transacción; ahora se devuelve el presupuesto con estado Caducado.
- **Verificación**: `pint` limpio. `php artisan test`: **225 passed** (antes 209). `phpstan analyse --memory-limit=1G`: exit 0. `npm run build`: OK.
- **Pendientes / riesgos**: PDF del presupuesto (F1-18); ítems de plan sin tratamiento de catálogo (solo catálogo); el plan no se completa por cobro total, solo por ítems hechos; el cierre del plan cancela presupuestos abiertos sin confirmación extra; la lista de servicios del panel no muestra precio; no se probó la vista a 390 px ni como recepción en navegador.

## 2026-10-12 (America/Lima) — Integrar sala de espera (TV) en feat/integration → main

- **Causa desaparición nav/TV:** módulo vivía solo en `feat/waiting-room` (`6930b4a`); `feat/integration` no tenía `routes/modules/waiting-room.php` ni ítem campana en nav.
- **Qué se integró:** rutas `/sala-espera`, `/tv/{code}?token=`, admin pantallas-TV, rediseño 1920×1080, `display_screens.manage`, `rooms.short_code`, `WaitingRoomDemoSeeder`, comando `waiting-room:tv-url`, doc `docs/modulos/pantalla-sala-espera.md`.
- **Tests:** `tests/Feature/WaitingRoom/*`, `TvDisplayNameTest`, permisos 41.
- **Merge:** commit en `feat/integration` y merge a `main` (humanos: `git push` cuando toque).

## 2026-10-11 01:05 (America/Lima) — PASO A: banner de alertas (`clinical.alerts.view`)

- Rama: `feat/integration`.
- Qué hice: `Patient::alertBanner()` y `medicalAlerts()` acotado; `PatientPolicy::viewAlerts`; ficha Resumen y agenda usan banner para recepción/asistente sin `clinical.view`. Tests `AlertBannerPermissionTest` + ajustes hub/agenda/create.
- ADR y seeder (`clinical.alerts.view`) ya estaban en rama; este commit cierra la capa modelo/UI.
- Verificación: pint OK; tests pacientes/agenda/roles relacionados 34 passed.


## 2026-10-10 20:50 (America/Lima) - Separación de ramas y PASO A (seguridad)

- **Hashes de feat/integration**: antes `7a24da4`; después `01407e1` (`git update-ref refs/heads/feat/integration 01407e1 7a24da4`, valor anterior verificado). Los commits que quedaron fuera de la rama son `70f321a`…`395a228` (odontograma, cartelería, auth demo) y `2fb7db0`, `7a24da4`. Nota: el brief citaba `395a228`; desde entonces se añadieron dos commits ajenos más (`2fb7db0`, `7a24da4`).
- **Ramas de respaldo** (alcanzables, verificadas con `merge-base --is-ancestor`): `feat/waiting-room` → `7a24da4` (antes `6930b4a`); `feat/odontogram-y-auth` → `2fb7db0` (antes `395a228`); `feat/odontogram-tablet` → `801ef6e`. Bundle completo de respaldo: `C:\Users\BRAYAN\dentiflow-backups-test\pre-move-20261010\all-refs.bundle`.
- **Archivos sin commitear de otros chats**: al revisar el árbol, los archivos de cartelería y odontograma ya estaban commiteados por sus chats en `2fb7db0` y `7a24da4`; no quedaron sin commitear. Queda un archivo ambiguo sin commitear: `resources/views/errors/403.blade.php` (muestra el mensaje de la excepción; dueño no identificado). Queda fuera de este commit.
- **Riesgo de bitácora**: al volver a `01407e1`, las secciones de `docs/ia/CURSOR.md`, `docs/ia/TAREAS.md`, `docs/coordinacion/TAREAS.md` y `DECISIONES.md` escritas después de `01407e1` salen de `feat/integration`. Su contenido sigue en `feat/odontogram-y-auth` y `feat/waiting-room`.
- **PASO A (contenido)**: `clinical.alerts.view` para recepción y asistente; `clinical.view` y `clinical.edit` quitados al asistente; `Patient::alertBanner()`; `PatientPolicy::viewAlerts`; banner en Resumen; agenda con banner; tests `AlertBannerPermissionTest`, `CreatePatientTest`, `AgendaPageTest`, `PatientHubTest` y `RolesAndPermissionsTest` (40 permisos). La entrada de PASO A anterior no quedó registrada en el archivo tras el cambio de rama; este registro la reemplaza.


## 2026-10-10 22:10 (America/Lima) - feat/integration: reparación post-merge y asistente solo lectura

- **Base verificada**: `01407e1` (oleada 3), `b06ec72`, `81959f2`, `4284b61`, `4cbd95a` son ancestros de `be01167`. PASO A (`f5f154f`) ya está en la rama: el banner y `clinical.alerts.view` existen; no se duplicó.
- **Hallazgos al revisar `f9cb324` y `be01167`**: el merge de presupuesto dejó (a) `Quote::items()` duplicado, (b) `QuoteStatus` sin `sent` y `expired`, (c) `QuoteService` reemplazado por la versión de F1-18 sin mis métodos de planes, (d) `quote_items` con otro esquema (`service_id` obligatorio, `discount_amount`, `line_total`, cantidad entera). Los tests de planes fallaban (264 con 14 rojos antes de la reparación).
- **Commit A** `e782313` (`fix(integration): repara merge de presupuesto de planes…`): restaura `QuoteStatus` (`sent`, `expired`); quita el `items()` duplicado; mueve mi servicio a `PlanQuoteService` (`TreatmentPlanService` y el panel lo usan); escribe las líneas del plan en `quote_items` con el esquema de F1-18 (cantidad entera 1–99: el plan ya no admite decimales); PHPStan: `DisplayMediaItem`, `DisplayScreen`, `DocumentTemplate` y `ClinicalPdfService` con tipado; botones PDF de receta y consentimiento en la ficha (la ruta ya existía).
- **Commit B** `77eaf96` (`feat(security): asistente solo lectura odontograma`): permiso `odontogram.view` al asistente; se retira `odontogram.edit` (el servidor responde 403 vía `OdontogramPolicy`); `PatientPolicy::viewOdontogram` para la pantalla y el presupuesto (`clinical.view` o `odontogram.view`), con autorización en `mount()` (no en middleware, que fallaba con ID en vez de modelo). Tests: `AssistantReadOnlyOdontogramTest`, `RolesAndPermissionsTest` (42 permisos), `ClinicalPdfTest` (asistente → 403 en historia clínica).
- **Gates**: `pint --test` passed; `php artisan test` una sola vez: **264 passed**; `phpstan analyse --memory-limit=1G`: exit 0; `npm run build` OK.
- **Pendiente**: Oleada 4 (`/finanzas/cobros`, estado de cuenta en Administración, registrar atención con evolución cifrada) no iniciada en esta ronda.


## 2026-10-10 22:40 (America/Lima) - Oleada 4 (PASO B) en feat/integration: finanzas y registrar atención

- **Commits**: `74a011b` feat(finanzas): listado de cobros con filtros y estado de cuenta en administración; `a5f87a5` feat(atencion): registrar atención con evolución cifrada, plan hecho y CIE-10 (F1-20).
- **/finanzas/cobros** (`pages/payments/index`, ruta `payments.index`, permiso `payments.view`): filtros desde/hasta (zona Lima, validación de rango con mensaje), método, estado, paciente (búsqueda de `Patient::search`) y paginación de 20. Total vigente del filtro calculado en SQL. Estados vacío y error. El recibo enlaza a `payments.receipt`. Aislamiento por `clinic_id` (test con cobro de otra clínica). Asistente: 403.
- **Estado de cuenta** en la pestaña Administración de la ficha (solo con `payments.view`): saldo pendiente y a favor con `PatientBalance`, presupuestos aceptados (cargos) y cobros vigentes (abonos).
- **Registrar atención** (`pages/appointments/attend`, ruta `appointments.attend`): solo con `clinical.view` (la recepción recibe 403). La evolución se guarda con `ClinicalNoteService::write` (texto cifrado). El CIE-10 es opcional y se guarda con `diagnose`. Los ítems de plan activos marcados como hechos quedan enlazados en `appointment_plan_items` y pasan a `done` con `TreatmentPlanService::setItemStatus`. La cita pasa a Completed (solo desde En atención). Todo va en una transacción: si algo falla, no queda nota a medias.
- **No generado desde el odontograma**: el formulario solo usa los ítems del plan.
- **Tests**: `PaymentsListTest` (5) y `AccountStatementAndAttendanceTest` (4). Suite completa: 273 passed (una sola corrida). `pint` limpio, PHPStan exit 0, `npm run build` OK.
- **Pendiente**: el acceso a «Registrar atención» desde la agenda (modal al pasar a En atención) y desde la ficha (botón en la cita en curso) no está; hoy se entra por la URL `/citas/{id}/atencion`. Pendiente también la impresión de estado de cuenta y filtros de exportación.


## 2026-10-10 23:00 (America/Lima) - PASO C y Oleada 5 en feat/integration

- **PASO C** `6e36cb9` feat(atencion): acceso desde agenda y ficha. Diálogo de la agenda: botón «Registrar atención» solo con cita en «En atención» y `clinical.view`. Ficha (Resumen, bloque Clínico): cita en atención más reciente con botón, o aviso «No hay cita en atención». Tests `AttendAccessTest` (4). Gate C: pint OK; suite 277 passed; PHPStan exit 0; build OK.
- **F1-14/F1-15 (PDF)**: el flujo ya existía (plantillas DomPDF en `ClinicalPdfService`, vista `pdf/clinical-document`, controlador y rutas con `issue-prescription` e `issue-consent`). Se verificó: receta y consentimiento descargan 200 con `application/pdf` para el odontólogo; asistente y recepción reciben 403; invitado redirige a login. Commit `e8e4fe9` (test `PdfDownloadTest`, 4 casos). No se crearon plantillas nuevas: las plantillas por defecto ya traen clínica, paciente, documento, profesional, CIE-10, fecha, firma y texto de consentimiento.
- **M03 Inicio**: `routes/web.php` sirve `pages/home/index` en vez de la vista vacía. Citas de hoy (zona Lima, solo `visibleTo`), próximas 5 citas, botón de «Registrar atención» en citas en curso (con permiso clínico), saldo pendiente total de presupuestos aceptados (solo `payments.view`) y acciones rápidas por permiso. Commit `c4d2f6b`. Tests `DashboardTest` (5).
- **Gate 5**: pint OK; `php artisan test` una sola corrida: **286 passed**; PHPStan exit 0; `npm run build` OK.
- **Pendiente**: revisión visual a 390 y 1440 px en navegador (no hecha en esta ronda). El saldo del inicio es la suma de presupuestos aceptados menos lo abonado, sin pasar por `PatientBalance` por paciente (equivale, pero no lo reutiliza).


## 2026-10-10 23:50 (America/Lima) - Oleada 6 (captación) en feat/integration

- **6A API pública** `a4648fc` feat(api): API pública de reserva. Prefijo `/api/public/v1` (`routes/api.php`). Endpoints: `GET services`, `GET dentists`, `GET availability` (14 días máx, zona Lima, caché 60 s), `POST bookings` (`Idempotency-Key` UUID obligatoria, respuesta guardada 24 h), `GET bookings/{code}` y `POST bookings/{code}/cancel` con `X-Booking-Token` (solo hash guardado; 404 idéntico para código o token incorrecto). Disponibilidad en `PublicAvailabilityService` (horario profesional ∩ consultorio − feriados/vacaciones/bloqueos − citas bloqueantes; inicios cada 15 min; lead time). Reserva en `OnlineBookingService`: crea la cita `requested` con `source online` vía `AppointmentBookingService` (mismos locks y validaciones); paciente por documento o `prospect`; sillón libre asignado si hay sillones activos. Errores: 400 `idempotency_key_missing`, 403 `origin_not_allowed` / `captcha_failed`, 404 `not_found`, 409 `slot_unavailable` (con 3 `alternatives`) / `too_many_active_bookings` / `cancel_window_closed`, 422 `idempotency_key_reused` y validación, 429 `too_many_requests` con `Retry-After`. CORS: `config/cors.php` y middleware `PublicApiCors` solo para `api/public/*` y solo `PUBLIC_API_ALLOWED_ORIGINS`. Límites: `public-read` 60/min, `public-booking` 5/min y 20/día por IP, 3/día por documento, `public-manage` 10/min. Captcha: interfaz `CaptchaVerifier`; `FakeCaptchaVerifier` solo en `testing` (acepta `test-ok`); `TurnstileCaptchaVerifier` en el resto, sin secreto rechaza siempre. Migraciones nuevas: `idempotency_keys`, `online_booking_requests` (`2026_10_13_100000`). Tests: `PublicBookingApiTest` (15).
- **6C Bandeja de solicitudes** `469151b` feat(agenda): `pages/appointments/requests` (ruta `appointments.requests`, permiso de agenda, `visibleTo`). Confirmar (`requested → confirmed`) y rechazar con motivo (cancela la cita y marca la solicitud `rejected`). Badge con el número de pendientes en la barra lateral. FullCalendar no se tocó. Tests `RequestsInboxTest` (5).
- **6B Página pública** `b7da6c1` feat(reserva): `/reservar` (`resources/views/public/reserva.blade.php`, layout propio, mobile-first, honeypot, consentimiento Ley 29733) con JS en `public/js/reserva.js` que consume la API y envía `Idempotency-Key` (UUID). Muestra código de reserva y enlace WhatsApp. Tests `PublicPageTest` (2). CSP actual permite el script propio.
- **Gate 6**: pint OK; `php artisan test` una corrida: **308 passed** (antes 286); PHPStan exit 0; `npm run build` OK.
- **Pendiente / riesgos**: Turnstile sin claves reales (rechaza hasta configurar `TURNSTILE_SECRET_KEY`; el widget y su dominio en CSP aún no están); CORS y `PUBLIC_API_ALLOWED_ORIGINS` sin valor real; el caché de disponibilidad (60 s) no se invalida al reservar (el 409 cubre el choque); el ID público es hex de 8 caracteres en lugar de Sqids; `GET /bookings/{code}` no expone datos del paciente; la expiración automática a las 24 h (job) y el límite por celular no están; la notificación de personal y el enlace de cancelación en la web no están; la prueba de concurrencia real no se hizo (solo secuencial); migraciones pendientes en la base de desarrollo (una migración de `quote_items` del merge falla al migrar: ya existe la tabla) — la base de pruebas sí migra.
- **Pacientes reales en producción**: siguen bloqueados hasta cerrar el backup en servidor (F1-SEC-03).


## 2026-10-10 (Lima) - Oleada 7 en feat/integration: galería clínica y línea de tiempo (F1-MED)

- **Galería MED** (pages/patients/... pestaña Galería → componente patients.gallery, 
esources/views/livewire/patients/gallery.blade.php): subida con Livewire (JPG, PNG, WebP, PDF; máximo 10 MB) a disco privado local en patients/{id}/files. Campos: categoría (FileCategory), fecha de la imagen (no futura), piezas opcionales y descripción. Listado de los últimos 100 archivos con estados vacío y de carga. Descarga por PatientFileController (ruta patients.files.download): exige iewClinical y que el archivo pertenezca al paciente (404 si no). Subir requiere clinical.edit; ver requiere clinical.view (recepción y asistente sin acceso). Auditoría patient_file.uploaded.
- **Línea de tiempo MED-T** (pp/Services/PatientTimelineService.php, pestaña Timeline): eventos cronológicos descendentes con solo metadatos. Citas (creada, atendida, cancelada) con ppointments.view_* y isibleTo; cobros y anulaciones con payments.view; notas clínicas firmadas (solo fecha, sin tipo ni cuerpo) y archivos subidos (solo categoría, sin nombre original) con clinical.view; presupuestos enviados y aceptados con quotes.view. Máximo 60 eventos. Sin cuerpos de notas ni contenido de archivos.
- **Tests**: 	ests/Feature/Media/PatientGalleryTest.php (6: subida válida, rechazo de tipo y tamaño, permisos recepción/asistente, listado y descarga del odontólogo, archivo de otro paciente, invitado) y PatientTimelineTest.php (4: orden, nombre de archivo no expuesto, asistente sin archivos, aislamiento por paciente). Ajustes en PatientHubTest: texto del estado vacío de galería conservado y aserción del stub de Timeline sustituida por el estado real.
- **Gate 7**: pint OK; php artisan test una corrida completa: **318 passed** (antes 308); PHPStan --memory-limit=1G OK; 
pm run build OK. Odontograma y OdontogramBudgetPreview sin tocar.
- **Pendiente / riesgos**: la galería no tiene vista previa de imagen (solo nombre y descarga); no hay borrado de archivos (no pedido); los archivos no tienen cifrado en reposo adicional; revisión visual a 390 y 1440 px no hecha.
## 2026-10-14 (Lima) - Oleada 8 en feat/integration: CRM seguimiento y reportes básicos (F1-CRM, F1-REP)

- **Seguimiento** (/seguimiento, ruta recalls.index, permiso recalls.view; registrar contacto con recalls.manage): pestañas Por contactar, Reactivar (6+ meses), Presupuestos no aceptados y Post-atención (stub). Avisos 0/20/65 días desde el vencimiento de last_visit_on + meses del consultorio (RecallSequence). Clic en WhatsApp (WhatsAppLink, wa.me) registra contact_logs (migración 2026_10_14_100000). Métricas del mes: contactados y agendaron.
- **Reportes** (/reportes, reports.index, permiso reports.view): ingresos (payments.view), citas por estado, presupuestos enviados/aceptados, rango de fechas Lima, CSV reports.export. Clase App\Reports\MonthlySummary.
- **Permisos**: catálogo 42 → 45 (recalls.view, reports.view, payments.view); RolesAndPermissionsTest actualizado al nuevo conteo.
- **Tests**: tests/Feature/Crm/RecallsTest.php (secuencia, WhatsApp, permisos, clinic_id) y ReportsTest.php (permisos, ingresos, CSV, rango invertido).
- **Supuestos**: sin proximo_control ni tabla recalls (ver DECISIONES 2026-10-14). Odontograma y OdontogramBudgetPreview sin tocar.
## 2026-10-14 (Lima) - Oleada 9 en feat/integration: plantillas de mensaje, badge de seguimiento (F1-NOTIF)

- **Plantillas**: migración message_templates, enum MessageTemplateCategory, modelo MessageTemplate, MessageRenderer (variables, render, predeterminadas). Pantalla /configuracion/mensajes (settings.messages.index, permiso settings.manage): crear, editar, activar/desactivar, insertar variables, vista previa. Sin borrado físico.
- **Seguimiento**: el texto del aviso y del reactivar sale de la plantilla de la clínica; el clic registra la plantilla usada (recall_notice_N o reactivacion). Badge numérico en el rail con el conteo de Por contactar.
- **RecallSequence**: carga de envíos por lote (una consulta) y dueCount/clinicMonths compartidos con el badge.
- **Huérfano**: resources/views/dashboard.blade.php no se elimina (sin autorización).
- **Tests**: tests/Feature/Notif/MessageTemplatesTest.php (renderer, defaults, permisos, guardado con variables válidas e inválidas, aislamiento por clínica, plantilla desactivada, texto de plantilla en seguimiento, badge). Ajuste de RecallsTest: logContact recibe la clave de plantilla.
- **Suite**: 339 passed (antes 330). PHPStan OK. Build OK. Odontograma y OdontogramBudgetPreview sin tocar.

## 2026-10-11 (Lima) — Routing de modelo + Oleada 10 portal M12B (Composer 2.5)

- **Humano:** oleadas réplica (9–10) deben usar **Composer 2.5**, no Haiku/Kaiku. Única referencia Haiku en repo: fila F1-18 en `TAREAS.md` (histórico Oleada 3a) — aclarada en kanban.
- **Oleada 10 (M12B MVP):** guard `patient`, `PatientPortal`, migración `patient_login_challenges`, rutas `/portal` (identificar + OTP asistido WhatsApp), inicio con citas/presupuestos enviados/pagos/contacto; bandeja `/configuracion/portal-codigos` (`portal_codes.deliver` solo admin). Middleware `EnsureStaffWebGuard` (paciente no entra al panel). Sin odontograma ni datos clínicos.
- **Pendiente M12B completo (spec):** email/magic link, agendar/reprogramar desde portal, comprobantes PDF, `patient_update_requests`, config portal en M2, rate limits documento, HMAC código según spec, F1-SEC-07.
- **Gate 10:** pint OK; `php artisan test` una corrida **349 passed** (10 `Portal/PortalTest`); PHPStan exit 0; `npm run build` OK. Commit `3a706cc`.

## 2026-10-11 (Lima) — PAUSA nocturna tras Oleada 10 (Composer 2.5)

- **Estado:** Oleada 10 **cerrada** (M12B MVP en `3a706cc`). Spec M12B completa **no** — ver gaps en entrada anterior. **No** iniciar oleada 11, merge `main` ni features nuevas hasta que el humano retome.
- **Gate revalidado (subagente cierre):** pint OK; suite **349** passed (tras `migrate:fresh --env=testing` si MySQL test quedó inconsistente); PHPStan OK; `npm run build` OK. Rama `feat/integration`, sin push.
- **Handoff docs:** `INICIO-SESION.md` Estado vivo = PAUSA; kanban M12B en revisión (MVP hecho).
- **Copiar para retomar mañana:** `ESTE CHAT SOLO: feat/integration — leer INICIO-SESION Estado vivo + CURSOR.md; resumen réplica DentalPin vs entregado (oleadas 0–10); gaps M12B y F1-SEC-07; sin código salvo que pida merge/smoke o M12B completo.`
## 2026-10-14 (Lima) - Oleada 10 en feat/integration: portal de pacientes v1 (M12B, MVP) (F1-PORTAL)

- **Implementado**: guard patient, middlewares portal y portal.auth, login por documento + fecha de nacimiento, OTP asistido por WhatsApp (entrega desde /configuracion/portal-codigos), bloqueos por intentos y por desafíos, sesión regenerada, idle timeout, home con citas (cancelar con 12 h), presupuestos y pagos (resumen), contacto editable con auditoría.
- **Excluido a propósito**: odontograma, notas, diagnósticos, anamnesis.
- **Migración**: patient_login_challenges. ADR en DECISIONES.md (2026-10-14).
- **Tests**: tests/Feature/Portal/PortalTest.php (10): guard separado, portal apagado (503), mensaje genérico, flujo OTP, bloqueo por intentos y por desafíos, citas propias y 404 ajeno (IDOR), 12 h, idle, sin datos clínicos, bandeja de códigos con permiso.
- **Suite**: 349 passed. PHPStan OK. Build OK. Pint OK. Odontograma y OdontogramBudgetPreview sin tocar.
- **Entorno**: el suite se corrió en la base aislada clinica_dental_test_o10 (la base de tests compartida tenía otras corridas concurrentes que causaban bloqueos). Una corrida previa de migrate sin override apuntó a la base de desarrollo y se detuvo en el conflicto conocido de quote_items.

## 2026-11-10 (America/Lima) · P1 port recalls (`feat/port-recalls`)

- Qué hice: port de recalls sobre F1-CRM (no se rehizo la secuencia 0/20/65 ni wa.me). Tabla `recalls` + intentos, estados, snooze 1–24 meses, autoenlace conservador a la cita (uno solo; si hay dos no enlaza), stats simples, job diario `recalls:open-due` por cola database. Interfaz de canales lista; no envía correo ni WhatsApp.
- Archivos tocados: migración `2026_11_10_140000_create_recalls_tables.php`, `RecallService`, jobs `SyncRecallFromAppointment` / `OpenDueRecallsJob` / `FlagRecallsOnPatientArchived`, Volt `pages/recalls/index` (pestaña Lista mensual), `AppointmentBookingService`, `ArchivePatient`, tests `tests/Feature/Crm/RecallStateTest.php`.
- Decisiones: permisos Spatie existentes `recalls.view` / `recalls.manage` (sin tocar roles). `clinic_id` + scope. Auto-link con `clinics.recall_auto_link` (default true). Código DentalPin no copiado (BSL).
- Pendientes: envío real email/WhatsApp (recall_reminders); firma explícita `recall_id` al agendar desde la fila; no se tocó odontograma MINSA ni colores.
- Tests: `vendor/bin/pint` archivos tocados; `php artisan test tests/Feature/Crm/RecallsTest.php tests/Feature/Crm/RecallStateTest.php` → 19 passed. Sin push ni merge.

## 2026-11-10 (America/Lima) · P2 port budget (`feat/port-budget`)

- Qué hice: port de versiones y firma en consultorio sobre Quote/PlanQuote existentes (no se rehizo el flujo de plan ni caja). `parent_quote_id`, `accepted_via`, tabla `quote_signatures`. `QuoteService::createVersion` / `acceptInClinic`; `PlanQuoteService` marca `accepted_via=staff`. UI presupuesto: marcar enviado, nueva versión, firma (sin correo ni WhatsApp).
- Archivos tocados: migración `2026_11_10_150000_add_quote_versions_and_signatures.php`, `Quote`, `QuoteSignature`, `QuotePolicy`, `QuoteService`, `PlanQuoteService`, `pages/patients/budget`, tests `QuoteServiceTest` y `BudgetPageTest`.
- Decisiones: permisos Spatie existentes (`quotes.manage` / `send` / `accept`). Dinero decimal intacto. Firma = click + nombre, hash SHA-256 de número|versión|total. Código DentalPin no copiado (BSL). Odontograma MINSA y roles sin tocar.
- Pendientes: firma desde portal paciente; PDF de presupuesto; envío real.
- Tests: `vendor/bin/pint --dirty`; `php artisan test tests/Feature/Budget` → 29 passed. Sin push ni merge.
## 2026-11-10 (America/Lima) · O1 odontograma 100 % (`feat/odontograma-100`)

- Qué hice: inventario `docs/ia/ODONTOGRAMA-PENDIENTES.md`; pestañas Historial (comparación + timeline + leyenda), Evolución (notas), enlaces plan formal; ruta PDF MINSA y botón imprimir; cable `TreatmentOdontogramSync` en `setItemStatus(Done)`; helpers `findingCodesForService` / `resultFindingForService`; `tests/CreatesApplication.php`; PDF exige `viewClinical`.
- Archivos tocados: `odontogram.blade.php`, `legend.blade.php`, `routes/modules/pdf.php`, `TreatmentPlanService`, `OdontogramBudgetPreview`, `OdontogramMinsaPdfController`, `tests/Pest.php`, `tests/TestCase.php`, `composer.json` (autoload Pest), docs ia.
- Decisiones: norma MINSA/colores/roles sin cambio; asistente ve odontograma; PDF solo con historia clínica.
- Pendientes: 6C/6D/6F, QA visual; en Windows correr Pest desde `subst X:` (ruta `D:\dev` rompe Pest).
- Tests: con MySQL + `subst X:` → `vendor/bin/pest tests/Feature/Odontogram/OdontogramHistoryEvolutionTest.php` **4 passed**. Suite completa odontograma **NO VERIFICADA** en batch (Pest/Windows). `pint` OK.

## 2026-11-10 (America/Lima) · BRIEF B seeder + rendimiento (`feat/port-seeder-perf`)

- Qué hice: `migrate:fresh --seed` verde en `clinica_seedperf`. Arreglo Spatie con `RefreshesSpatiePermissionCache` (registrar vacío bajo `WithoutModelEvents`). `DatabaseSeeder` llama permisos auxiliares + horarios + feriados + servicios + MINSA + CIE-10. Permisos PDF en catálogo principal. Nav: cache badge recalls 45 s; solicitudes solo con permiso agenda. `docs/ia/RENDIMIENTO.md` + tests presupuesto SQL.
- Archivos: `database/seeders/**`, `DatabaseSeeder`, `navigation.blade.php`, `RecallSequence`, `.env.example`, `tests/Feature/Seeders`, `tests/Feature/Performance/HttpQueryBudgetTest.php`, README, `BASE-DATOS-LOCAL.md`.
- Pendientes: humano ajustar `.env` local (file session/cache); invalidar cache recalls al gestionar seguimiento (opcional).
- Tests: `vendor/bin/pest tests/Feature/Seeders tests/Feature/Performance/HttpQueryBudgetTest.php tests/Feature/RolesAndPermissionsTest.php` OK; `php artisan migrate:fresh --seed` OK; `vendor/bin/pint --dirty` OK.

## 2026-11-10 (America/Lima) · BRIEF G DemoSeeder (`feat/demo-seeder`)

- Qué hice: `DemoSeeder` + `DemoPatientCatalog` (14 pacientes DNI `9999*`, tel `900000*`, `@demo.test`) con odontograma vía `OdontogramService`, anamnesis, notas firmadas + CIE-10, citas, planes/presupuestos (flujos accepted/sent/rejected_v2/draft), pagos, recalls; odontólogos demo Quispe/Salazar; solo `local` en `DatabaseSeeder`; quitado `WithoutModelEvents` en `DatabaseSeeder` (rompía Spatie en `migrate:fresh --seed`).
- Archivos: `database/seeders/DemoSeeder.php`, `database/seeders/Demo/DemoPatientProvisioner.php`, `database/seeders/Demo/DemoPatientCatalog.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Seeders/DemoSeederTest.php`.
- Migraciones/permisos nuevos: ninguno. MINSA/colores/roles intactos.
- Probar: `php artisan migrate:fresh --seed` (local); `php artisan test tests/Feature/Seeders/DemoSeederTest.php`.
- Pendientes: ampliar demo (más pacientes); sala-espera opcional `WaitingRoomDemoSeeder`; bitácora CLAUDE-LOG la lleva Claude si aplica.

## 2026-11-10 (America/Lima) · Brief A odontograma DentalPin UI (`feat/odontograma-dentalpin-ui`)

- Qué hice: catálogo MINSA ya no depende de seed manual — `CatalogoMinsaSeeder` en `DatabaseSeeder`; caché `MinsaCatalog` (filtro en memoria, sin SQL por búsqueda); Volt odontograma con `#[Computed]` para catálogo/recientes/selección; barra superior tipo DentalPin (`treatment-bar`: buscar + especialidades + pincel); alerta si BD sin hallazgos; precios `CIR-EXO` / `CIR-EXO-RR` para plan↔exodoncia; `MinsaCatalog::clear()` en tests; Escape `cancelMarking()`.
- Archivos tocados: `app/Support/MinsaCatalog.php`, `database/seeders/{DatabaseSeeder,CatalogoMinsaSeeder,ServiceCatalogSeeder}.php`, `resources/views/livewire/pages/patients/odontogram.blade.php`, `resources/views/components/odontogram/treatment-bar.blade.php`, `tests/TestCase.php`. Sin borrados de norma MINSA ni colores.
- Pendientes vs DentalPin ref: vista dual oclusal+lateral en columna (hoy SVG 40×72 unificado); undo/timeline interactivo; modal edición tratamiento; popup multi-pieza; strip tratamientos globales; filtro catálogo 100 % Alpine sin roundtrip; QA navegador 1440/390 lado a lado referencia.
- Tests: `vendor/bin/pint --dirty`; `vendor/bin/pest tests/Feature/Odontogram` → **53 passed**. `npm run build`; `php artisan optimize:clear`. Local vacío: `php artisan db:seed --class=CatalogoMinsaSeeder`.

## 2026-11-10 (America/Lima) · Brief A + DemoSeeder merge (`feat/odontograma-dentalpin-ui`)

- Qué hice: merge local `feat/demo-seeder` (53686a9, 14 pacientes + odontogramas llenos); `migrate:fresh --seed` en local; UI DentalPin: `tooth-dual` oclusal+lateral en columna, undo (pila sesión + botón/Ctrl+Z), slider historial interactivo, modal edición (estado NTS / ir a pieza / anular), popup confirmación multi-pieza, strip hallazgos de arcada, catálogo Alpine (búsqueda sin roundtrip; especialidad con entangle), barra con deshacer.
- Archivos: `tooth-dual`, `catalog-panel`, `global-treatments-strip`, `odontogram.blade.php`, `treatment-bar`, `OdontogramCanvas` (ROW/altura dual), tests odontograma, `docs` merge conflictos. MINSA/colores/roles sin cambio.
- Pendientes: QA visual 1440/390 vs referencia DentalPin (capturas lado a lado); símbolos pieza completa en vista lateral dual (hoy parcial).
- Tests: `vendor/bin/pest tests/Feature/Odontogram` **53 passed**; `DemoSeederTest` 2 passed; `npm run build`; `optimize:clear`. Sin push.
