# Bitácora de Claude

> Solo **Claude Code** escribe aquí. **No editar** `CURSOR.md`.  
> Formato de cada entrada: `docs/colaboracion/COLABORACION-IA.md`.

---

<!-- Las entradas nuevas van debajo de esta línea -->

## 2026-10-09 21:50 (America/Lima) · Análisis inicial + respuestas del humano (previo a F1-00)

- Qué hice: analicé la carpeta completa; registré las respuestas del humano (dudas 1–7) como ADR; copié la NTS 188 y `minsa_hallazgos.json` a `docs/normativa/`; copié `especificacion.md`, `modelo_datos.md` y `prompts_laravel.md` a `docs/especificacion/`; corregí las citas RM 272-2019 → NTS 188 (se conserva la mención «reemplaza a»); `git init`.
- Archivos tocados: `docs/agentes/COMPARTIDO.md`, `docs/agentes/REGLAS-COMPARTIDAS.md`, `docs/colaboracion/COLABORACION-IA.md`, `docs/coordinacion/TAREAS.md` (solo texto F1-10), `docs/coordinacion/DECISIONES.md`, `docs/referencia/README.md`, `docs/referencia/analisis-dentalpin.md`, `docs/referencia/matriz-funcionalidades-unificada.md`, `docs/referencia/prompts_laravel.md` (línea 182). Nuevos: `docs/normativa/*`, `docs/especificacion/*`. **Sin borrados.** `AGENTS (1).md` sin tocar.
- Decisiones: ver ADR del 2026-10-09 en `DECISIONES.md`.
- Pendientes / dudas: (a) `docs/especificacion/prompts_laravel.md` dice **Laravel 11** y las reglas dicen **Laravel 12** → confirmar en F1-00; (b) hay dos `prompts_laravel.md` (corto en `docs/referencia/`, completo en `docs/especificacion/`) → el completo manda; (c) falta Laragon + `gd`/`intl`/`bcmath` en la PC del humano; (d) Cursor: por favor no tomar tareas hasta cerrar F1-00 (trabajo secuencial).
- Tests: no aplica (sin código).

## 2026-10-09 22:20 (America/Lima) · F1-00 Planificación (ERD, migraciones, dudas, mapa)

- Qué hice: leí las referencias (README, matriz, informe UX, guía v2, prompts-v2, DentalPin) y la fuente principal `docs/especificacion/` (especificacion.md §1–5, §6 M0–M1, §7–8; modelo_datos.md completo; prompts_laravel.md reglas + Anexo B). Propuse el ERD multi-clínica, las migraciones, los ADR y el mapa de módulos. Sin código ni composer.
- Archivos tocados: `docs/coordinacion/MODELO-DATOS.md` (sección añadida «Propuesta F1-00»; placeholder original intacto), `docs/coordinacion/DECISIONES.md` (10 filas PROPUESTA), `docs/coordinacion/TAREAS.md` (F1-00 → revisión, nota de entorno en F1-01, filas nuevas F1-18/19/20), este log, `docs/ia/TAREAS.md`. **Sin borrados.**
- Decisiones tomadas y por qué: todas como PROPUESTA en `DECISIONES.md` (Laravel 12, BIGINT + public_code, clinic_id + global scope, 4 roles + permisos directos, PIN con PC de confianza, 38 hallazgos + variantes, DomPDF, cifrado de textos clínicos, tablas nuevas, prompts completos como fuente).

### Dudas y vacíos (para el humano)

1. **Single-tenant vs SaaS:** `modelo_datos.md` dice «un solo consultorio, sin multi-sede»; COMPARTIDO dice SaaS multi-clínica. Propongo `clinic_id` en todo + global scope, 1 usuario = 1 clínica, sin `branches`. ¿Aprobado?
2. **4 roles, permisos de `receptionist` vs `assistant`:** el spec solo define 3. Propuesta: `receptionist` = el `assistant` del spec (agenda, caja, comprobantes, recall; clínico solo con `clinical.view`); `assistant` (asistente dental) = ve clínico en solo lectura + agenda, **sin** caja ni comprobantes. ¿Correcto?
3. **PDF:** el spec pide Chromium (`spatie/laravel-pdf`, exige VPS); COMPARTIDO y Verpex piden DomPDF. Propongo DomPDF. ¿Verpex es hosting compartido o VPS?
4. **Recetas, consentimientos, CIE-10 y ubigeo:** COMPARTIDO los exige en F1, el spec v1 no los tiene. Propongo tablas mínimas (MODELO-DATOS §2). Necesito **archivos fuente oficiales** de CIE-10 (MINSA) y ubigeo (INEI) en `docs/normativa/`; no los invento.
5. **Formatos de consentimiento y receta:** ¿la clínica tiene plantillas propias? Si no, redacto textos base marcados «borrador, validar con la clínica».
6. **Fases de módulos del spec que COMPARTIDO pone más tarde:** propuesta → F2: recall/seguimiento (M11), tablero y reportes (M13), comprobantes SUNAT con driver `fake` (M10). F3: API pública (M12), portal de pacientes (M12B), PWA completa, inventario, importación Excel. ¿De acuerdo, o SUNAT/portal suben de fase?
7. **Puntos NTS «pendiente de confirmar»:** DDE, giroversión, MB, movilidad (M1–M3 por defecto), restauración temporal sin sigla; más convenciones propias (extracción indicada `EX`, RR con corona roja). Se implementan como el JSON + bandera visible «pendiente de confirmar» hasta que el odontólogo valide.
8. **Datos tributarios reales** (RUC, régimen, afectación IGV de servicios) y **lista completa de precios**: solo 4 precios conocidos; el resto queda «sin precio» y no presupuestable (regla del spec). No bloquea F1.
9. **Número de sillones** y odontólogos de la clínica piloto (para seeds de demo realistas).
10. **Cursor tiene su propia numeración** (`docs/referencia/prompts_laravel.md` M00…M11); propongo que mande la del spec (M0–M14, M12B). ¿Ok?
11. **Entorno:** falta Laragon (Composer, MySQL) y `gd`/`intl` en PHP → F1-01 bloqueado hasta instalarlo.

### Mapa módulo ↔ Prompt v2 ↔ kanban ↔ spec ↔ fase

| Módulo | Prompt v2 (DentiFlow) | Kanban | Spec | Fase |
|---|---|---|---|---|
| Fundamentos, tokens, layout base | 0, 1 | F1-01, F1-16 | M0 | 1 |
| Clínicas (SaaS) + global scope | 0 | F1-02 | M0/M2 (+Δ1) | 1 |
| Auth, roles, PIN, auditoría | 2 | F1-03, F1-17 | M1 | 1 |
| Configuración, horarios, sillones, plantillas | 10 | F1-04 | M2 | 1 |
| Catálogo de servicios y precios | 10 | F1-04 | M3 | 1 |
| Pacientes, anamnesis, IHO-S, archivos | 4, 5 | F1-05, F1-06 | M4 | 1 |
| Agenda y citas (sin solapes), cumpleaños | 7 | F1-07, F1-08 | M5 | 1 |
| Odontograma NTS 188 | 6A–6D, 6F | F1-10, F1-11 | M6 | 1 |
| Plan + presupuesto desde odontograma | 6E | F1-18, F1-19 | M7 | 1 (decisión humana) |
| Historia clínica: evolución, procedimientos, CIE-10 | 5 | F1-09, F1-20 | M8 | 1 |
| Caja y cobros, cierre | 9 (caja) | F1-12, F1-13 | M9 | 1 |
| Recetas y consentimientos PDF | — | F1-14, F1-15 | (nuevo) | 1 |
| Tablero de inicio | 3 | — | M13 | 2 |
| Seguimiento 0/20/65, reactivación | 8 | — | M11 | 2 |
| Finanzas: dashboard y reportes | 9 | — | M13 | 2 |
| Comprobantes SUNAT (driver `fake`) | — | — | M10 | 2 (propuesta) |
| Móvil / PWA | 11 | — | M14 | responsive en F1; PWA F3 |
| API pública de reservas | — | — | M12 | 3 |
| Portal de pacientes | — | — | M12B | 3 |
| Inventario, importación Excel | — | — | (fuera spec v1) | 3 |

### Resumen ejecutivo — 1.ª pasada (tras «aprobado» + Laragon)

Orden (un commit por módulo, rama `feat/claude-<modulo>`, Pint + Pest en verde):
1. **M0** proyecto Laravel 12 + Livewire 3 + Tailwind (tokens guía v2 §3), ClinicClock, Money, helpers de formato, `lang/es`, componentes base, layout rail 60 px / barra inferior <900 px.
2. **M1** clínicas + global scope, login correo/contraseña, PIN en PC de confianza, 4 roles + permisos, auditoría (incluye lectura de HC).
3. **M2–M3** configuración, horarios, sillones, plantillas; catálogo con los 4 precios y el resto sin precio.
4. **M4** pacientes (DNI/CE/pasaporte, +51, apoderado, ubigeo), anamnesis cifrada, IHO-S, adjuntos privados.
5. **M5** agenda mes+día, estados, bloqueo real de solapes, cumpleaños.
6. **M6A–D** odontograma SVG (FDI, adulto/niño/mixta), catálogo 38 + extra, modos de marcado, reglas automáticas, versiones; tests QA-01…14.
7. **M7** presupuesto desde hallazgos (agrupar, cantidad × precio, descuento, PDF con/sin odontograma).
8. **M8** registrar atención, evolución, procedimientos, CIE-10.
9. **M9** caja, cobros (Yape/Plin), imputación, cierre.
10. Recetas y consentimientos PDF.

Estimación honesta: M0–M6 son el núcleo de la pasada; M7–M9 y PDFs según avance. Lo que quede se anota en `TAREAS.md`.

- Pendientes / dudas para el otro asistente o el usuario: las 11 dudas de arriba. Cursor: no tomar F1-xx hasta «aprobado».
- Tests: no aplica (solo docs).

## 2026-10-09 22:45 (America/Lima) · Entorno Laragon + respuestas definitivas F1-00

- Qué hice: instalé Laragon 8.7.0 con winget (paquete oficial `LeNgocKhoa.Laragon`, hash verificado); creé `C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.ini` desde `php.ini-development` con `gd`, `intl`, `zip`, `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `sodium` (bcmath ya integrado), `extension_dir` absoluto y `date.timezone = UTC`; puse PHP, Composer y MySQL de Laragon **al inicio** del PATH de usuario (no quité la entrada del PHP de WinGet); Laragon inicializó MySQL 8.4.3 (root sin contraseña, solo local) y responde en 3306. Pasé las PROPUESTAS de `DECISIONES.md` a aceptadas y agregué 7 filas (permisos del assistant, hosting compartido, plantillas genéricas, fuentes CIE-10/ubigeo, fases, seeds demo, entorno). Añadí «Cambio v2» en `MODELO-DATOS.md`.
- Archivos tocados: `docs/coordinacion/DECISIONES.md`, `docs/coordinacion/MODELO-DATOS.md` (solo añadido), `docs/coordinacion/TAREAS.md` (nota F1-01), este log, `docs/ia/TAREAS.md`. Fuera del repo: instalación de Laragon, `php.ini` nuevo y PATH de usuario. **Sin borrados.**
- Decisiones tomadas y por qué: las del humano (respuestas F1-00 §1–§11). F1-00 queda en **revisión** hasta su «aprobado» explícito del ERD.
- Pendientes / dudas: abrir una terminal nueva para que tome el PATH; Laragon no arranca solo con Windows (abrir `C:\laragon\laragon.exe` y «Iniciar todo» antes de trabajar); fuentes oficiales CIE-10 (MINSA) e INEI se buscan y documentan al llegar a M4/M8.
- Tests: `php -m` (en terminal nueva) lista gd, intl, zip, bcmath, pdo_mysql; `composer --version` → 2.10.2; `mysql -uroot -e "SELECT VERSION()"` → 8.4.3.

## 2026-11-10 (America/Lima) · Brief H0 — Mapa DentalPin -> Laravel

- Qué hice: análisis comparativo de los 63 módulos de DentalPin (solo resumen del manifest en `__init__.py` + nombres de archivos) contra routes/Models/Services/migrations/páginas Livewire de este repo. Creé `docs/MAPA-DENTALPIN.md` (tabla en 4 partes + orden sugerido de port, 10 primeros). Marcados «no aplica en Perú»: india_gst, razorpay, sdi_it, verifactu, nav_online, sistema_ts.
- Archivos tocados: `docs/MAPA-DENTALPIN.md` (nuevo), `docs/ia/CLAUDE-LOG.md` (append). Sin borrados; sin código, migraciones, tests ni config; sin commit/push; sin servidores ni MySQL.
- Decisiones tomadas y por qué: el estado tengo/a medias/falta sale de nombres de archivos y resúmenes, no de leer código; por eso hay que confirmar cada «tengo» al portar.
- Pendientes / dudas: 9 módulos con `summary` multilínea (clinical_notes, leads, inventory, documents, medical_reference, migration_import, schedules, payments, recalls) clasificados por nombre/CLAUDE.md de recalls; revisar al portar.
- Tests: n/a (solo documentación).

## 2026-11-10 (America/Lima) · Brief R1 — Revisión recalls (`feat/port-recalls`, diff 60ef6f8..5a001df)

- Qué hice: revisión del port de recalls (Cursor) leyendo el código; arreglos mínimos + tests que los cubren.
- Hallazgos corregidos:
  1. **Job diario deshacía el snooze** (alto): `openDueForClinic` llamaba `create()`, que actualiza el recall activo y pisaba `due_month` con el vencimiento de la secuencia al día siguiente de posponer. Ahora se salta al paciente si ya tiene un recall de control activo.
  2. **Job diario reabría cancelados/rechazados** (alto): cancelado y `contacted_declined` no son activos, así que al día siguiente se creaba otro pendiente. Ahora se salta si existe un recall de control creado después de `last_visit_on` (mismo ciclo), sea cual sea su estado.
  3. **Fuga de tenancy**: `openDueForClinic` hacía `ClinicContext::set()` sin restaurar. Ahora usa `ClinicContext::run()`.
  4. **N+1 en el job**: 2 `count()` por paciente para saber si se creó. Ahora una consulta de recalls existentes por lote y `wasRecentlyCreated`.
  5. **Transiciones**: `logAttempt` sobre un recall hecho/cancelado lo reabría (p. ej. a `contacted_scheduled`); `snooze` sobre hecho/cancelado movía `due_month` en silencio. Ambos lanzan `ValidationException` (`assertOpen`).
  6. **Validación de enlace**: `logAttempt` guardaba `linked_appointment_id` sin comprobar; ahora debe ser una cita del mismo paciente (y de la clínica, por el scope).
  7. **Volt `logAttempt`**: canal/resultado inválido daba 500 (`ValueError` de `from`); ahora 422 con `tryFrom`.
  8. **Orden de la lista mensual**: `orderBy('priority')` es alfabético (high, low, normal); ahora CASE alta → normal → baja.
- Revisado sin cambios: policy y permisos `recalls.view`/`recalls.manage` en ruta y acciones Volt (con chequeo de `clinic_id`); jobs con `ApplyClinicContext` y solo ints en el payload (cola database OK); `DB::afterCommit` en `AppointmentBookingService`; migración reversible.
- Archivos tocados: `app/Services/RecallService.php`, `resources/views/livewire/pages/recalls/index.blade.php`, `tests/Feature/Crm/RecallStateTest.php` (+7 tests, uno con dataset de 2), `docs/ia/CLAUDE-LOG.md`, `docs/ia/TAREAS.md`. Sin borrados. Odontograma, colores/diseño y roles sin tocar.
- Pendientes / dudas (fuera del diff o de decisión humana, no tocados):
  - Métrica «Agendaron tras contactar» en la vista hace una consulta por paciente contactado (N+1 preexistente de F1-CRM).
  - Un recall activo de un ciclo anterior (visita completada sin cita enlazada) no se cierra solo; el job ya no lo pisa, queda «atrasado» para gestión manual.
  - Recalls en `needs_review` no vuelven a activo al desarchivar al paciente.
  - Los botones de la lista se muestran también en recalls cerrados; el servidor ya los rechaza, pero la UI no muestra el error (tarea de Cursor si se quiere ocultar).
  - `dashboardStats`: `$monthEnd` sin usar; «citas enlazadas (mes)» se basa en `updated_at`, aproximado.
- Tests: **NO VERIFICADO**. En esta sesión Bash quedó sin permiso (cada comando pedía aprobación en modo no interactivo); no pude correr pint, tests ni commit. Comandos pendientes, en orden:
  `vendor/bin/pint app/Services/RecallService.php resources/views/livewire/pages/recalls/index.blade.php tests/Feature/Crm/RecallStateTest.php` → `php artisan test tests/Feature/Crm/RecallsTest.php tests/Feature/Crm/RecallStateTest.php` → `git add` de esos archivos + bitácoras → `git commit -m "fix(recalls): revision Claude"` (sin push ni merge).

## 2026-11-10 (America/Lima) · Brief R2 — Revisión budget (`feat/port-budget`, commit 6928d0f vs 19b6bc4)

- Qué hice: revisión del port de versiones y firma en consultorio (Cursor). Sin acceso a Bash/git en esta sesión, el alcance del diff se tomó de la entrada P2 de `docs/ia/CURSOR.md` (migración `2026_11_10_150000`, `Quote`, `QuoteSignature`, `QuotePolicy`, `QuoteService`, `PlanQuoteService`, Volt `pages/patients/budget`, tests) y se leyó el código actual.
- Hallazgos corregidos:
  1. **Se podía versionar un presupuesto aprobado** (alto): `QuotePolicy::version` aceptaba cualquier estado ≠ borrador. Un aprobado (con cobros posibles) generaba un borrador con el mismo número que se podía aprobar otra vez → dos aprobados del mismo número y doble cobro en caja. Ahora solo Enviado, Rechazado o Caducado.
  2. **Ramas paralelas de versiones** (alto): se podía versionar una versión vieja (p. ej. v1 rechazada o cancelada) mientras v2 seguía enviada → v2 y v3 vivas a la vez, ambas aceptables. `createVersion` ahora bloquea todas las versiones del número (`lockForUpdate`), devuelve el borrador si ya existe (antes se miraba fuera de la transacción: doble clic = dos borradores) y solo versiona la última; si no, `DomainRuleException`. Re-autoriza sobre la fila bloqueada.
  3. **Aceptar o firmar un enviado caducado** (medio): `guardAcceptable` no miraba `expires_at`; `PlanQuoteService` sí. Ahora un enviado vencido lanza «El presupuesto caducó. Crea una nueva versión.» (no se marca Caducado dentro de la transacción para no revertir; queda Enviado y se puede versionar).
  4. **Presupuestos de plan aceptados por la vía equivocada** (medio): la pantalla de presupuesto muestra el último presupuesto del paciente, que puede ser de un plan. `acceptInClinic`/`accept`/`send`/`createVersion` de `QuoteService` lo aceptaban sin activar el plan ni sus ítems (eso lo hace `PlanQuoteService::accept`). `QuotePolicy` `send`/`accept`/`version` exigen `plan_id === null`; los botones se ocultan solos por `@can`.
  5. **`accepted_via` inconsistente**: `QuoteService::accept` guardaba `manual` y `PlanQuoteService` `staff` para lo mismo (aprobación del personal sin firma). Unificado a `staff`.
- Revisado sin cambios: migración (guards `hasColumn`/`hasTable`, `down` reversible, FK `parent_quote_id` nullOnDelete); `QuoteSignature` con `BelongsToClinic` (clinic_id lo pone el hook desde el usuario, igual que el resto); dinero en `Money`/decimal, sin floats; hash SHA-256 número|versión|total; nombre de firmante validado 3–200 y escapado en Blade; eager loading `items.service` y `signatures` en la vista.
- Archivos tocados: `app/Policies/QuotePolicy.php`, `app/Services/QuoteService.php`, `tests/Feature/Budget/QuoteServiceTest.php` (+4 tests), `docs/ia/CLAUDE-LOG.md`, `docs/ia/TAREAS.md`. Sin borrados. Odontograma MINSA, colores/diseño, roles y migraciones sin tocar.
- Pendientes / dudas (fuera del diff o decisión humana, no tocados):
  - `openDraft` (previo) devuelve cualquier borrador del paciente, incluido uno de plan; «Ítem manual» y «Actualizar desde hallazgos» podrían editar un borrador de plan. Conviene filtrar `plan_id IS NULL` (tarea aparte).
  - El hash de firma no incluye las líneas (solo número, versión y total); suficiente para MVP, revisar antes del portal.
  - Sin índice único `(clinic_id, number, version)` en `quotes`; el lock del arreglo 2 lo cubre en la app.
- Tests: **NO VERIFICADO**. Bash sin permiso en esta sesión (solo `tail` pasó; `git`, `php` y `pint` pedían aprobación en modo no interactivo). Comandos pendientes, en orden:
  `vendor/bin/pint app/Policies/QuotePolicy.php app/Services/QuoteService.php tests/Feature/Budget/QuoteServiceTest.php` → `php artisan test tests/Feature/Budget` → `git diff 19b6bc4 6928d0f --stat` (confirmar que no hay archivos del diff sin revisar) → `git add app/Policies/QuotePolicy.php app/Services/QuoteService.php tests/Feature/Budget/QuoteServiceTest.php docs/ia/CLAUDE-LOG.md docs/ia/TAREAS.md` → `git commit -m "fix(budget): revision Claude"` (sin push ni merge).

## 2026-11-10 (America/Lima) · Brief R2b — Dejar budget en verde (`feat/port-budget`)

- Causa de los 6 fallos (BudgetPageTest «enviar, nueva versión y firma» y 5 de QuoteServiceTest): **no es el código de la revisión R2, es el autoload de Composer**. `vendor/composer/autoload_static.php` (el que usa PHP ≥ 5.6) tiene `App\`, `Tests\`, `Database\Seeders\` y `Database\Factories\` apuntando a `__DIR__ . '/../../../..'.'/clinica-odontograma'`, es decir `D:\dev\clinica-odontograma` (201 entradas del classmap también). Los tests corren contra la copia vieja de ese proyecto: su `QuoteService` no tiene `createVersion` ni `acceptInClinic` y su `accept()` no guarda `accepted_via` (de ahí el `null`) → `MethodNotFoundException`/llamadas inexistentes. `autoload_classmap.php` sí usa `$baseDir` correcto: el `autoload_static.php` quedó de un `dump-autoload` hecho con otra ruta base. El `vendor/` de `clinica-odontograma` es otro y usa `'/../..'` (no es un junction compartido).
- Arreglo: `composer dump-autoload` en este repo (regenera solo `vendor/`, no versionado). Sin cambios en `app/`, `tests/` ni `database/`: releí `QuoteService`, `QuotePolicy`, `Quote`, `QuoteSignature`, `QuoteStatus`, la migración `2026_11_10_150000` y la vista Volt `pages/patients/budget`; los 6 tests casan con el código actual (versionado solo desde la última versión con lock, aprobado no versionable → `AuthorizationException`, enviado caducado → `DomainRuleException`, firma con hash y `accepted_via = in_clinic`). Se mantienen las correcciones de R2.
- Archivos tocados: `docs/ia/CLAUDE-LOG.md`, `docs/ia/TAREAS.md`. Sin borrados. MINSA, odontograma, colores/diseño y roles sin tocar.
- Tests: **NO VERIFICADO**. Bash sin permiso en esta sesión (modo no interactivo: `composer`, `php`, `git` piden aprobación). Sin verde no hice pint ni commit, como pide el brief. Comandos pendientes, en orden (PowerShell, en la raíz del repo):
  1. `C:\laragon\bin\composer\composer.bat dump-autoload` (o `composer dump-autoload`)
  2. `vendor/bin/pest tests/Feature/Budget` → esperado 33 passed (29 + 4 de R2)
  3. `vendor/bin/pint app/Policies/QuotePolicy.php app/Services/QuoteService.php tests/Feature/Budget/QuoteServiceTest.php`
  4. `php artisan test` (gate completo; si el autoload estaba roto, otros resultados recientes en esta PC pueden haber corrido contra `clinica-odontograma`)
  5. `git add app/Policies/QuotePolicy.php app/Services/QuoteService.php tests/Feature/Budget/QuoteServiceTest.php docs/ia/CLAUDE-LOG.md docs/ia/TAREAS.md` → `git commit -m "fix(budget): revision Claude"` (sin push ni merge; si falla por `--trailer`, workaround `commit-tree` de INICIO-SESION).
- Pendiente para el humano: averiguar qué corrió `dump-autoload` con base `D:\dev\clinica-odontograma` sobre este `vendor/` (¿Cursor u otro script con `--working-dir`/`COMPOSER_VENDOR_DIR`?) para que no se repita.
## 2026-11-10 (America/Lima) · Brief R3 — Revisión Opus del odontograma (`feat/odontograma-100`, diff 19b6bc4..945a837)

- Qué hice: revisión del diff O1 (Cursor) leyendo el código: símbolos y colores NTS 188, estados por cara y pieza, historial, PDF, sync plan→odontograma, clinic_id, permisos, N+1 y tests. Arreglos mínimos más tests que los cubren. Norma MINSA, colores, diseño y roles sin cambios.
- Test que fallaba: `TreatmentItemOdontogramEvolutionTest` usaba `QuoteService` (presupuesto por hallazgos), que no tiene `send()`, y fallaba con un error fatal. El flujo enviar/aceptar del plan es `PlanQuoteService`; se corrigió la dependencia del test sin tocar sus expectativas.
- Hallazgos corregidos:
  1. **Pest** (alto): `tests/Pest.php` declaraba `extend(TestCase)` en `Unit` y otra vez en `Unit/OdontogramBudgetPreviewTest.php`, y Pest lanza `TestCaseAlreadyInUse`. Ahora hay un solo extend y el test Unit usa `uses(RefreshDatabase::class)` en su propio archivo.
  2. **Sync: ítem sin pieza** (alto): resolvía todos los hallazgos rojos de ese tipo en toda la boca. Ahora sin pieza no resuelve nada y solo escribe la nota.
  3. **Sync: reglas del presupuesto** (alto): solo usaba el mapa del borrador, así que ítems creados desde `FindingServiceRules` no se sincronizaban: OPE-RS para caries CE, END-GEN para CDP y CIR-EXO para extracción indicada. Ahora acepta cualquiera de los dos mapas.
  4. **Sync: resultado azul** (medio): copiaba el origen y las caras del hallazgo rojo; por ejemplo, una fractura de pieza daba una restauración sin caras. Ahora el origen sale del `tipo_marcado` del hallazgo resultado (`OdontogramService::originFor`, ahora público). Las caras salen del hallazgo, o si no del ítem (`16-O`). Si no hay caras conocidas no se inventa la restauración, pero el rojo sí se resuelve.
  5. **Sync: clinic_id** explícito desde el odontograma, sin depender del usuario logueado, y la copia excluye hallazgos ya resueltos.
  6. **`setItemStatus`** (alto): la sync corría fuera de la transacción y también en ítems que ya estaban hechos; un doble clic abría otra evolución y otra nota. Ahora corre dentro de la transacción y solo en la transición a hecho.
  7. **Permisos** (alto, Ley 29733): la pestaña Evolución mostraba el texto de las notas clínicas al asistente, que tiene `odontogram.view` pero no `clinical.view`. Ahora solo se consultan y muestran con `viewClinical`; sin permiso aparece un aviso.
  8. **Permisos UI**: el botón «Imprimir MINSA» se mostraba al asistente y el PDF le respondía 403. Ahora el botón también exige `viewClinical`.
  9. **Auditoría PDF**: la descarga del PDF MINSA no quedaba en `audit_logs`. Ahora registra `clinical_record.viewed` con `format=pdf_minsa`.
  10. **PDF**: la arcada salía en inglés («Arcada upper»); ahora dice «Arcada superior/inferior», igual que en el lienzo.
  11. **N+1 del borrador de presupuesto**: hacía una consulta de servicio por hallazgo; ahora hace una sola `whereIn`. Además excluye hallazgos resueltos o anulados.
  12. **END-PUL**: el resultado azul era tratamiento de conductos (TC); ahora es pulpotomía (PP), según el catálogo NTS. OPE-RS da restauración definitiva (R).
  13. **Render del Volt**: el historial (3 consultas más los lienzos) y las notas se calculaban en cada render; ahora solo con su pestaña abierta, y `versions()` se calcula una vez. La comparación usa la dentición de la versión vigente. La hora de las notas se muestra en hora de Lima, no en UTC.
- Tests añadidos (7):
  - AssistantReadOnly: el asistente no lee las notas de evolución.
  - MinsaPdf: la descarga queda auditada; el asistente no ve el enlace.
  - TreatmentItem: ítem sin pieza; CE con OPE-RS (incluye clinic_id); doble «hecho».
  - Unit BudgetPreview: un hallazgo resuelto no entra al borrador.
- Archivos tocados:
  - `app/Services/TreatmentOdontogramSync.php`, `app/Services/TreatmentPlanService.php`, `app/Services/OdontogramService.php` (solo la visibilidad de `originFor`), `app/Support/OdontogramBudgetPreview.php`
  - `app/Http/Controllers/OdontogramMinsaPdfController.php`, `app/Services/OdontogramMinsaPdfService.php`
  - `resources/views/livewire/pages/patients/odontogram.blade.php`
  - `tests/Pest.php`, `tests/Unit/OdontogramBudgetPreviewTest.php`, `tests/Feature/Odontogram/{AssistantReadOnlyOdontogramTest,OdontogramMinsaPdfTest,TreatmentItemOdontogramEvolutionTest}.php`
  - `docs/ia/CLAUDE-LOG.md`, `docs/ia/TAREAS.md`
  - Sin borrados; sin migraciones; `phpunit.xml` sin tocar.
- Revisado sin cambios:
  - Colores rojo/azul por `color_regla` (`conditionFor`), siglas validadas contra el catálogo.
  - Policies `OdontogramPolicy` y `viewOdontogram`; recepción sigue sin acceso.
  - Ruta del PDF con chequeo paciente↔odontograma (404) y `viewClinical` (403).
  - Versiones anteriores en solo lectura.
  - Colores hex del PDF (DomPDF no usa los tokens de Tailwind).
- Pendientes / dudas (no tocados):
  - «Registrar atención» con varios ítems abre una evolución por ítem y suma una nota automática por ítem a la nota del usuario. Agrupar en una sola evolución requiere decidir el flujo.
  - Evolución manual («Nueva evolución») no copia hallazgos (decisión de Cursor); la sync sí copia los vigentes. Hay que unificar el criterio con el humano.
  - `QuoteService::lineGaps`/`writeFindingLines`: una consulta de servicio por hallazgo (N+1 preexistente, fuera del diff).
  - Mapa del borrador `pieza_ausente → CIR-EXO` (pieza ausente siempre azul, así que nunca entra al borrador): revisar con el odontólogo.
  - Snapshot de los 38 símbolos (QA-12/13) y reglas 6D siguen pendientes según `ODONTOGRAMA-PENDIENTES.md`.
- Tests: **NO VERIFICADO**. Bash siguió sin permiso en esta sesión (cada comando pedía aprobación en modo no interactivo); no pude correr pint, Pest ni git. Comandos pendientes, en orden (Pest desde `subst X: D:\dev\clinica-odontograma`):
  1. `vendor/bin/pint app/Services/TreatmentOdontogramSync.php app/Services/TreatmentPlanService.php app/Services/OdontogramService.php app/Support/OdontogramBudgetPreview.php app/Http/Controllers/OdontogramMinsaPdfController.php app/Services/OdontogramMinsaPdfService.php tests/Pest.php tests/Unit/OdontogramBudgetPreviewTest.php tests/Feature/Odontogram`
  2. `vendor/bin/pest tests/Feature/Odontogram tests/Unit/OdontogramBudgetPreviewTest.php tests/Unit/OdontogramCanvasTest.php tests/Feature/Budget`
  3. `git add app/ resources/ tests/ database/ routes/ composer.json docs/` y luego `git commit -m "fix(odontograma): revision Opus"`. Sin push ni merge, y sin `phpunit.xml`.

## 2026-11-10 (America/Lima) · Fable F1 — Pasada crítica del odontograma (`feat/odontograma-100`, diff 19b6bc4..9ad09b8)

- Qué hice: revisión solo de puntos críticos (seguridad, integridad, NTS 188, N+1, UI) leyendo el código del diff. Un arreglo aplicado; el resto quedó como hallazgo o propuesta.
- Arreglo aplicado (1):
  - `TreatmentOdontogramSync`: al cerrar una exodoncia (`CIR-EXO` / `CIR-EXO-RR` → `pieza_ausente` DEX) la evolución copiaba los demás hallazgos de esa misma pieza. Resultado: pieza ausente con caries roja, y esa caries entraba al presupuesto por hallazgos (`QuoteService` usa el odontograma activo) como línea cobrable de una pieza ya extraída. Ahora los hallazgos de pieza única de la pieza extraída no se copian a la nueva versión. La versión cerrada no se toca (append-only). Hallazgos de rango (`tooth_to`) o multi-pieza (`teeth`) sí se copian.
  - Test nuevo: «una exodoncia deja la pieza ausente sin arrastrar sus otros hallazgos a la evolución».
- Archivos tocados: `app/Services/TreatmentOdontogramSync.php`, `tests/Feature/Odontogram/TreatmentItemOdontogramEvolutionTest.php`, esta bitácora y `docs/ia/TAREAS.md`. Sin borrados, sin migraciones, sin cambios de norma, colores ni roles.
- Revisado sin hallazgo crítico:
  - Tenancy: `Odontogram`, `OdontogramFinding`, `TreatmentPlan(Item)`, `ClinicalNote`, `Service`, `Patient` usan `BelongsToClinic`; el binding de ruta del PDF pasa por el scope; la sync fija `clinic_id` del odontograma.
  - Autorización / IDOR: PDF con paciente↔odontograma (404), `viewClinical` + `view`, auditoría; Volt con `#[Locked]`, `setVersion` acotado al paciente, anulación acotada al odontograma mostrado; `plan-panel` acota ítems al plan actual.
  - XSS: toda salida de Blade y del PDF va con `{{ }}`; el PDF no carga recursos remotos ni datos de usuario en URLs.
  - Transacciones / concurrencia: la sync corre dentro de la transacción de `setItemStatus` (plan e ítem con lock); `evolve` bloquea el odontograma y el único `active_marker` impide dos activos. Dos cierres simultáneos: el segundo falla limpio y revierte.
  - NTS 188: siglas del resultado azul (R, DEX, TC, PP, CM, S) existen en el catálogo y respetan `color_regla`.
- Hallazgos no críticos (no tocados):
  - `OdontogramBudgetPreview` suma con `float`. Es solo el borrador referencial en pantalla; el presupuesto real usa `Money`. Conviene pasarlo a `Money` cuando se toque.
  - `ToothFdi::parse` acepta números que no son FDI (p. ej. 58, 68). No hace daño: no puede existir hallazgo en esa pieza, así que la sync no resuelve nada.
  - Dos hallazgos rojos de la misma pieza que apunten a exodoncia generarían dos `pieza_ausente` en la evolución (caso raro).
  - El componente Volt recalcula el borrador y consulta el último plan en cada render (pocas consultas, sin N+1).
  - Pestaña Presupuesto: el texto dice «odontograma vigente» pero las líneas son de la versión mostrada.
- Propuestas para los 3 pendientes de Opus (NO aplicadas):
  1. Varios ítems en «Registrar atención» → una evolución por ítem. Propuesta: agregar `TreatmentPlanService::setItemsDone(array $items, User $actor)` que, en una transacción, marque todos los ítems y llame una sola vez a un nuevo `TreatmentOdontogramSync::afterItemsMarkedDone(Collection $items, User $actor)`: un solo `evolve`, resolver los objetivos de todos los ítems, copiar el resto una vez y escribir una sola nota («Procedimientos realizados: …», una línea por ítem). `attend.blade.php` llamaría a ese método y concatenaría esas líneas a la nota del usuario en vez de crear notas aparte. `setItemStatus` quedaría como envoltorio de un ítem. Decisión del humano: una nota conjunta o una por ítem.
  2. Evolución manual vacía vs. sync que copia. Propuesta: unificar en «la evolución siempre parte del estado vigente». Mover `duplicateFinding` a `OdontogramService` como `carryOver(Odontogram $from, Odontogram $to, array $exceptIds)` y llamarlo desde `evolve` (y desde la sync con los resueltos como excepción). Motivo: con la evolución vacía el presupuesto por hallazgos y el PDF MINSA de la versión activa quedan en blanco, y hay que volver a marcar toda la boca. Riesgo: cambia un test de Cursor que espera evolución vacía → requiere su acuerdo en `TAREAS.md`.
  3. N+1 de `QuoteService::lineGaps` / `writeFindingLines`. Propuesta: calcular antes los códigos de servicio de todos los hallazgos, traer los servicios con un `whereIn('code', …)->where('is_active', true)->get()->keyBy('code')`, y resolver precios en bloque (lista por defecto una vez + `ServicePrice::whereIn('service_id', …)`, p. ej. con un `PriceResolver::forMany(Collection $services)`). Pasa de ~3 consultas por hallazgo a 3 en total; mismo patrón que ya usa `OdontogramBudgetPreview`.
  - Los otros dos de la lista de Opus (mapa `pieza_ausente → CIR-EXO` y snapshot de 38 símbolos / reglas 6D) siguen igual: el primero es código muerto inofensivo (pieza ausente nunca es roja) y se puede quitar del mapa con OK del odontólogo; el segundo sigue en `ODONTOGRAMA-PENDIENTES.md`.
- Pendientes / dudas: confirmar con el odontólogo que, tras la exodoncia, los hallazgos previos de esa pieza solo deben quedar en la versión cerrada (es lo implementado).
- UI: **NO VERIFICADO** visualmente. No hubo permiso para Bash ni Playwright en esta sesión, así que no hay capturas. Revisión solo por código: sin cambios de UI en esta pasada.
- Tests: **NO VERIFICADO**. Bash sin permiso; no corrí pint, Pest ni git. Comandos pendientes, en orden (Pest desde `subst X: D:\dev\clinica-odontograma`):
  1. `vendor/bin/pint app/Services/TreatmentOdontogramSync.php tests/Feature/Odontogram/TreatmentItemOdontogramEvolutionTest.php`
  2. `vendor/bin/pest tests/Feature/Odontogram tests/Unit/OdontogramBudgetPreviewTest.php tests/Unit/OdontogramCanvasTest.php tests/Feature/Budget`
  3. `vendor/bin/phpstan analyse`
  4. `git add app/Services/TreatmentOdontogramSync.php tests/Feature/Odontogram/TreatmentItemOdontogramEvolutionTest.php docs/ia/CLAUDE-LOG.md docs/ia/TAREAS.md docs/ia/BRIEF-F1-ODONTOGRAMA.md` y luego `git commit -m "fix(odontograma): pasada Fable F1"`. Sin push ni merge.

## 2026-11-10 (America/Lima) · Brief L — Periodontograma (`feat/port-periodontogram`)

- Qué hice: port del periodontograma de DentalPin. Diseño propio en Laravel, sin copiar código.
  - Un examen por fecha (snapshot). Estados: borrador y cerrado. Un solo borrador por paciente. Abrir es idempotente.
  - 6 sitios por pieza (MV, V, DV, ML, L, DL). Por sitio: PS, MG, sangrado, placa y supuración. El NIC se calcula como PS + MG.
  - Por pieza: estado (presente, ausente o implante), movilidad de Miller (0–3), furca vestibular y lingual (0/I/II/III), pronóstico y encía queratinizada.
  - Al abrir, las piezas ausentes (`pieza_ausente`, `edentulo_total`) e implantes (`implante_dental`) se leen del odontograma vigente. El odontograma no se modifica.
  - Índices: BoP %, IP % (denominador 6 × piezas presentes), sitios PS ≥ 4 mm, piezas PS ≥ 5 mm, NIC medio y supuración. Se calculan en vivo en el borrador y se congelan al cerrar.
  - Comparación entre exámenes: diferencia de índices y sitios que empeoraron o mejoraron.
  - PDF A4 horizontal.
  - Pestaña «Periodontograma» en la ficha del paciente.
  - UI: grilla por arcada con gráfico SVG por cara (margen gingival, fondo de bolsa y línea punteada del examen comparado).
  - Captura por teclado: flechas y Enter para moverse; b, p y s para sangrado, placa y supuración. Al escribir el PS se salta al siguiente sitio.
- Archivos creados:
  - `database/migrations/2026_11_10_160000_create_periodontogram_tables.php`
  - `app/Enums/PeriodontogramStatus.php`, `app/Enums/PerioPrognosis.php`
  - `app/Models/PeriodontogramSnapshot.php`, `PeriodontogramTooth.php`, `PeriodontogramSite.php`
  - `app/Policies/PeriodontogramSnapshotPolicy.php`
  - `app/Services/PeriodontogramService.php`, `app/Services/PeriodontogramPdfService.php`
  - `app/Support/PeriodontalIndices.php`, `app/Support/PeriodontalChart.php`
  - `app/Http/Controllers/PeriodontogramPdfController.php`
  - `resources/views/livewire/patients/periodontogram-panel.blade.php` (Volt), `resources/views/pdf/periodontogram.blade.php`
  - Tests en `tests/Feature/Periodontogram/`: `PeriodontogramServiceTest.php`, `PeriodontogramPanelTest.php`, `PeriodontogramPdfTest.php`, `PeriodontalMathTest.php`
- Archivos modificados:
  - `app/Models/Patient.php`: relación `periodontogramSnapshots()`.
  - `app/Policies/PatientPolicy.php`: `viewPeriodontogram`.
  - `database/seeders/RolesAndPermissionsSeeder.php`: 2 permisos nuevos.
  - `tests/Feature/RolesAndPermissionsTest.php`: conteo de permisos de 45 a 47.
  - `resources/views/livewire/pages/patients/show.blade.php`: pestaña nueva.
  - `routes/modules/pdf.php`: ruta del PDF.
  - Esta bitácora y `docs/ia/TAREAS.md`.
  - Sin borrados. No se tocó la norma NTS 188 del odontograma, sus colores ni los roles existentes.
- Migraciones nuevas (1): `2026_11_10_160000_create_periodontogram_tables`, con 3 tablas:
  - `periodontogram_snapshots`: `clinic_id`, `patient_id`, `status`, `draft_marker`, `recorded_on`, `recorded_by`, `closed_at`, `closed_by`, `notes`, `indices` JSON. Unique `(patient_id, draft_marker)`.
  - `periodontogram_teeth`: unique `(snapshot_id, tooth_number)`.
  - `periodontogram_sites`: unique `(snapshot_id, tooth_number, site_code)`.
  - Todas con `clinic_id` y scope `BelongsToClinic`. Tiene `down()`.
- Permisos nuevos (los existentes no se renombraron):
  - `periodontogram.view`: odontólogo y asistente.
  - `periodontogram.edit`: odontólogo.
  - Admin vía `Gate::before`. Recepción no tiene ninguno.
  - El PDF además exige `clinical.view`, igual que el PDF MINSA, así que el asistente ve la pantalla pero no descarga.
- Ruta nueva: `GET pacientes/{patient}/periodontograma/{snapshot}/pdf` → `patients.periodontogram.pdf`. Da 404 si el examen no es de ese paciente o de esa clínica. Audita `clinical_record.viewed` con `format=pdf_periodontogram`.
- Auditoría: `periodontogram.opened`, `periodontogram.closed` (con índices) y `periodontogram.discarded`. No se audita cada tecla.
- Decisiones y por qué:
  - Snapshots con `draft_marker` en lugar de índice único parcial (MySQL no lo tiene). Es el mismo patrón que `odontograms.active_marker`.
  - El NIC medio se calcula solo sobre los sitios con PS y MG. DentalPin divide entre todos los sitios teóricos, lo que subestima el NIC en exámenes parciales.
  - BoP e IP usan como denominador 6 × piezas presentes (criterio de DentalPin). El implante cuenta como pieza presente.
  - Solo dentición permanente (11–48). La furca se registra por cara (V/L), no por raíz.
  - No hay entrada en el menú lateral: no es una pantalla nueva, es una pestaña dentro de la ficha (como Plan o Galería).
- Cómo probar:
  1. `php artisan migrate`
  2. `php artisan db:seed --class=RolesAndPermissionsSeeder` (agrega los 2 permisos)
  3. Entrar como `admin@consultorio.test` → Pacientes → ficha → pestaña «Periodontograma» → «Nuevo examen».
  4. Cargar PS y MG con el teclado y marcar sangrado con `b`. Cerrar el examen, abrir otro y comparar en «Comparar con otro examen». Descargar el PDF.
  5. Probar con un paciente que tenga piezas ausentes o implantes en el odontograma: deben aparecer grises o con «IMP».
- Pendientes:
  - El PDF no incluye el gráfico SVG (DomPDF no lo dibuja de forma fiable); solo tablas.
  - No hay dentición decidua ni mixta.
  - No hay furca por raíz (M/D/V).
  - No hay atajo para copiar el examen anterior.
  - No hay exportación a Excel.
  - El ancho de la grilla en móvil (390 px) usa scroll horizontal dentro de la tarjeta; falta revisarlo con capturas.
- UI: **NO VERIFICADO**. No corrí servidor ni Playwright (el brief no permite comandos), así que no hay capturas a 1440 ni 390 px. Falta revisar: contraste de la grilla, foco del teclado y el SVG alineado con las columnas.
- Tests: **NO VERIFICADO**. No corrí comandos. El coordinador debe correr, en orden:
  1. `vendor/bin/pint`
  2. `php artisan migrate`
  3. `vendor/bin/pest tests/Feature/Periodontogram tests/Feature/RolesAndPermissionsTest.php tests/Feature/Patients`
  4. `php artisan test`
  5. `vendor/bin/phpstan analyse`
  6. Commit sin push.
