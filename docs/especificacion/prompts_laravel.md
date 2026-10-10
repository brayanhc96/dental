# Guía de prompts para Claude y Cursor — Sistema dental (Laravel 11 + Livewire 3 + MySQL, Perú)

Versión 1.1 · 9 oct 2026 (cambios v1.1: configuración tributaria y proveedor OSE/PSE intercambiable en Prompts 2 y 10, visibilidad de agenda por permisos en 1/5/11/12/13, regla de precios sin definir en 3/6D/7, nuevo **Prompt 12B Portal de pacientes**) · Un prompt copy-paste por módulo, en orden de construcción. Nombres de tablas, columnas y estados: **exactamente** los de `modelo_datos.md`. Reglas funcionales: `especificacion.md` (módulos M0–M14).

## Cómo usar esta guía

1. Crea el repositorio y copia en `docs/` los tres documentos: `docs/especificacion.md`, `docs/modelo_datos.md`, `docs/prompts_laravel.md`, y `seeds/minsa_hallazgos.json` → `database/data/minsa_hallazgos.json`.
2. Crea `CLAUDE.md` y `.cursor/rules/proyecto.mdc` con el bloque **Reglas generales** de abajo (es el mismo texto para ambos).
3. Trabaja **un prompt por vez y en orden**. En Cursor usa modo Agent; en Claude (Claude Code o chat con el repo), pega el prompt completo.
4. Para cada prompt: (a) pide primero **plan de archivos** y revísalo; (b) deja que implemente; (c) ejecuta `php artisan test` y `./vendor/bin/pint --test` y `./vendor/bin/phpstan`; (d) verifica a mano los **criterios de aceptación**; (e) commit `feat(Mx): …`. No pases al siguiente con tests en rojo.
5. Si la IA se desvía (inventa columnas, textos en inglés, valida solo en el cliente), responde: "Revisa CLAUDE.md y docs/modelo_datos.md; corrige sin cambiar nombres".
6. **Sala limpia**: nunca pegues código, capturas ni textos del software DentalPin. Si la IA propone textos "como en DentalPin", pídele textos propios.

---

## Reglas generales (copiar en `CLAUDE.md` y `.cursor/rules/proyecto.mdc`)

```text
# Proyecto: sistema de gestión para consultorio dental en Perú
STACK FIJO: PHP 8.3, Laravel 11, MySQL 8.0 (InnoDB, utf8mb4), Livewire 3 + Blade + Alpine.js + Tailwind CSS 3, Vite,
Pest 3 (+ plugin Livewire), Laravel Pint, Larastan nivel 6, spatie/laravel-permission, brick/math,
propaganistas/laravel-phone, spatie/laravel-pdf (Browsershot), laravel-lang/lang (es). No agregues paquetes sin justificar.

DOCUMENTOS FUENTE: docs/especificacion.md (reglas, validaciones, mensajes, estados, pruebas) y docs/modelo_datos.md
(tablas, columnas, tipos, índices, enums). Usa EXACTAMENTE esos nombres. Si algo falta, pregúntame antes de inventarlo.

IDIOMA: identificadores en inglés snake_case (tablas, columnas, clases, enums). TODO texto visible al usuario en español
de Perú (labels, botones, mensajes, PDF, emails, errores de API). Nada en inglés en la UI, incluido el login.

FECHAS Y ZONA HORARIA: config app.timezone = 'UTC'; MySQL en '+00:00'; DATETIME siempre en UTC. Zona del consultorio
America/Lima vía App\Support\ClinicClock (now, today, toLocal, fromLocal). Columnas DATE (birth_date, valid_until,
issue_date, due_on, performed_on) son fechas puras: cast 'date:Y-m-d' inmutable, sin conversión de zona, nunca
toISOString(). Las fechas puras derivadas de un instante se toman en hora de Lima (ClinicClock::today()).
Mostrar con helpers fmt_date / fmt_datetime / fmt_time / fmt_money en pantalla, PDF y exportaciones. API: ISO 8601 con
offset -05:00. Recalls y sumas de meses: addMonthsNoOverflow.

DINERO: DECIMAL(12,2) en BD, BigDecimal (brick/math) en cálculos, redondeo HALF_UP a 2 decimales, nunca float.
Formato "S/ 1,234.50". Totales SIEMPRE recalculados en el servidor; lo que mande el cliente se ignora.
IGV 18 % configurable; precios incluyen IGV por defecto; afectación por servicio 10/20/30.

VALIDACIÓN Y ERRORES: Livewire Form Objects con reglas en PHP; mensajes en lang/es y attributes en español.
Cada error debajo de su campo (@error), aria-invalid, foco al primer error, resumen arriba con enlaces.
Errores de negocio como ValidationException::withMessages(['campo' => 'mensaje']) o DomainRuleException.
PROHIBIDO mostrar códigos HTTP (422, 500), URLs, nombres de clases o trazas al usuario. API: 422 con
{message, errors{campo:[...]}} en español; 409 con code estable.

ROLES: admin, dentist, assistant (spatie). Autoriza en servidor (Policies + $this->authorize en cada acción Livewire);
ocultar botones no es seguridad.

INTEGRIDAD: transacciones para todo lo que toca varias tablas; lockForUpdate para correlativos y agenda.
Datos clínicos y financieros no se borran: se anulan con motivo (voided_at, void_reason) y se auditan en audit_logs.
FKs clínicas/financieras con restrictOnDelete.

ODONTOGRAMA: norma NTS 188-MINSA/DGIESP-2022; solo dos colores #1C4FD1 (azul, buen estado/no patológico) y #C0271F
(rojo, mal estado/temporal/patológico); catálogo desde database/data/minsa_hallazgos.json; piezas FDI; caras
canónicas M, D, V, L, O.

WHATSAPP: solo enlaces https://wa.me/51XXXXXXXXX?text=... abiertos por clic del usuario; cada clic registra contact_logs.
Nunca envíes mensajes automáticos.

CÓDIGO: lógica de negocio en app/Services y app/Actions (no en componentes ni vistas); enums PHP backed en app/Enums con
label() en español; componentes Livewire delgados; tests Pest para cada regla (unit para cálculos, feature para flujos,
Livewire para formularios). Cada PR deja php artisan test, pint --test y phpstan en verde.

SALA LIMPIA: no copies código, textos ni etiquetas del software DentalPin ni de otros productos; redacta textos propios.

ENTREGA DE CADA TAREA: 1) plan de archivos, 2) implementación, 3) tests, 4) lista de criterios de aceptación cumplidos,
5) comandos para verificar.
```

---

## Prompt 0 · Fundamentos del proyecto (M0)

```text
Lee CLAUDE.md, docs/especificacion.md (secciones 2, 4 y M0) y docs/modelo_datos.md (sección 0 y 1).
OBJETIVO: crear desde cero el proyecto Laravel 11 "consultorio" con las bases que reutilizarán todos los módulos.

1. PROYECTO: laravel new consultorio (PHP 8.3), MySQL 8. Instala: laravel/breeze (stack livewire, sin dark-mode extra),
   livewire/livewire 3, pestphp/pest + pest-plugin-laravel + pest-plugin-livewire, laravel/pint, larastan/larastan,
   spatie/laravel-permission, brick/math, propaganistas/laravel-phone, laravel-lang/lang (publica 'es'),
   spatie/laravel-pdf. docker-compose (o Sail) con mysql:8.0 y mailpit para desarrollo.
2. CONFIG: config/app.php timezone 'UTC', locale 'es', fallback_locale 'es', faker_locale 'es_PE'.
   config/database.php mysql 'timezone' => '+00:00', strict true. config/clinic.php con timezone 'America/Lima',
   currency 'PEN', igv_rate 18, prices_include_igv true.
3. SOPORTE (app/Support):
   - ClinicClock: now(): CarbonImmutable en Lima; today(): CarbonImmutable fecha Lima 00:00; toLocal($dt);
     fromLocal(string $ymd, string $hi): CarbonImmutable en UTC; localDate($utcDateTime): 'Y-m-d'.
   - Money: wrapper inmutable sobre BigDecimal (of, plus, minus, multipliedBy, dividedBy con escala 2 HALF_UP,
     isNegative, isZero, compareTo, __toString '0.00'). Cast App\Casts\MoneyCast para columnas DECIMAL(12,2).
   - MoneyFormatter::format(Money|string): 'S/ 1,234.50'.
   - AmountInWords::soles('108.00') => 'CIENTO OCHO CON 00/100 SOLES' (hasta 999 999 999.99).
   - helpers.php (autoload files): fmt_date (d/m/Y), fmt_datetime (d/m/Y H:i en Lima), fmt_time (H:i Lima), fmt_money.
4. ERRORES: App\Exceptions\DomainRuleException (mensaje amigable + campo opcional). En bootstrap/app.php:
   - Peticiones API (api/*): ValidationException => 422 {"message":"Revisa los datos enviados.","errors":{...}};
     DomainRuleException => 409 {"message","code"}; ThrottleRequests => 429 con mensaje en español y Retry-After;
     cualquier otra => 500 {"message":"Ocurrió un error inesperado. Inténtalo nuevamente."} sin traza.
   - Web: páginas 403/404/419/429/500 propias en español.
   - resources/js/app.js: Livewire.hook('request', ({fail}) => fail(({status, preventDefault}) => {...})) que,
     ante fallos de red o 5xx, muestra el aviso "No pudimos guardar los cambios. Revisa tu conexión e inténtalo otra
     vez." en un toast propio y llama preventDefault() (nunca el modal por defecto con HTML/códigos).
5. TRADUCCIONES: lang/es/validation.php completo + lang/es/attributes.php propio (mapa campo => nombre en español),
   registrado en validation.attributes.
6. UI BASE (resources/views/components): input, select, textarea, date, money (prefijo S/, 2 decimales),
   phone (selector país, +51 por defecto), document-input (tipo + número), field-error, form-error-summary,
   confirm-dialog (Alpine, con slot de resumen y campo motivo opcional), toast, empty-state, badge-status
   (recibe un enum con label() y color()). Tailwind con tokens: bg #EEF1F6, card #FFFFFF, ink #0E1320, mute #616A79,
   line #E7EBF1, accent #0E7490, accent-50 #E4F1F5, primary navy #1E293B, danger #C0271F, warn #B45309, ok #16694E;
   modo oscuro con clase 'dark'. Fuente Inter; cifras con 'tabular-nums'.
7. LAYOUT autenticado (layouts/app.blade.php): barra lateral ≥ 900 px con Inicio, Agenda, Pacientes, Seguimiento,
   Caja, Comprobantes, Reportes, Configuración (ítems según permisos, por ahora todos visibles); barra inferior en
   móvil; cabecera de página reutilizable <x-page-header title subtitle :back actions>. Login y recuperación en español.
8. CI: .github/workflows/ci.yml con servicio mysql:8.0; pasos composer install, npm ci && npm run build, pint --test,
   phpstan (nivel 6), php artisan test --parallel.

TESTS (Pest):
- ClinicClockTest: con Carbon::setTestNow('2026-10-10 04:30:00 UTC') => ClinicClock::today() == '2026-10-09';
  fromLocal('2026-10-12','10:00') == '2026-10-12 15:00:00' UTC.
- MoneyTest: 0.10 + 0.20 = '0.30'; 100 / 1.18 = '84.75'; formato 'S/ 1,234.50'; negativo '-S/ 5.00'.
- AmountInWordsTest: 108.00, 1550.50, 0.99, 1000000.00.
- ApiErrorFormatTest: ruta de prueba que valida => 422 con message en español y errors por campo; sin 'Unprocessable'.
- LoginPageSpanishTest: GET /login contiene 'Ingresar' y no 'Sign in'.
- TranslationsCompletenessTest: cada regla de lang/en/validation.php existe en lang/es/validation.php.

CRITERIOS DE ACEPTACIÓN:
[ ] php artisan test, pint --test y phpstan pasan; CI verde.
[ ] SELECT @@session.time_zone desde la app devuelve +00:00.
[ ] Un formulario de ejemplo con error muestra el mensaje bajo el campo, en español, sin "422".
[ ] Cortar la red y pulsar guardar en un componente Livewire muestra el aviso propio, no un modal con HTML.
[ ] Layout responsive: a 390 px solo se ve la barra inferior y no hay scroll horizontal.
FUERA DE ALCANCE: roles, módulos de negocio.
```

---

## Prompt 1 · Acceso, usuarios, roles y auditoría (M1)

```text
Lee CLAUDE.md, docs/especificacion.md (sección 3 y M1) y docs/modelo_datos.md (users, roles spatie, audit_logs).
CONTEXTO: Laravel 11 + Livewire 3 + MySQL, proyecto del Prompt 0 funcionando.
OBJETIVO: autenticación en español, roles admin/dentist/assistant con la matriz de permisos y auditoría.

ARCHIVOS ESPERADOS:
- Migración que agrega a users: phone_e164, title_prefix, cop_number, rne_number, specialty, agenda_color, is_active,
  is_bookable_online, can_view_clinical, locale, last_login_at, must_change_password, preferences (JSON), deleted_at.
- Migración audit_logs (columnas e índices del modelo; sin updated_at; actor_type user/patient/system; actor_patient_id
  como BIGINT NULL indexado, su FK a patients se agrega en el Prompt 4).
- app/Enums/UserRole.php (admin, dentist, assistant; label()).
- database/seeders/RolesAndPermissionsSeeder.php con TODOS los permisos de la matriz (especificacion §3.2):
  patients.view, patients.create, patients.update, patients.archive, patients.merge, clinical.view, clinical.edit,
  odontogram.edit, odontogram.void_finding, odontogram.close, plans.manage, quotes.manage, quotes.accept,
  prices.override, appointments.view_own, appointments.view_all, appointments.manage, online_bookings.decide,
  payments.create, payments.void, cash.open_close, sales_documents.issue, sales_documents.credit_note, recalls.manage,
  messages.send_link, reports.view_own, reports.view_all, settings.manage, tax_settings.manage, integrations.manage,
  portal.manage, patient_update_requests.review, portal_codes.deliver, services.manage, users.manage, audit.view.
  dentist recibe appointments.view_own (NO view_all); admin y assistant reciben view_own + view_all.
- app/Services/AuditLogger.php: log(string $action, ?Model $auditable, array $old = [], array $new = []) con user, ip,
  user agent. Trait App\Models\Concerns\Auditable opcional para created/updated/deleted.
- Gate::before: admin tiene todo. Regla especial: 'clinical.view' para assistant solo si can_view_clinical = true
  (Gate::define('clinical.view', ...)).
- Livewire: Settings/Team/Index (lista con rol, color, estado), Settings/Team/Form (crear/editar),
  con casilla "Ve la agenda de todos" para odontólogos (da/quita el permiso DIRECTO appointments.view_all con
  givePermissionTo/revokePermissionTo, auditado), Profile/Edit (nombre, teléfono, contraseña, color), Settings/Audit/Index (filtros usuario, acción, rango de fechas
  en Lima, paginado 50).
- Middleware EnsurePasswordChanged (redirige a cambiar contraseña si must_change_password).
- Listener de Login/Failed/Logout → audit_logs; actualizar last_login_at.

REGLAS:
- Validaciones y mensajes EXACTOS de especificacion M1 (name, email único, role, title_prefix, cop_number requerido si
  dentist con ^\d{3,6}$, agenda_color único entre activos con mensaje "Ese color ya lo usa {nombre}. Elige otro.",
  password mínimo 10 con letras y números).
- Throttle de login: 5 intentos/10 min por email+IP, mensaje "Demasiados intentos. Vuelve a intentarlo en 10 minutos."
- No se puede desactivar ni quitar rol admin al último admin activo ("Debe quedar al menos un administrador activo.").
- Desactivar usuario: is_active=false, invalida sesiones (tabla sessions), muestra sus citas futuras (cuando exista
  agenda; por ahora deja un método que devuelve colección vacía).
- Sesión: lifetime 480 min.
- Paleta de 8 colores de agenda: #0E7490 #1E293B #7C3AED #BE185D #64748B #2563EB #A21CAF #15803D.

TESTS (Pest): login ok/ko en español; throttle; permisos por rol (dataset con 6 permisos clave × 3 roles);
assistant sin can_view_clinical => 403 en una ruta protegida por clinical.view y con el flag => 200;
último admin protegido; color duplicado; dentist sin COP rechazado; audit_logs registra login y cambio de rol;
usuario con must_change_password es redirigido; dentist sembrado tiene view_own y no view_all; la casilla da
view_all solo a ese odontólogo y queda en auditoría.

CRITERIOS DE ACEPTACIÓN:
[ ] Seed crea 3 roles y todos los permisos; un admin demo (admin@consultorio.test).
[ ] La pantalla Equipo crea un asistente y este, al entrar, debe cambiar su contraseña.
[ ] Todos los mensajes de error aparecen bajo cada campo en español.
[ ] Auditoría lista el login con hora de Lima.
FUERA DE ALCANCE: 2FA (opcional, dejar TODO), invitaciones por email.
```

---

## Prompt 2 · Configuración del consultorio (M2)

```text
Lee CLAUDE.md, docs/especificacion.md (M2, M2.T, §4.2, §4.3, §4.4) y docs/modelo_datos.md (clinics, rooms, clinic_hours,
professional_schedules, schedule_exceptions, message_templates, document_series, sequences).
CONTEXTO: Laravel 11 + Livewire 3; M0 y M1 hechos. Pantallas generales con settings.manage; Configuración tributaria
con tax_settings.manage.
OBJETIVO: pantallas de configuración y servicios de soporte para agenda, mensajes y comprobantes.

ARCHIVOS ESPERADOS:
- Migraciones de clinics, rooms, clinic_hours, professional_schedules, schedule_exceptions, message_templates,
  document_series, sequences (exactamente como en el modelo).
- Modelo Clinic con método estático current() (fila id=1 cacheada; se invalida al guardar).
- app/Rules: PeruvianRuc (formato + dígito verificador módulo 11, prefijos 10/15/16/17/20), PeruvianDni,
  CarnetExtranjeria, PassportNumber, PeruvianMobile (usa laravel-phone; normaliza a E.164).
- app/Services/SequenceService::next(string $key): int con lockForUpdate (crea la fila si no existe) y
  format helpers: clinicalRecord(int) 'HC-000123', yearly(prefix, year, n, pad).
- app/Services/MessageTemplateRenderer::render(string $key, array $vars): string; variables permitidas
  {paciente} {clinica} {fecha} {hora} {servicio} {doctor} {codigo} {monto} {enlace}; desconocidas => ''.
  Regla de validación AllowedTemplateVariables.
- app/Services/WhatsAppLinkBuilder::for(string $e164, string $text): 'https://wa.me/51987654321?text=...'
  (quita '+', rawurlencode del texto).
- Migración contact_logs (columnas del modelo; recall_id, appointment_id y quote_id como BIGINT NULL indexados; sus FKs
  se agregan en los Prompts 5, 7 y 8 al crear esas tablas) + enums ContactChannel y ContactOutcome +
  app/Services/ContactLogger::whatsappOpened(Patient, string $templateKey, string $body, array $context = []) y
  ::call(Patient, ContactOutcome, ...). Componente Blade x-whatsapp-button (patient, template, vars, context) que
  muestra el texto antes de abrir wa.me, registra el contacto con una acción Livewire y abre la URL en pestaña nueva;
  no se muestra si do_not_contact o sin whatsapp_opt_in (indica el motivo).
- Livewire en Settings/: ClinicProfile, ClinicHours (filas por día ISO 1-7, varios turnos), Rooms,
  ProfessionalSchedules (selector de profesional, turnos por día, sillón opcional), Exceptions (feriados, vacaciones,
  bloqueos; fechas/hora en Lima → UTC; lista de citas afectadas vía interfaz AffectedAppointmentsQuery que por ahora
  devuelve vacío), MessageTemplates (pestañas por categoría, vista previa con datos de ejemplo, "Restaurar texto
  original"), TaxSettings ("Configuración tributaria", ver abajo), Quotes (quote_validity_days,
  max_assistant_discount_percent), OnlineBooking (enabled, lead, max days, ttl, cancel hours), Portal (portal_enabled,
  portal_channels, TTLs, intentos, inactividad, portal_booking_auto_confirm; se usará en el Prompt 12B).
- Livewire Settings/TaxSettings (tax_settings.manage) con pestañas: Contribuyente (ruc, legal_name, fiscal_address,
  ubigeo, taxpayer_type ruc10/ruc20, tax_regime nuevo_rus/rer/mype/general), IGV (igv_rate, prices_include_igv,
  default_igv_affectation y vista previa "S/ 120.00 → valor S/ 101.69 + IGV S/ 18.31" con el calculador de §4.2),
  Afectación por servicio (se completa en el Prompt 3: deja el componente con la tabla vacía si no hay servicios),
  Series (document_series) y enlace a Proveedor de facturación (Prompt 10). Enums TaxpayerType y TaxRegime.
  Cada guardado: audit 'tax_settings.updated' con antes/después y aviso "Estos cambios afectan los comprobantes que
  emitas desde ahora. Consúltalo con tu contador." Nunca recalcula documentos existentes.
- Seeders: ClinicSeeder, MessageTemplatesSeeder (textos PROPIOS, cortos, cálidos, en español peruano neutro, claves:
  appointment_confirmation, appointment_reminder, recall_notice_1, recall_notice_2, recall_notice_3, quote_follow_up,
  birthday, payment_reminder, post_care, online_booking_received, online_booking_confirmed, online_booking_rejected),
  DocumentSeriesSeeder (F001 01, B001 03, FC01 07→01, BC01 07→03), HolidaysSeeder (feriados nacionales Perú 2026 y
  2027 como schedule_exceptions type holiday, user_id null, todo el día Lima convertido a UTC).

VALIDACIONES (mensajes exactos de especificacion M2): RUC, razón social y domicilio si hay RUC, whatsapp, turnos
(fin > inicio; sin solape el mismo día: "Este turno se cruza con otro del mismo día."), horario profesional dentro del
horario del consultorio, excepción fin > inicio, slot_minutes ∈ {5,10,15,20,30}, validez 7-180, plantilla con
variables permitidas, serie F### / B### / FC## / BC##, next_number no menor al último usado + 1.
Configuración tributaria (mensajes exactos de M2.T): taxpayer_type coherente con el prefijo del RUC (ruc10 => 10,
ruc20 => 20); tax_regime requerido si hay RUC; nuevo_rus rechazado si hay serie de factura activa o facturas en
borrador (cuando exista la tabla, Prompt 10) y activar serie de factura con nuevo_rus rechazado; igv_rate 0.00-30.00;
afectación 10/20/30.

TESTS: RUC 20100066603 válido y 20100066604 inválido; 10 dígitos inválido; turnos solapados; horario profesional fuera
del consultorio; plantilla con {xyz} rechazada; render de plantilla con variables; wa.me con texto con tildes y saltos de
línea codificados; SequenceService concurrente (dos transacciones) no repite; feriado del 28-jul-2026 cubre
2026-07-28 05:00 UTC a 2026-07-29 05:00 UTC; ruc10 con RUC 20100066603 rechazado y ruc20 aceptado; nuevo_rus con
F001 activa rechazado; igv_rate 35 rechazado; dentist y assistant => 403 en Configuración tributaria; guardado crea
audit_logs tax_settings.updated.

CRITERIOS DE ACEPTACIÓN:
[ ] El admin configura datos fiscales, horario L-V 09:00-13:00 y 15:00-19:00, sábado 09:00-13:00, 2 sillones.
[ ] Las plantillas muestran vista previa y se pueden restaurar.
[ ] Las series se listan con su próximo número y vista previa "B001-00000001".
[ ] Un assistant recibe 403 en cualquier pantalla de configuración.
[ ] El admin cambia régimen, IGV y series desde la pantalla, sin tocar código ni .env.
FUERA DE ALCANCE: envío de mensajes, integración SUNAT, proveedor OSE/PSE (Prompt 10).
```

---

## Prompt 3 · Catálogo de servicios y listas de precios (M3)

```text
Lee CLAUDE.md, docs/especificacion.md (M3, §4.2) y docs/modelo_datos.md (service_categories, services, price_lists,
service_prices; seeds §5).
CONTEXTO: Laravel 11 + Livewire 3; M0-M2 hechos. Permiso services.manage para editar; todos pueden consultar.
OBJETIVO: catálogo editable con precios en soles por lista (Normal + convenios).

ARCHIVOS ESPERADOS:
- Migraciones service_categories, services (incluye result_finding_code como VARCHAR(40) NULL SIN FK por ahora; la FK a
  minsa_findings se agrega en el Prompt 6B), price_lists, service_prices.
- Enums ChargeMode (per_tooth, per_service, per_unit) e IgvAffectation ('10','20','30') con label().
- app/Services/PriceResolver::for(Service $s, ?PriceList $list): ?Money — precio de la lista; si NULL o no existe,
  precio de la lista por defecto; si también NULL => null (SIN PRECIO; nunca 0.00 implícito).
- app/Services/QuantityResolver::default(Service $s, array $teeth): string — per_tooth => count(teeth) (mín. 1),
  per_service => 1, per_unit => 1 (editable).
- Livewire Settings/Services/Index: tabla agrupada por categoría, buscador por código/nombre sin acentos, selector de
  lista de precios (pastillas), edición en línea del precio (x-money) con guardado al salir del campo y toast
  "Precio actualizado", etiqueta "Sin precio" en ámbar si NULL y filtro "Solo sin precio"; vaciar el campo vuelve a
  NULL (no a 0.00); Settings/Services/Form (crear/editar);
  Settings/PriceLists (crear convenio, marcar por defecto: exactamente una).
- Seeder ServiceCatalogSeeder: categorías de modelo §2.3 y servicios con códigos estables. Precios lista "Normal":
  OPE-RS Resina simple (caries de esmalte) 120.00 per_tooth 45 min;
  OPE-RC Resina compuesta (caries de dentina) 160.00 per_tooth 60 min;
  END-GEN Endodoncia (compromiso pulpar) 550.00 per_tooth 90 min;
  RX-PER Radiografía periapical 15.00 per_unit 10 min.
  SIN PRECIO (price NULL; NO sembrar 0.00 ni ningún valor por defecto): DX-EVA Evaluación y diagnóstico, PRE-PRO Profilaxis y destartraje, PRE-SEL Sellante,
  PRE-FLU Flúor, OPE-CAMB Cambio de restauración, END-RET Retratamiento de conductos, END-PUL Pulpotomía,
  END-PEC Pulpectomía, CIR-EXO Exodoncia simple, CIR-EXO-RR Exodoncia de remanente radicular, CIR-TER Exodoncia de
  tercer molar, PRO-COR Corona, PRO-PFJ Prótesis fija (por pieza), PRO-PPR Prótesis parcial removible,
  PRO-PTO Prótesis total, ORT-EVA Evaluación de ortodoncia, ORT-CTL Control de ortodoncia, RX-PAN Radiografía
  panorámica, EST-BLA Blanqueamiento. Marca is_bookable_online en DX-EVA, PRE-PRO, ORT-EVA.
  recall_months: PRE-PRO 6 (hygiene), ORT-CTL 1 (orthodontics), END-GEN 6 (post_treatment).

VALIDACIONES (mensajes de especificacion M3): code ^[A-Z0-9-]{2,20}$ único, name 3-150, categoría, charge_mode,
duración 5-480 múltiplo de 5, precio null o 0.00-99999.99 con 2 decimales ("Ingresa un precio válido en soles
(ej. 120.00)."), igv_affectation, recall_months 1-36.

REGLAS: solo existen 4 precios conocidos; el resto se define en el catálogo. Un servicio sin precio se puede sugerir y
agregar al plan, pero no presupuestar (se aplica en el Prompt 7). 0.00 solo si el usuario lo escribe. Completa la
pestaña "Afectación por servicio" de Configuración tributaria (Prompt 2): selector 10/20/30 por servicio, cambio masivo
por categoría, auditado. Servicios con uso no se eliminan (desactivar); cambiar un precio no toca planes/presupuestos existentes
(se probará en M7); un servicio inactivo no aparece en buscadores.

TESTS: seed con los 4 precios exactos y el resto con price NULL (ninguno 0.00); vaciar un precio guarda NULL; precio 12.345 rechazado; PriceResolver con convenio, con fallback a Normal y
null; QuantityResolver por modo; exactamente una lista por defecto; búsqueda "radiografia" encuentra "Radiografía".

CRITERIOS DE ACEPTACIÓN:
[ ] La tabla muestra S/ 120.00, S/ 160.00, S/ 550.00 y S/ 15.00 y el resto como "Sin precio".
[ ] Editar un precio en línea y recargar conserva el valor con 2 decimales.
[ ] Un dentist puede ver el catálogo pero no editarlo (403 en la acción).
```

---

## Prompt 4 · Pacientes, anamnesis y archivos (M4)

```text
Lee CLAUDE.md, docs/especificacion.md (M4, §4.3, §4.4, §4.5) y docs/modelo_datos.md (patients, medical_histories,
patient_files).
CONTEXTO: Laravel 11 + Livewire 3; M0-M3 hechos.
OBJETIVO: directorio, alta, ficha con pestañas, anamnesis, archivos, archivar y fusionar; cero duplicados y errores
por campo (corrige el defecto del "422 crudo").

ARCHIVOS ESPERADOS:
- Migraciones patients, medical_histories, patient_files (todas las columnas e índices del modelo, incluido único
  (document_type, document_number); también portal_enabled, portal_last_login_at, portal_locked_until y
  guardian_email, que usará el Prompt 12B). Agrega la FK audit_logs.actor_patient_id -> patients.
- Enums IdentityDocumentType (con sunatCode()), Sex, PatientStatus, FileCategory.
- Modelo Patient: accessors fullName ("Apellido paterno Apellido materno, Nombres"), shortName, age (con
  ClinicClock::today()), isMinor, suggestedDentition (<6 child, 6-12 mixed, >=13 adult), medicalAlerts().
- app/Livewire/Forms/PatientForm.php (Form Object) con TODAS las reglas y mensajes exactos de especificacion M4:
  nombres, apellidos, documento (reglas de Prompt 2; normaliza mayúsculas/espacios), unicidad con mensaje
  "Ya existe un paciente con este documento: {nombre} (HC-000123)." y enlace, birth_date <= hoy Lima, celular
  peruano, email:rfc, apoderado obligatorio si menor de 18, datos de facturación (si RUC: número válido, razón
  social, dirección), consentimiento de datos, alergias requeridas si has_allergies.
- app/Actions/Patients/CreatePatient.php: transacción que asigna clinical_record_number con SequenceService, crea
  medical_history, registra auditoría.
- Livewire Patients/Index (búsqueda sin acentos por nombre, apellidos, DNI, HC o celular —normaliza 987 654 321 a
  +51987654321—; filtros estado, con saldo (deja scope preparado), prospectos; orden; paginado 25; botones llamar tel:
  y WhatsApp con WhatsAppLinkBuilder respetando do_not_contact/whatsapp_opt_in),
  Patients/Create (pantalla completa, 2 columnas: datos + anamnesis; botones Guardar / Guardar y abrir odontograma /
  Guardar y agendar; aviso de posible duplicado por celular + apellido mientras escribe),
  Patients/Show con pestañas Resumen, Datos, Anamnesis, Odontograma (placeholder), Planes y presupuestos
  (placeholder), Citas (placeholder), Evolución (placeholder), Pagos y comprobantes (placeholder), Archivos,
  Actividad (audit_logs del paciente).
  Franja de ALERTAS MÉDICAS (alergias, anticoagulantes, embarazo, condiciones) visible para todos los roles.
  Pestaña Anamnesis completa solo con clinical.view; edición con clinical.edit.
  Componente IHOS en Anamnesis: 6 piezas índice, placa y cálculo 0-3, score e interpretación (especificacion M4).
- Patients/Files: subida (jpg, png, webp, pdf, dcm; máx. 20 MB; categoría obligatoria; piezas opcionales), disco
  'private', miniaturas, descarga con URL firmada de 10 min, borrado lógico.
- Acciones Archive/Unarchive y MergePatients (solo patients.merge; mueve relaciones existentes; deja registro).
- Policy PatientPolicy.

UX DE ERRORES: @error bajo cada campo, aria-invalid, resumen arriba "Revisa N campos marcados" con anclas, foco al
primero; validación en vivo con wire:model.blur en documento, celular y email; botón deshabilitado mientras guarda.

TESTS (Pest + Livewire):
- Alta válida => HC-000001 + medical_history; segundo => HC-000002.
- DNI '1234567' => error en form.document_number "El DNI debe tener exactamente 8 dígitos."; assertDontSee('422').
- Teléfono 'abc' y email 'no-es-email' => dos errores en sus campos.
- DNI duplicado => mensaje con nombre y HC.
- Menor sin apoderado => error en form.guardian_name.
- Nacimiento = mañana Lima (con setTestNow a las 23:30 Lima) => error.
- Guardar y abrir odontograma redirige a route('patients.odontogram', $p).
- Búsqueda 'perez' encuentra 'Pérez'; '987654321' encuentra '+51987654321'.
- Assistant sin clinical.view no ve anamnesis completa pero ve la franja de alertas.
- Subir archivo de 21 MB rechazado con mensaje en español.

CRITERIOS DE ACEPTACIÓN:
[ ] Crear un paciente con datos inválidos nunca muestra códigos HTTP ni textos en inglés.
[ ] Un DNI duplicado ofrece ir a la ficha existente.
[ ] La ficha muestra edad correcta, HC, alertas médicas y pestañas según permisos.
FUERA DE ALCANCE: contenido de odontograma, citas, planes y pagos (solo placeholders).
```

---

## Prompt 5 · Agenda y citas con bloqueo real de solapes (M5)

```text
Lee CLAUDE.md, docs/especificacion.md (§3.3 y M5 completo, en especial M5.4) y docs/modelo_datos.md (appointments,
appointment_plan_items, estados bloqueantes).
CONTEXTO: Laravel 11 + Livewire 3; M0-M4 hechos. Zona: guardar UTC, mostrar America/Lima.
OBJETIVO: agenda Día/Semana/Mes + tablero del día + diálogo de cita, donde un cruce de horario se BLOQUEA en el
servidor (corrige el defecto de "solo advierte y guarda igual").

ARCHIVOS ESPERADOS:
- Migraciones appointments (public_code CHAR(8) único, Crockford base32 sin 0/O/1/I) y appointment_plan_items (crea la
  tabla; la FK a treatment_plan_items se agrega en el Prompt 7).
- Enums AppointmentStatus (con blocking(), label(), color(), canTransitionTo()) y AppointmentSource.
- app/Services/AvailabilityService: isWithinWorkingHours(User $dentist, CarbonImmutable $startUtc, $endUtc): ?string
  (null si OK o mensaje de error), slots(...) se implementará completo en el Prompt 12 (deja la firma y un test
  marcado todo()).
- app/Services/AppointmentBookingService con create(array $data), reschedule(Appointment, ...),
  changeResources(Appointment, ...), transition(Appointment, AppointmentStatus $to, ?string $reason):
  * DB::transaction(..., attempts: 3).
  * lockForUpdate en orden fijo: users(dentist) -> rooms(room, si hay) -> patients(patient).
  * Consulta de choque: status IN blocking() AND starts_at < :end AND ends_at > :start AND
    (dentist_id = ? OR room_id = ? OR patient_id = ?) excluyendo el propio id al reprogramar.
  * Si choca: ValidationException::withMessages con el campo y mensaje EXACTOS:
    start_time => "El Dr(a). {nombre} ya tiene una cita de {hh:mm} a {hh:mm} ({paciente}). Elige otro horario."
    room_id    => "El {sillón} está ocupado de {hh:mm} a {hh:mm}. Elige otro sillón u horario."
    patient_id => "{paciente} ya tiene una cita de {hh:mm} a {hh:mm} ese día."
    (horas en Lima). NO existe parámetro para forzar.
  * Fuera de horario / feriado: mensajes de especificacion M5.
  * Transiciones según la tabla de M5 (inválida => "No se puede pasar una cita {actual} a {nuevo}.");
    cancel_reason obligatorio; completed actualiza patients.last_visit_on con la fecha Lima de starts_at.
  * Auditoría de cada operación.
- app/Livewire/Forms/AppointmentForm.php: patient_id, dentist_id, room_id, service_id (duración por defecto),
  date (Y-m-d), start_time (H:i múltiplo de slot_minutes), duration_min (chips 15/30/45/60/90/120 o libre múltiplo
  de 5), reason, notes. Convierte con ClinicClock::fromLocal. Llama al servicio (nunca escribe fechas directamente).
- Livewire Agenda/Calendar: vistas día (columnas por profesional o por sillón, conmutable), semana y mes; navegación
  anterior/siguiente/hoy; filtros profesional/sillón; franjas fuera de horario y feriados sombreadas; línea "ahora"
  en hora Lima; clic en hueco libre abre el diálogo con fecha/hora/profesional precargados; bloque de cita con color
  del profesional, ícono de alerta médica y estado. Visibilidad por permisos (§3.3): TODA consulta de citas usa
  Appointment::scopeVisibleTo(User) (view_all => todo; solo view_own => dentist_id = user; nada => vacío) y el
  selector de profesional solo ofrece los visibles.
  Arrastrar para mover es opcional: si se implementa, llama a reschedule() y muestra el error en un aviso.
- Livewire Agenda/DayBoard: columnas Por llegar, En espera, En atención, Atendidas, No asistió/Canceladas; botones
  de transición en cada tarjeta (no depende de arrastrar); "retrasada" solo si status in (scheduled, confirmed) y
  now Lima > starts_at + 10 min (Appointment::isLate()).
- Livewire Agenda/AppointmentDialog: crear/editar/cancelar (confirm-dialog con motivo) y botón WhatsApp de
  confirmación con plantilla appointment_confirmation (x-whatsapp-button; registra contact_logs con appointment_id).
- app/Policies/AppointmentPolicy (view, create, update, cancel, transition): view_all o (view_own y dentist_id =
  user.id); escribir además exige appointments.manage. create con solo view_own y dentist_id ajeno => error en
  dentist_id "Solo puedes agendar citas en tu propia agenda.". authorize() en cada acción Livewire.
- El chequeo de cruce del servicio es GLOBAL (ignora visibilidad); si la cita en conflicto no es visible para el usuario
  actual, el mensaje omite al paciente: "El horario se cruza con otra cita del profesional. Elige otro horario."
- Pestaña Citas de la ficha del paciente: las de otros profesionales no visibles se muestran solo con fecha,
  profesional y estado.
- Agrega la FK contact_logs.appointment_id -> appointments.
- Implementa AffectedAppointmentsQuery real (Prompt 2) y la lista de citas futuras al desactivar un usuario (Prompt 1).

TESTS (Pest) — todos obligatorios:
- Solape mismo profesional (10:00-11:00 vs 10:30-11:30) => error en start_time y 0 citas nuevas.
- Solape mismo sillón con otro profesional => error en room_id.
- Solape mismo paciente con otro profesional/sillón => error en patient_id.
- Bordes 10:00-11:00 y 11:00-12:00 => permitido.
- Citas cancelled/no_show no bloquean.
- Reprogramar 15 min sobre sí misma => permitido.
- Concurrencia: abre dos conexiones PDO (DB::connection('mysql') y una segunda conexión 'mysql_concurrent'
  configurada en el test) o usa pcntl_fork si está disponible; ambas intentan el mismo hueco => exactamente 1 cita.
- Fuera del horario del profesional => mensaje con su horario.
- Feriado => mensaje con el motivo.
- 12-oct-2026 10:00 Lima se guarda 15:00:00 UTC y la vista muestra 10:00.
- isLate() falso para cita confirmada futura; verdadero para scheduled 15 min pasada.
- completed -> scheduled rechazado; cancelar sin motivo rechazado.
- Visibilidad: Dr. A (solo view_own) no ve en Calendar/DayBoard la cita del Dr. B y recibe 403 al abrirla o moverla;
  al darle view_all la ve; assistant ve ambas.
- Dr. A con solo view_own crea cita para Dr. B => error en dentist_id.
- Cruce con cita no visible => mensaje sin nombre del paciente.

CRITERIOS DE ACEPTACIÓN:
[ ] Es imposible guardar una cita que cruce a profesional, sillón o paciente, desde cualquier pantalla.
[ ] El mensaje de error dice con quién y a qué hora es el cruce y aparece bajo el campo correcto.
[ ] Las horas mostradas coinciden con las ingresadas (Lima) en día, semana, mes y tablero.
[ ] El tablero del día permite llevar una cita de Por llegar a Atendida solo con botones.
[ ] Con dos odontólogos, cada uno ve solo su agenda salvo que tenga "Ve la agenda de todos".
FUERA DE ALCANCE: disponibilidad pública (Prompt 12), ítems del plan (Prompt 7), atención clínica (Prompt 8).
```

---

## Prompt 6A · Odontograma: base visual, FDI y dentición (M6A)

```text
Lee CLAUDE.md, docs/especificacion.md (M6.0 y M6A) y docs/modelo_datos.md (odontograms, odontogram_findings).
Adjunta database/data/minsa_hallazgos.json (sección "numeracion").
CONTEXTO: Laravel 11 + Livewire 3 + Alpine; M0-M5 hechos.
OBJETIVO: lienzo SVG del odontograma conforme a la NTS 188-MINSA/DGIESP-2022 (Anexo pág. 22), sin catálogo todavía.

ARCHIVOS ESPERADOS:
- Migraciones odontograms (con active_marker y único (patient_id, active_marker), único (patient_id, version)) y
  odontogram_findings (todas las columnas; finding_code VARCHAR(40) sin FK hasta el Prompt 6B).
- Enums Dentition, OdontogramType, OdontogramStatus, FindingCondition, FindingOrigin, ToothSurface.
- app/Odontogram/Teeth.php (puro, con tests): permanentes [18..11, 21..28, 48..41, 31..38], deciduos
  [55..51, 61..65, 85..81, 71..75]; forDentition(Dentition); isValid(int); quadrant(int); arch(int) upper/lower;
  isDeciduous(int); type(int) incisor|canine|premolar|molar; rootCount(int) (1 anteriores y premolares salvo 14/24 y
  deciduos según tipo; 2 en 14, 24 y molares inferiores; 3 en molares superiores); isAnterior(int);
  neighbors(int) (misma arcada, cruza línea media 11|21, 31|41); mesialSide(int) left|right (M mira a la línea media).
  surfaceLabel(int $tooth, ToothSurface $s): 'L' se muestra 'P' en superiores; 'O' se muestra 'I' en anteriores.
- app/Odontogram/Layout.php: coordenadas de cada pieza en un viewBox fijo (p. ej. 0 0 1600 760) para las tres
  denticiones; Mixta en el orden del Anexo: recuadros + 18-28; recuadros + 55-65; 85-75 + recuadros; 48-38 + recuadros.
- app/Odontogram/SvgRenderer.php: render(Odontogram $o, array $findings, array $opts = []): string. Por ahora dibuja
  base: recuadro de siglas (arriba en superiores, abajo en inferiores), número, raíces, corona oclusal con 5 zonas
  (polígonos con data-tooth y data-surface), línea media y rótulos. Gráfico base en negro/gris (#111827/#9CA3AF).
  Este MISMO renderer se usará en pantalla y PDF.
- app/Services/OdontogramService: activeFor(Patient): Odontogram (crea v1 type initial si no existe, dentición
  sugerida por edad), setDentition(Odontogram, Dentition) (no borra hallazgos).
- Livewire Odontogram/Editor (ruta patients/{patient}/odontogram): cabecera con paciente, edad y alertas médicas;
  selector de dentición (Permanente / Decidua / Mixta); lienzo (SVG del renderer) envuelto en componente Alpine
  x-data="odontogram()" (resources/js/odontogram/index.js) que gestiona hover/selección de pieza y cara con
  Pointer Events, zoom y paneo con dos dedos, áreas táctiles >= 32 px con zoom; pie con Especificaciones (NTS 5.14)
  y Observaciones (NTS 5.15) guardadas con wire:model.blur, fecha (Lima) y profesional.
  Accesibilidad: cada zona con role="button", tabindex, aria-label "Pieza 16, cara oclusal"; navegación con flechas.
- Permisos: ver con clinical.view; editar con odontogram.edit.

TESTS:
- TeethTest: 32/20/52 piezas; orden exacto del Anexo; en la vista del observador mesialSide(11) = 'right' y
  mesialSide(21) = 'left' (la M de 11 mira a 21 y viceversa; idem 41/31 y 51/61); rootCount(16)=3, rootCount(36)=2,
  rootCount(14)=2, rootCount(13)=1.
- RendererTest: el SVG contiene 32 grupos data-tooth en adult, 52 en mixed; cada pieza tiene 5 data-surface; solo
  colores permitidos en la base.
- Livewire: cambiar adult -> child -> adult conserva hallazgos (inserta 2 hallazgos de prueba directamente).
- Un solo odontograma active por paciente (segundo insert active falla por índice único).

CRITERIOS DE ACEPTACIÓN:
[ ] Se ven 32, 20 o 52 piezas en el orden de la norma; el número y el recuadro quedan donde indica el Anexo.
[ ] Tocar 16-O en tablet resalta exactamente esa cara; en anteriores la cara central se rotula I y en superiores la
    lingual se rotula P.
[ ] El SVG escala sin perder nitidez de 360 px a 1600 px.
FUERA DE ALCANCE: catálogo, símbolos, modos de marcado, reglas (Prompts 6B-6D).
```

---

## Prompt 6B · Catálogo MINSA como datos y símbolos (M6B)

```text
Lee CLAUDE.md, docs/especificacion.md (M6B) y docs/modelo_datos.md (minsa_findings, finding_service_rules).
Adjunta database/data/minsa_hallazgos.json COMPLETO (38 hallazgos 6.1.1-6.1.38 con id, numeral, nombre, sigla[],
tipo_marcado, color_regla, ubicacion, dibujo, notas, pagina).
CONTEXTO: Laravel 11 + Livewire 3 + Alpine; Prompt 6A hecho.
OBJETIVO: catálogo de hallazgos de la NTS cargado desde el JSON y un símbolo SVG por hallazgo, en azul y rojo.

ARCHIVOS ESPERADOS:
- Migraciones minsa_findings y finding_service_rules; agregar FK odontogram_findings.finding_code ->
  minsa_findings.code y services.result_finding_code -> minsa_findings.code.
- MinsaFindingsSeeder: lee el JSON y hace upsert por code (id del JSON): numeral, name (nombre), abbreviations (sigla),
  marking_type (tipo_marcado), color_rule (color_regla), location (ubicacion), drawing (dibujo), notes, page (pagina),
  requires_variant según la tabla de especificacion M6B, is_custom=false, sort_order por numeral.
  Agrega el extra propio: code 'extraccion_indicada', name 'Extracción indicada', abbreviations ['EX'],
  marking_type 'pieza_grafico+recuadro', color_rule 'siempre_rojo', is_custom = true, notes 'Convención de la clínica;
  no es hallazgo de la NTS (5.8).'
- FindingServiceRulesSeeder con el mapeo de modelo_datos §2.6 (usa los códigos de servicio del Prompt 3).
- app/Odontogram/FindingColor::for(MinsaFinding, FindingCondition): '#1C4FD1'|'#C0271F' (siempre_azul => azul;
  siempre_rojo => rojo; azul_bueno_rojo_malo => según condición). FindingColor::normalizeCondition() fuerza 'bad' en
  siempre_rojo y 'good' en siempre_azul.
- Un parcial Blade por símbolo en resources/views/odontogram/symbols/{code}.blade.php que recibe $finding, $geom
  (coordenadas de Layout) y $color. Implementa los 39 (38 + extra) según la columna 'dibujo' del JSON y el resumen de
  especificacion M6B (aparato fijo con cuadrados con cruz en extremos + línea; removible zig-zag; corona cuadrado que
  bordea la corona; corona temporal cuadrado rojo; diastema ")("; edéntulo línea horizontal; espigo-muñón línea en
  raíz + cuadrado; fractura línea; fusión dos círculos sobre los números; geminación círculo en número; giroversión
  flecha curva con sentido; ausente aspa; clavija triángulo; erupción flecha zig-zag; extruida/intruida flecha
  vertical fuera de la pieza; supernumeraria círculo con S entre ápices; pulpotomía pulpa coronal pintada; prótesis
  fija línea + verticales en pilares; completa dos líneas paralelas en la arcada; removible dos líneas sobre piezas
  reemplazadas; conductos línea vertical en raíz; sellante trazo por fisuras; desgaste trazo; caries y restauración
  caras pintadas; restauración temporal solo contorno; transposición dos flechas curvas cruzadas; extracción
  indicada aspa roja). Las siglas van en el recuadro de la pieza, concatenadas si hay varias (NTS 5.16), cada una
  en su color.
- SvgRenderer ahora dibuja los hallazgos vigentes (voided_at null) por capas: caras -> símbolos de pieza -> entre
  piezas/rango/arcada -> trazos de lápiz -> recuadro de siglas.
- Livewire Odontogram/CatalogPanel: buscador (atajo "/", sin acentos, por nombre y sigla: "cd" encuentra Lesión de
  caries con CD), Recientes (8, users.preferences), Más usados (top 8 últimos 90 días), lista A-Z con índice, submenú
  de variantes (corona tipo, ausente causa, movilidad grado, restauración material, conductos TC/PC, posición,
  DDE, giroversión sentido), selector Buen estado / Mal estado habilitado solo para azul_bueno_rojo_malo.
- Livewire Odontogram/SymbolGuide: leyenda generada desde la BD con numeral, página y símbolo azul/rojo; extras con
  etiqueta "Convención de la clínica".

TESTS:
- Seed: 38 filas is_custom=false con numerales 6.1.1..6.1.38 + 1 propio; re-ejecutar el seeder no duplica.
- FindingColor para los tres color_rule.
- Snapshot SVG de cada símbolo en azul y en rojo (pest-plugin-snapshot o comparar archivo en tests/Snapshots).
- Lint de colores: parsear el SVG renderizado con todos los símbolos y afirmar que todo stroke/fill de hallazgos es
  #1C4FD1 o #C0271F (QA-13).
- Búsqueda "cd" y "caries" encuentran lesion_caries; "corona" muestra variantes CM, CF, CMC, CV, CLM.

CRITERIOS DE ACEPTACIÓN:
[ ] La guía de símbolos lista 38 numerales con su página + 1 extra propio claramente marcado (QA-12).
[ ] Ningún símbolo usa colores distintos del azul y rojo definidos.
FUERA DE ALCANCE: crear hallazgos desde la UI (Prompt 6C), reglas automáticas (6D).
```

---

## Prompt 6C · Odontograma: modos de marcado (M6C)

```text
Lee CLAUDE.md, docs/especificacion.md (M6C) y docs/modelo_datos.md (odontogram_findings).
CONTEXTO: Laravel 11 + Livewire 3 + Alpine; Prompts 6A y 6B hechos.
OBJETIVO: marcar hallazgos rápido en tablet/celular con modos Por pieza, Por caras, Entre dos piezas/Rango, Arcada y
Lápiz, sin arrastrar y soltar, con un solo toque para crear y con Deshacer/Rehacer antes de guardar.

ARCHIVOS ESPERADOS:
- resources/js/odontogram/store.js (Alpine.store('odonto')): mode (tooth|surface|between|arch|pencil|erase),
  activeFinding {code, condition, abbreviation, variant}, selection, pendingCommands[], undoStack, redoStack (50).
  Atajos: P pieza, Z caras, E entre piezas, L lápiz, Esc cancelar, Ctrl+Z / Ctrl+Shift+Z, "/" buscar.
- resources/js/odontogram/gestures.js: Pointer Events; creación en pointerup con antirrebote 300 ms (nunca doble clic);
  modo entre piezas: primer toque marca A (resaltado), segundo toque marca B y crea el comando (2 toques en total);
  modo caras: toques alternan caras de la misma pieza; "Listo" o tocar otra pieza confirma; Esc cancela.
- resources/js/odontogram/pencil.js: trazo libre rojo o azul con presión, rechazo de palma (ignora pointerType touch
  con width > 30 si hay stylus activo), suavizado; coordenadas en el viewBox; al soltar calcula la pieza con mayor
  intersección del trazo con su caja; si hay empate o < 60 %, muestra selector "¿A qué pieza corresponde?" con
  candidatas + grilla FDI completa; luego pide hallazgo o "Solo dibujo". Un trazo NUNCA queda sin pieza.
- Comandos: {op:'add', finding:{finding_code, tooth, tooth_to, teeth, arch, surfaces, condition, abbreviation,
  variant, stroke, origin}} y {op:'remove', tempId} (solo para no guardados). Vista previa inmediata en el cliente.
- Botón "Guardar odontograma" => $wire.applyBatch(commands). app/Services/OdontogramService::applyBatch(Odontogram,
  array $commands, User): transacción; valida cada comando (pieza válida en la dentición, caras válidas, variante
  requerida, arcada correcta, mismo arco en entre_piezas, diastema solo vecinas incluido 11|21, transposición no
  adyacente misma arcada permitida con aviso, no caries/restauración sobre pieza ausente); normaliza condition con
  FindingColor; inserta; audita. Devuelve SVG nuevo + errores por comando con los mensajes de especificacion M6C.
- Anular hallazgo guardado (permiso odontogram.void_finding): tocar símbolo en modo borrar => si está guardado abre
  confirm-dialog con motivo obligatorio (mín. 5) y setea voided_at/voided_by/void_reason; nunca DELETE.
- Data-testid: pieza-{n}, cara-{n}-{S}, simbolo-{id}, btn-guardar-odontograma.

TESTS:
- Feature: applyBatch crea 1 transposición 36->37 (tooth=36, tooth_to=37) (QA-04) y 38->36 con aviso; aparato
  fijo 13-23 crea exactamente 1 hallazgo con teeth [13..23 de la arcada] (QA-05); diastema 11|21 válido y 11|23
  rechazado; caries sin caras rechazada; corona sin tipo rechazada; caries sobre ausente rechazada; anular sin motivo
  rechazado; anulado no aparece en el SVG vigente pero sí en el historial (QA-15).
- Unit JS (Vitest opcional) o e2e: asignación de trazo a pieza.
- E2E (Dusk o Playwright, escritorio y tablet 820x1180 táctil): QA-01 trazo rojo sobre 28 + caries => hallazgo con
  tooth 28; QA-04 transposición con 2 toques; QA-05 aparato fijo con 2 toques y sin doble clic; deshacer revierte cada
  caso antes de guardar.

CRITERIOS DE ACEPTACIÓN:
[ ] Ningún hallazgo requiere doble clic ni arrastrar.
[ ] Todo trazo de lápiz queda asociado a una pieza.
[ ] Tras guardar, los hallazgos solo se anulan con motivo y quedan en el historial.
FUERA DE ALCANCE: reglas automáticas y versiones (6D), presupuesto (7).
```

---

## Prompt 6D · Odontograma: reglas automáticas, sugerencias y versiones (M6D)

```text
Lee CLAUDE.md, docs/especificacion.md (M6D) y docs/modelo_datos.md (odontograms, odontogram_findings,
finding_service_rules).
CONTEXTO: Laravel 11 + Livewire 3; Prompts 6A-6C hechos.
OBJETIVO: reglas del odontólogo y de la norma aplicadas en el servidor, sugerencias para el plan y versiones del
odontograma (NTS 5.6, 5.10-5.11).

ARCHIVOS ESPERADOS:
- app/Odontogram/RuleEngine.php (funciones puras, 100 % cobertura) invocado por applyBatch después de validar:
  1. cariesBySurfaces: lesion_caries por caras sin sigla manual => 1 cara CE, >= 2 caras de la misma pieza CD;
     al sumar o anular caras se crea el registro nuevo y se anula el anterior con void_reason
     "Reclasificación automática por número de caras" y auto_rule 'caries_by_surfaces'. MB y CDP manuales nunca se
     modifican. Siempre condition bad.
  2. strictColor: condition normalizada por color_rule (tratamiento_conductos bad => rojo).
  3. rrFullCrown: remanente_radicular => sigla RR + las 5 caras de la corona en rojo (auto_rule 'rr_full_crown'),
     también en deciduos.
  4. missingToothLocksSurfaces; edentulousArch aplica a toda la arcada; mobility exige grado M1-M3.
  5. crownWithCaries => requiere confirmación (devuelve 'needs_confirmation' con mensaje
     "La pieza {n} tiene corona. ¿Registrar caries de todos modos?"; el cliente reenvía con confirm=true).
- app/Odontogram/SuggestionBuilder::for(Odontogram): Collection de {service_id, finding_code, abbreviation,
  teeth[], quantity, finding_ids[], unit_price (PriceResolver con la lista del paciente; null = sin precio), has_price bool} desde
  hallazgos condition=bad, voided_at null, resolved_at null, usando finding_service_rules; agrupa por servicio +
  sigla (CD en 16, 26, 36 => una sugerencia teeth [16,26,36], quantity 3). Incluye hallazgos de lápiz.
- app/Odontogram/ResultFindingProposer::for(PerformedProcedure): propuesta del hallazgo azul resultante según
  services.result_finding_code/result_abbreviation (se usará en el Prompt 8); y resolve(findings, procedure) que setea
  resolved_at y resolved_by_procedure_id.
- Versiones en OdontogramService: close(Odontogram, User, OdontogramType $nextType) => status closed,
  active_marker null, closed_at; crea version+1 active copiando como registros nuevos los hallazgos vigentes no
  resueltos y los resultados azules; tipo final si el plan asociado está completed, si no evolution.
- Livewire Odontogram/History: selector de versión y fecha; odontograma solo lectura (mismo renderer) + lista de
  cambios del día (altas, anulaciones con motivo, resoluciones).
- Bloque "Sugerencias (N)" bajo el odontograma (componente reutilizable que el Prompt 7 conectará al plan).

TESTS (Unit + Feature):
- QA-08: 16-O => CE (sugerencia OPE-RS S/ 120.00); agregar 16-M => CD (OPE-RC S/ 160.00) y el CE anterior anulado con
  motivo automático; anular M => vuelve a CE; MB y CDP no cambian solos.
- QA-07: tratamiento_conductos bad en 36 => color #C0271F en línea y sigla.
- QA-06: RR en 46 => sigla RR roja + 5 caras rojas; en 85 también.
- QA-09: extraccion_indicada en 18 => aspa y EX rojas + sugerencia CIR-EXO (has_price false y etiqueta "Sin precio").
- QA-10 (sugerencias): CD en 16, 26 y 36 => 1 sugerencia teeth [16,26,36], quantity 3, subtotal S/ 480.00.
- QA-01: hallazgo de lápiz en 28 aparece en sugerencias con pieza 28.
- Corona + caries pide confirmación.
- close() deja 1 solo activo, versión 2 con hallazgos copiados; la versión 1 es solo lectura (intentar applyBatch =>
  DomainRuleException "Este odontograma está cerrado.").
- QA-16 índice único de activo.

CRITERIOS DE ACEPTACIÓN:
[ ] El odontólogo ve CE/CD cambiar solo al agregar o quitar caras, y endodoncia en mal estado sale roja.
[ ] Las sugerencias muestran precio en S/ o "Sin precio".
[ ] Puede cerrar el odontograma y ver el anterior en solo lectura con su historial.
FUERA DE ALCANCE: plan y presupuesto (Prompt 7).
```

---

## Prompt 7 · Plan de tratamiento y presupuesto (M7)

```text
Lee CLAUDE.md, docs/especificacion.md (M7, §4.2) y docs/modelo_datos.md (treatment_plans, treatment_plan_items,
quotes, quote_items).
CONTEXTO: Laravel 11 + Livewire 3; M0-M6 hechos (SuggestionBuilder disponible).
OBJETIVO: del odontograma al presupuesto en S/ con cantidades × precio correctos, PDF con odontograma opcional,
versiones y aceptación con firma.

ARCHIVOS ESPERADOS:
- Migraciones treatment_plans, treatment_plan_items, quotes (único (number, version)), quote_items; agrega FK de
  appointment_plan_items.treatment_plan_item_id y FK contact_logs.quote_id -> quotes.
- Enums TreatmentPlanStatus, PlanItemStatus, QuoteStatus, DiscountType.
- app/Services/QuoteCalculator (puro, BigDecimal): lineSubtotal = round(qty × unit_price, 2); subtotal = Σ;
  discount_total (percent: round(subtotal × v / 100, 2); amount: v); prorrateo por línea proporcional a
  line_subtotal con residuo asignado a la línea de mayor importe; total = subtotal − discount (>= 0); líneas con
  unit_price NULL no suman y el resultado indica missing_price_count (UI: "Total parcial · faltan precios de N
  servicios");
  igv por línea según §4.2 (para mostrar desglose informativo).
- app/Services/TreatmentPlanService: createFromOdontogram(Patient, data), addSuggestion(s), addSuggestionsAll,
  addManualItem(service_id, teeth[], surfaces, quantity, unit_price?) — sin precio en catálogo => unit_price y subtotal
  NULL, price_source catalog; precio escrito con prices.override => price_source override; teeth guarda los NÚMEROS FDI recibidos,
  nunca índices; group(items)/ungroup(item); reorder; cancelItem(motivo); recalcula subtotales en servidor.
- app/Services/QuoteService: generate(TreatmentPlan) (copia ítems pending, precios vigentes por PriceResolver,
  valid_from = ClinicClock::today(), valid_until = + quote_validity_days, numera PR-AAAA-NNNN con SequenceService,
  version 1 o siguiente; marca la versión anterior draft/sent como superseded; plan -> proposed); bloquea si alguna
  línea queda sin precio (unit_price NULL y el catálogo sigue sin precio) con un error por servicio: "Falta definir el
  precio de {servicio}. Defínelo en el catálogo o fija un precio para esta línea." Al generar, las líneas
  price_source catalog toman el precio vigente; las override conservan el suyo.
  updateDiscount; markSent; accept(data) (nombre, documento, relación; apoderado obligatorio si menor; firma PNG
  opcional desde canvas; genera PDF firmado y SHA-256; plan -> accepted; líneas bloqueadas); reject(motivo);
  expireDue() (job diario 00:05 America/Lima: valid_until < ClinicClock::today()).
- app/Pdf/QuotePdf: spatie/laravel-pdf con vista resources/views/pdf/quote.blade.php: datos del consultorio, paciente
  (HC, documento), número y versión, fechas con fmt_date (las MISMAS que la pantalla), tabla (# · descripción ·
  piezas/caras · cant. · P. unit. · subtotal), descuento, total, notas, validez, odontograma opcional (SvgRenderer +
  especificaciones) si include_odontogram_in_pdf, bloques de firma, marca de agua BORRADOR si draft.
  Descarga con nombre "presupuesto-PR-2026-0001-v1.pdf" (sin caracteres extra).
- Livewire Plans/Editor (debajo del odontograma y en ruta propia): Sugerencias (N) con Agregar / Agregar todas,
  tabla de líneas (piezas, hallazgo, servicio, cantidad con stepper, precio unitario editable solo con
  prices.override, subtotal, fase, estado; línea sin precio con etiqueta "Sin precio", acción "Definir precio" que abre
  el precio del catálogo si el usuario tiene services.manage, y "Fijar precio para esta línea" con prices.override), botón "Agregar procedimiento" con buscador de servicio + SELECTOR DE PIEZAS
  en grilla FDI de la dentición activa (18-28 / 48-38 y 55-65 / 85-75, multiselección) + "Boca completa";
  totales EN VIVO al cambiar cantidad/precio/descuento (corrige que el total solo se actualizaba al guardar).
- Livewire Quotes/Show: cabecera, líneas, totales, cobrado y saldo (desde payment_allocations cuando exista),
  casilla "Incluir odontograma en el PDF", acciones según estado con confirm-dialog; Quotes/AcceptDialog con canvas de
  firma (Alpine, Pointer Events).
- Livewire Plans/Index: pestañas En elaboración, Presentados sin respuesta, Aceptados sin cita, En tratamiento,
  Terminados, No aceptados/vencidos; búsqueda por paciente o número; días en el estado actual.

VALIDACIONES: mensajes exactos de especificacion M7 (título, profesional, servicio, piezas válidas, cantidad >= 1,
precio válido, permiso de precio, descuento <= subtotal, tope de descuento del asistente, validez, aceptación).

TESTS:
- QA-10: CD en 16, 26, 36 + agregar sugerencia => 1 línea teeth [16,26,36], cantidad 3, S/ 480.00.
- QA-03: RX-PER cantidad 3 => S/ 45.00; cantidad 2 => S/ 30.00.
- QA-02: agregar procedimiento con piezas 48, 18, 38, 55, 85 guarda exactamente esos números.
- Descuento 10 % sobre S/ 120.00 => S/ 12.00 y total S/ 108.00; absoluto 150 sobre 120 => error.
- Prorrateo: 3 líneas de S/ 33.33 con descuento S/ 10.00 => Σ descuentos = 10.00 exacto.
- Cambiar precio del catálogo después de generar no altera el presupuesto.
- Nueva versión deja la anterior superseded; accepted inmutable (editar => DomainRuleException).
- Menor sin apoderado => error en accepted_relationship.
- expireDue con setTestNow a las 23:59 Lima del último día no vence; a las 00:05 del día siguiente sí.
- PDF: el texto contiene la misma fecha que la vista (setTestNow 23:30 Lima) — D1; QA-11 con/sin odontograma;
  Content-Disposition con "presupuesto-PR-2026-0001-v1.pdf".
- Assistant no puede cambiar precio unitario (403).
- Exodoncia sin precio => línea "Sin precio", total parcial con missing_price_count 1; generate() => error con el nombre
  del servicio; definir 80.00 en catálogo => generate() ok con 80.00; con prices.override fijar 90.00 en la línea =>
  presupuesto con 90.00 y el catálogo sigue NULL.

CRITERIOS DE ACEPTACIÓN:
[ ] Del odontograma al PDF del presupuesto en menos de 2 minutos con las sugerencias.
[ ] Cantidad × precio y totales siempre correctos y recalculados en servidor.
[ ] Las fechas del PDF coinciden con la pantalla.
FUERA DE ALCANCE: cobros (Prompt 9), comprobantes (Prompt 10).
```

---

## Prompt 8 · Atención clínica: evolución y procedimientos realizados (M8)

```text
Lee CLAUDE.md, docs/especificacion.md (M8) y docs/modelo_datos.md (clinical_notes, performed_procedures,
odontogram_findings.resolved_*, recalls).
CONTEXTO: Laravel 11 + Livewire 3; M0-M7 hechos.
OBJETIVO: registrar cada atención y cerrar el ciclo hallazgo -> plan -> realizado -> odontograma -> recall.

ARCHIVOS ESPERADOS:
- Migraciones clinical_notes, performed_procedures y recalls (la tabla de recalls se crea aquí con due_month como
  columna generada STORED: DATE_FORMAT(due_on, '%Y-%m'); la UI de seguimiento es del Prompt 11). Agrega FK contact_logs.recall_id -> recalls.
- Enums RecallReason, RecallStatus.
- app/Services/RecallScheduler: dueDate(CarbonImmutable $baseLocalDate, int $months): CarbonImmutable =
  $base->startOfDay()->addMonthsNoOverflow($months); scheduleFor(PerformedProcedure) crea/actualiza el recall
  (uno abierto por paciente y motivo; si el nuevo due_on es posterior, actualiza); ensureDefaultControl(Patient,
  CarbonImmutable $visitDate).
- app/Services/ClinicalVisitService: startFromAppointment(Appointment) (cita -> in_chair si estaba waiting);
  performItem(TreatmentPlanItem, data) => performed_procedures (performed_on = ClinicClock::today() o la fecha
  elegida; performed_at UTC), ítem done, plan in_progress/completed, ResultFindingProposer (Prompt 6D) devuelve
  propuesta de hallazgo azul para confirmar; performUnplanned(service, teeth, ...); finish(Appointment, note) =>
  nota obligatoria, cita completed, last_visit_on, RecallScheduler (servicio con recall_months o control por
  defecto clinics.default_recall_months); voidProcedure(motivo) (admin o autor dentro de 24 h).
- Notas: editables por el autor 24 h; luego o al firmar, bloqueadas y solo adenda (addendum_of_id). Plantillas de
  texto propias (control, resina, endodoncia sesión N, exodoncia, profilaxis) en config/clinical_note_templates.php.
- Livewire Visits/Attend (ruta appointments/{appointment}/attend): alertas médicas arriba, ítems del plan asignados a
  la cita con checkbox "realizado" (piezas/caras/cantidad), agregar procedimiento no planificado (selector FDI),
  propuesta de hallazgos resultantes (aceptar/editar/descartar => se aplican vía OdontogramService::applyBatch),
  nota de evolución, próximo control sugerido (fecha calculada visible), botón WhatsApp indicaciones post_care,
  "Terminar atención".
- Pestaña Evolución en la ficha: línea de tiempo de notas y procedimientos (con anulados tachados y motivo).

VALIDACIONES: mensajes de especificacion M8 (nota 5-10000, procedimiento, piezas si per_tooth, performed_on <= hoy y
>= hoy-7 salvo admin, motivo de anulación).

TESTS:
- performItem marca done y cambia el plan a in_progress; último ítem => completed.
- Resina (OPE-RS con result R) en 16-O propone restauracion_definitiva R azul en 16-O y la caries pasa a resolved.
- END-GEN con recall_months 6 realizado el 2026-08-31 => recall due_on 2027-02-28, due_month '2027-02'.
- dueDate: 2028-01-31 +1 => 2028-02-29; 2028-02-29 +12 => 2029-02-28; 2026-10-15 +6 => 2027-04-15.
- Procedimiento registrado con setTestNow('2026-11-01 03:30:00 UTC') (22:30 Lima del 31-oct) => performed_on
  2026-10-31 y recall basado en esa fecha (D4).
- finish sin nota => error en note.body.
- Nota de otro autor no editable; nota con 25 h solo adenda.

CRITERIOS DE ACEPTACIÓN:
[ ] Terminar una atención deja: cita atendida, ítems realizados, odontograma actualizado en azul y control programado.
[ ] Las fechas de recall nunca saltan de mes por la zona horaria ni desbordan a marzo.
```

---

## Prompt 9 · Caja y cobros (M9)

```text
Lee CLAUDE.md, docs/especificacion.md (M9) y docs/modelo_datos.md (payments, payment_allocations, cash_sessions).
CONTEXTO: Laravel 11 + Livewire 3; M0-M8 hechos.
OBJETIVO: cobrar con efectivo, tarjeta, transferencia, Yape o Plin; imputar a presupuestos/comprobantes; saldo a favor
correcto; cierre de caja diario.

ARCHIVOS ESPERADOS:
- Migraciones cash_sessions (open_marker único), payments, payment_allocations (FK sales_document_id nullable; la FK
  real a sales_documents se agrega en el Prompt 10).
- Enums PaymentMethod (con color(): cash #0891B2, yape #7B2CBF, plin #14B8A6, transfer #C27803, card #3B5BDB,
  other #94A3B8), PaymentStatus, CashSessionStatus.
- app/Services/PaymentService: register(data, allocations[]) en transacción: numera RC-AAAA-NNNNNN, exige caja
  abierta si cash, valida Σ asignaciones <= amount y cada una <= saldo del destino (lockForUpdate del presupuesto),
  actualiza quotes.paid_total; suggestAllocations(Patient, amount) (saldo más antiguo primero);
  allocateCredit(Patient, quote, amount) para aplicar saldo a favor después; void(Payment, motivo) (solo
  payments.void; si alguna asignación apunta a comprobante emitido => DomainRuleException "Primero emite una nota
  de crédito del comprobante {n}.").
- app/Services/PatientBalance: owed(Patient) = Σ total de quotes accepted − Σ asignaciones a esos quotes;
  credit(Patient) = Σ pagos valid − Σ asignaciones. (Un cobro asignado NUNCA cuenta como saldo a favor.)
- app/Services/CashSessionService: open(amount), close(counted, notes) => expected_cash = apertura + Σ cash de la
  sesión; difference; totals_by_method; una sola abierta.
- Livewire Cash/Index (KPIs por cobrar, cobrado hoy y mes en Lima, pacientes con saldo; tabla: paciente,
  tratamientos, aceptado, descuento, pagado, saldo en rojo, último pago hace N días; acciones Estado de cuenta,
  Registrar cobro, WhatsApp recordatorio de saldo con plantilla payment_reminder), Cash/PaymentDialog (monto con
  atajos Total / 50 % / otro, método en chips, número de operación obligatorio en yape/plin/transfer/card, fecha,
  asignaciones sugeridas editables, texto dinámico "Quedará un saldo pendiente de S/ X" o "Quedará S/ X como saldo
  a favor"), Cash/Session (abrir/cerrar), Patients/Statement (movimientos + PDF), Payments/Index (filtros).
- Recibo interno PDF RC-… con pie "Recibo interno: no es comprobante de pago SUNAT".

VALIDACIONES: mensajes exactos de especificacion M9.

TESTS:
- Cobro S/ 50.00 asignado a presupuesto S/ 108.00 => owed 58.00 y credit 0.00 (D5).
- Cobro S/ 200.00 asignando 108.00 => credit 92.00; luego allocateCredit a otro presupuesto.
- Asignación > saldo rechazada; Yape sin operación rechazado; efectivo sin caja abierta rechazado.
- Dos cajas abiertas => índice único falla / mensaje.
- void restaura saldos y audita.
- Cierre: apertura 100 + cash 250 => esperado 350; contado 340 => diferencia −10.00.
- Cobro a las 23:30 Lima del 31-oct cuenta en "cobrado de octubre".

CRITERIOS DE ACEPTACIÓN:
[ ] Ficha, caja y reportes muestran el mismo saldo para el mismo paciente.
[ ] El cierre de caja cuadra por método de pago.
```

---

## Prompt 10 · Comprobantes electrónicos SUNAT y proveedor OSE/PSE intercambiable (M10)

```text
Lee CLAUDE.md, docs/especificacion.md (M10, M10.P, M2.T, §4.2, §4.3) y docs/modelo_datos.md (document_series,
sales_documents, sales_document_items, electronic_submissions, integration_settings).
CONTEXTO: Laravel 11 + Livewire 3; M0-M9 hechos. NO hay integración real con un OSE/PSE: se deja la interfaz, la
pantalla de proveedor y el driver de prueba 'fake' (por defecto).
OBJETIVO: boletas, facturas y notas de crédito con series, correlativos sin huecos, IGV correcto, estados y PDF en
modo prueba, listos para conectar un proveedor después.

ARCHIVOS ESPERADOS:
- Migraciones sales_documents (único (series, number), full_number generado; einvoicing_driver,
  einvoicing_environment), sales_document_items, electronic_submissions (integration_setting_id, provider,
  environment), integration_settings (credentials TEXT con cast encrypted:array, active_marker con único
  (kind, active_marker)); FK payment_allocations.sales_document_id.
- Enums IntegrationKind (einvoicing, whatsapp_messaging) e IntegrationEnvironment (test, production).
- Enums SalesDocumentType ('01','03','07'), SalesDocumentStatus, SunatStatus, CreditNoteReason.
- app/Contracts/ElectronicInvoicingGateway: send(SalesDocument): GatewayResult; status(SalesDocument): GatewayResult;
  void(SalesDocument, string $reason): GatewayResult; credentialFields(): array; testConnection(IntegrationSetting):
  GatewayResult. DTO app/Einvoicing/GatewayResult (status SunatStatus, code,
  message, hash, xmlPath, cdrPath, externalId, transient bool).
- app/Einvoicing/FakeElectronicInvoicingGateway (driver 'fake', por defecto): no envía; settings.simulate none =>
  not_sent; accepted/rejected/error => simula esa respuesta con mensaje "Simulado por el driver de prueba"; registra
  electronic_submissions con provider 'fake'. credentialFields() vacío; testConnection() siempre ok.
- config/einvoicing.php: 'drivers' => ['fake' => FakeElectronicInvoicingGateway::class] (+ stubs comentados
  'nubefact' NubefactGateway y 'generic_ubl_ose' GenericUblOseGateway, sin implementar). NO hay variable .env de driver.
- app/Einvoicing/EinvoicingGatewayFactory::active(): lee integration_settings activo kind einvoicing y resuelve la
  clase del registro; sin fila activa => fake. Binding del contrato en AppServiceProvider vía la factory.
- app/Integrations/IntegrationSettingsService: save (credenciales en blanco al editar = conservar las anteriores),
  test (guarda last_tested_at/ok/message), activate (en transacción: desactiva el anterior del mismo kind; production
  exige last_test_ok dentro de 24 h y confirmación escrita "ACTIVAR PRODUCCIÓN"), auditoría SIN credenciales.
- Livewire Settings/Integrations (integrations.manage) con pestañas "Facturación electrónica" (kind einvoicing) y
  "WhatsApp para códigos" (kind whatsapp_messaging: drivers assisted por defecto, whatsapp_cloud, fake; se usa en el
  Prompt 12B): lista, formulario dinámico según credentialFields(), credenciales enmascaradas (••••1234), Probar
  conexión, Activar. Certificados .pfx cifrados en disco privado.
- IntegrationSettingsSeeder: einvoicing fake test activo; whatsapp_messaging assisted activo.
- app/Jobs/SendToElectronicGatewayJob (backoff [60, 300, 900, 3600], reintenta solo si transient).
- app/Services/SalesDocumentCalculator (BigDecimal, §4.2): por línea line_total, line_value, igv_amount según
  afectación 10/20/30 e igv_rate; totales taxable/exempt/unaffected/igv/total; prorrateo de descuento global.
- app/Actions/SalesDocuments: CreateDraftFromQuote, CreateDraftFromPayment, CreateManualDraft (snapshot de
  customer_* desde los datos de facturación del paciente; si billing es RUC sugiere factura, si no boleta;
  customer_name nunca vacío: "CLIENTES VARIOS" solo en boleta <= S/ 700 sin documento; con tax_regime nuevo_rus no
  se crean facturas; ítems con snapshot de igv_rate e igv_affectation vigentes), IssueSalesDocument (exige RUC y
  régimen configurados; transacción + lockForUpdate de document_series, number = next_number, next_number++, issue_date =
  ClinicClock::today(), issued_at, AmountInWords, status issued, sunat_status not_sent, snapshot einvoicing_driver/einvoicing_environment, auditoría; después del
  commit encola el job), IssueCreditNote (relacionada, motivo y descripción, total <= saldo no acreditado; si cubre
  el total el original pasa a voided), DeleteDraft (solo draft, sin número).
- Validaciones con mensajes exactos de especificacion M10: factura con RUC válido + razón social + dirección; boleta
  > S/ 700.00 exige documento; serie activa del tipo; NC con documento relacionado del mismo cliente.
- PDF resources/views/pdf/sales-document.blade.php: emisor (RUC, razón social, dirección), tipo y número, fecha,
  cliente, ítems, op. gravadas/exoneradas/inafectas, IGV 18 %, total, importe en letras, forma de pago y leyenda
  visible "Comprobante en modo de prueba – no enviado a SUNAT" si einvoicing_driver = fake o einvoicing_environment =
  test. La tasa de IGV impresa es la del snapshot de los ítems.
- Livewire SalesDocuments/Index (filtros tipo, serie, estado, estado SUNAT, fechas Lima; totales), /Create (desde
  presupuesto o cobro o manual), /Show (vista tipo representación impresa; Emitir con confirm-dialog que muestra
  serie y número que se asignará; Nota de crédito; Descargar PDF), /CreditNote.

TESTS:
- Dos emisiones seguidas en B001 => 1 y 2; emisión concurrente (dos conexiones) => números distintos y sin huecos.
- Excepción dentro de IssueSalesDocument => next_number no cambia.
- Factura sin RUC / RUC 20100066604 => errores; RUC 20100066603 aceptado.
- Boleta S/ 750 sin DNI => error; S/ 650 => "CLIENTES VARIOS".
- 1 × S/ 120.00 gravado => valor 101.69, IGV 18.31, total 120.00; exonerado => IGV 0.
- NC parcial S/ 50 sobre boleta S/ 120 => acreditable restante 70.00; NC de 80 después => error.
- Borrador conserva customer_name aunque luego se edite el paciente (D6).
- Sin integration_settings activo se usa fake; fake registra electronic_submissions (provider fake) y deja not_sent;
  con simulate rejected => sunat_status rejected.
- Credenciales: la columna credentials en BD no contiene el texto plano; no aparecen en audit_logs, logs ni HTML;
  editar dejando el campo vacío conserva el valor.
- Activar un segundo proveedor desactiva el anterior (único activo por kind); production sin prueba exitosa en 24 h
  => error "Prueba la conexión con éxito antes de activar producción."
- Cambiar el proveedor activo desde la pantalla cambia la clase usada sin tocar código (test registra un driver de
  prueba en config durante el test).
- nuevo_rus => crear factura rechazado; cambiar igv_rate después de emitir no altera el comprobante emitido.
- dentist/assistant => 403 en Settings/Integrations.
- Importe en letras: 120.00 => "CIENTO VEINTE CON 00/100 SOLES".

CRITERIOS DE ACEPTACIÓN:
[ ] No existe forma de editar un comprobante emitido ni de reutilizar un número.
[ ] Cambiar el proveedor activo en Configuración > Integraciones no requiere tocar código ni .env.
[ ] Las credenciales nunca se ven ni se guardan en claro.
[ ] El PDF dice claramente que es modo prueba.
FUERA DE ALCANCE: XML UBL firmado, envío real, resumen diario, comunicación de baja real.
```

---

## Prompt 11 · Recall y seguimiento por WhatsApp (M11)

```text
Lee CLAUDE.md, docs/especificacion.md (M11, §4.4) y docs/modelo_datos.md (recalls, contact_logs, message_templates).
CONTEXTO: Laravel 11 + Livewire 3; M0-M10 hechos; RecallScheduler (Prompt 8), ContactLogger y x-whatsapp-button
(Prompt 2) disponibles.
OBJETIVO: lista de seguimiento que abre en el MES ACTUAL de Lima, con el ritmo de avisos 0/20/65 días y métricas,
sin mensajes automáticos (corrige el defecto del recall en mes incorrecto).

ARCHIVOS ESPERADOS:
- app/Services/RecallWorkflow: nextNoticeFor(Recall): 1|2|3|null; registerContact(Recall, ContactChannel,
  ContactOutcome) => attempts++, last_contacted_at, status contacted, next_contact_on = primer aviso + 20 días (tras
  aviso 1) o + 65 días (tras aviso 2) — ambos contados desde el AVISO 1 —; tras aviso 3 sin respuesta + 15 días =>
  dormant (comando programado diario 00:10 Lima `recalls:advance`); onAppointmentCreated (pasa a scheduled si la cita
  es futura y el motivo coincide o es general); onAppointmentCompleted (completed si fecha >= due_on − 30 días);
  dismiss(motivo); reactivate.
- Primer aviso: next_contact_on inicial = due_on − settings.recall_first_notice_days_before (7).
- Observers/listeners en Appointment para llamar a RecallWorkflow.
- Queries (app/Queries/FollowUp): DueRecalls(month 'YYYY-MM', reason, status, priority, dentist, includeOverdue)
  usando recalls.due_month (texto, sin conversiones); Reactivation (last_visit_on <= hoy − 6 meses, sin cita futura,
  no archivados, sin do_not_contact); PendingQuotes (sent hace >= 7 días, no aceptados ni vencidos);
  PostCare (citas completed ayer con procedimiento); ConfirmTomorrow (citas scheduled de mañana Lima, filtradas con
  Appointment::visibleTo(user), §3.3);
  BirthdaysToday (mes y día de birth_date = hoy Lima).
- Livewire FollowUp/Index con pestañas (Controles, Reactivar, Presupuestos sin respuesta, Post-atención, Confirmar
  mañana, Cumpleaños); filtro de mes POR DEFECTO = ClinicClock::today()->format('Y-m'); fila con paciente, motivo,
  fecha objetivo, días de atraso, último contacto, profesional y acciones WhatsApp (plantilla recall_notice_1/2/3
  según nextNoticeFor; texto 2 y 3 distintos), Llamé (resultado), Agendar (abre AppointmentDialog con motivo),
  Descartar (motivo). Panel de resultados del mes (contactados, agendaron ≤ 60 días, asistieron ≤ 60 días, sin
  respuesta, conversión) y exportación CSV (UTF-8 con BOM, separador ';' para Excel en español).
- Badge en la barra lateral con el número de avisos que tocan hoy.

TESTS:
- Con setTestNow('2026-11-01 04:30:00 UTC') (23:30 Lima del 31-oct) el filtro por defecto es '2026-10' (D4).
- Ritmo: aviso 1 el 2026-10-01 => aviso 2 disponible el 2026-10-21, aviso 3 el 2026-12-05; dormant el 2026-12-20.
- Paciente con cita futura no aparece como pendiente; aparece como "con cita".
- Paciente archivado o do_not_contact excluido.
- Clic en WhatsApp registra contact_logs con template_key y recall_id; URL wa.me con 51XXXXXXXXX y texto codificado.
- Métricas del mes con datos semilla coinciden con el cálculo manual.
- CSV abre con tildes correctas (BOM).

CRITERIOS DE ACEPTACIÓN:
[ ] La lista abre siempre en el mes actual de Lima.
[ ] Ningún mensaje sale sin clic; cada clic queda registrado.
[ ] El segundo y tercer aviso usan textos distintos al primero.
```

---

## Prompt 12 · API pública de disponibilidad y reserva (M12)

```text
Lee CLAUDE.md, docs/especificacion.md (M12 completo) y docs/modelo_datos.md (online_booking_requests,
idempotency_keys, appointments).
CONTEXTO: Laravel 11; M0-M11 hechos. AppointmentBookingService (Prompt 5) es el ÚNICO que crea citas.
OBJETIVO: API JSON para la web informativa: servicios, profesionales, disponibilidad, solicitud de cita, consulta y
cancelación; segura contra abuso e idempotente.

ARCHIVOS ESPERADOS:
- Migraciones online_booking_requests e idempotency_keys.
- Enum OnlineBookingStatus.
- routes/api.php grupo prefix 'public/v1', middleware ['public.cors.origin', 'throttle:public-read'] para GET y
  'throttle:public-booking' para POST /bookings, 'throttle:public-manage' para gestión.
- Controllers en app/Http/Controllers/Api/Public/V1: ServiceController@index, DentistController@index,
  AvailabilityController@index, BookingController@store, BookingController@show, BookingController@cancel.
- API Resources con ids públicos opacos generados con Sqids (sqids/sqids) sobre el id + prefijo (svc_..., den_...),
  sin columna extra — nunca ids internos.
- app/Services/AvailabilityService::slots(Service, ?User $dentist, CarbonImmutable $fromLocal, $toLocal): por día
  Lima y profesional reservable: horario profesional ∩ horario consultorio − excepciones − citas bloqueantes
  (incluye requested) − intervalos sin sillón libre; inicios cada slot_minutes donde cabe la duración; excluye
  < ahora + online_min_lead_minutes y > hoy + online_max_days_ahead. Consultas en UTC. Cache 60 s con tags/versión
  invalidada por eventos de cita.
- Request classes con validación y mensajes en español (especificacion M12): service_id, dentist_id, start (ISO con
  offset o local, alineado a slot), patient.* (documento §4.3, nombres, celular, email, birth_date opcional),
  comment <= 500, consent accepted ("Debes aceptar la política de privacidad para reservar."), captcha_token,
  website (honeypot, debe estar vacío).
- Middleware Idempotency (solo POST /bookings): exige header Idempotency-Key (UUID v4) => 400
  idempotency_key_missing; request_hash = sha256(json canónico); si existe (scope, key) con mismo hash devuelve la
  respuesta guardada (mismo status y body); con hash distinto => 422 idempotency_key_reused; guarda la respuesta 24 h;
  comando programado diario de purga.
- app/Services/TurnstileVerifier (Cloudflare Turnstile; en tests se reemplaza por fake; config TURNSTILE_SECRET).
- app/Services/OnlineBookingService: TODA la lógica de reserva/cancelación (límites, paciente por documento o
  prospect, AppointmentBookingService, online_booking_requests con channel web/portal); el controlador solo traduce
  HTTP <-> servicio. El Prompt 12B lo reutiliza.
- BookingController@store: orden de especificacion M12 (origin/rate limit -> idempotencia -> captcha/honeypot/tiempo
  -> validación -> límites por documento (máx. 2 solicitudes futuras activas => 409 too_many_active_bookings) y por
  celular/día -> paciente por documento o nuevo prospect -> AppointmentBookingService::create(status requested,
  source online, sillón del horario o primero libre) -> online_booking_requests con manage_token_hash (token de 40
  caracteres devuelto UNA vez) -> respuesta 201 con code, status received, start/end con offset -05:00, dentist,
  service, manage_token, whatsapp_url (al número del consultorio con texto que incluye el código) y message.
  Si el servicio lanza ValidationException por cruce => 409 slot_unavailable con 3 alternatives cercanas.
- show/cancel con header X-Booking-Token (comparación hash_equals); código inexistente o token incorrecto => 404
  idéntico; cancel con menos de online_cancel_min_hours => 409 cancel_window_closed.
- RateLimiter::for en AppServiceProvider: public-read 60/min por IP; public-booking 5/min y 20/día por IP + 3/día por
  documento y 3/día por celular (por clave del body); public-manage 10/min por IP. 429 con Retry-After y mensaje
  en español.
- CORS: config/cors.php paths ['api/public/*'], allowed_origins desde env PUBLIC_API_ALLOWED_ORIGINS (coma),
  allowed_methods GET, POST, OPTIONS; allowed_headers Content-Type, Idempotency-Key, X-Booking-Token;
  supports_credentials false; max_age 3600. Middleware public.cors.origin: POST sin Origin permitido => 403
  origin_not_allowed.
- Panel: Livewire OnlineBookings/Inbox (badge en barra lateral y tablero; consulta con Appointment::visibleTo(user):
  dentist con solo view_own ve únicamente las de su agenda; filtros profesional y canal web/portal): confirmar (cita confirmed, solicitud
  confirmed, abre completar datos del prospecto), rechazar con motivo (cita cancelled), reprogramar; x-whatsapp-button
  con plantillas online_booking_confirmed / online_booking_rejected. Notificación en base de datos al personal.
- Comando programado cada 15 min bookings:expire (received con más de online_request_ttl_hours => expired y cita
  cancelled "Solicitud no confirmada a tiempo").
- docs/api-publica.md con ejemplos curl y snippet JS (fetch) para la web, generado a partir de la especificación.
- Si online_booking_enabled = false => 503 online_booking_disabled en todos los endpoints.

TESTS (feature, JSON):
- GET availability excluye feriado, citas existentes, horas pasadas y lead time; offsets -05:00; to > from+13 => 422.
- POST válido => 201, cita requested que bloquea: crear cita en el panel al mismo horario => error de cruce.
- Repetir con misma Idempotency-Key y mismo cuerpo => mismo body y 1 sola cita; misma clave y otro cuerpo => 422.
- Sin Idempotency-Key => 400.
- Dos POST concurrentes al mismo hueco con claves distintas => uno 201 y otro 409 con alternatives.
- Honeypot lleno => 422; consent false => 422 en consent; captcha fake inválido => 403 captcha_failed.
- 6.º POST en 1 min => 429 con Retry-After.
- Origin https://malicioso.example => 403 y sin Access-Control-Allow-Origin; Origin permitido => header presente.
- Token incorrecto y código inexistente => 404 con el mismo body.
- Cancelar con 11 h de anticipación => 409; con 13 h => 200 y la cita cancelled.
- bookings:expire a las 24 h libera el horario (availability lo vuelve a mostrar).
- Documento existente reutiliza paciente; documento nuevo crea prospect.
- Inbox: dentist con solo view_own no ve la solicitud dirigida a otro profesional; assistant ve ambas; decidir una
  ajena => 403.
- Ningún endpoint devuelve ids internos, documento ni teléfono del paciente.

CRITERIOS DE ACEPTACIÓN:
[ ] La web puede listar horarios y reservar con un fetch desde su dominio y falla desde otro dominio.
[ ] Reintentar una reserva por mala conexión nunca duplica la cita.
[ ] El personal ve la solicitud al instante y la confirma con un clic + WhatsApp.
```

---

## Prompt 12B · Portal de pacientes (M12B)

```text
Lee CLAUDE.md, docs/especificacion.md (M12B completo, §3.1, §4.4, M12 "Reutilización") y docs/modelo_datos.md
(patients: portal_enabled, portal_last_login_at, portal_locked_until, guardian_email; clinics: portal_*;
patient_login_challenges; patient_update_requests; integration_settings kind whatsapp_messaging; audit_logs
actor_type/actor_patient_id; online_booking_requests.channel; enums PortalLoginMethod, PortalChannel,
LoginChallengeStatus, DeliveryStatus, UpdateRequestStatus, AppointmentSource::portal).
CONTEXTO: Laravel 11 + Livewire 3; M0-M12 hechos. OnlineBookingService, AvailabilityService y
AppointmentBookingService existen (Prompt 12/5) y son los ÚNICOS que crean o cancelan citas. No hay contraseñas
de pacientes.
OBJETIVO: portal móvil en /portal donde el paciente (o su apoderado) entra con documento + fecha de nacimiento +
código de un solo uso (WhatsApp o email) o enlace mágico, y ve/gestiona SOLO lo suyo: citas, presupuestos, pagos,
comprobantes y datos de contacto. Sin datos clínicos.

ARCHIVOS ESPERADOS:
- Migraciones: patient_login_challenges, patient_update_requests (exactamente como el modelo); columnas portal_* y
  guardian_email en patients si aún no existen; channel en online_booking_requests (y manage_token_hash/consent_at
  NULL). Plantillas portal_otp y portal_magic_link en MessageTemplatesSeeder (texto PROPIO).
- Enums PortalLoginMethod, PortalChannel, LoginChallengeStatus, DeliveryStatus, UpdateRequestStatus (label()).
- config/auth.php: guard 'patient' (driver session, provider 'patients') + app/Auth/PatientUserProvider
  (retrieveById/retrieveByCredentials por document_type+document_number; validateCredentials siempre false: solo se
  autentica con Auth::guard('patient')->login() tras verificar el desafío). Patient implementa Authenticatable.
- Middleware: auth:patient (redirige a /portal/ingresar), EnsurePortalEnabled (clinics.portal_enabled,
  patients.portal_enabled, no archivado, portal_locked_until vencido), PortalIdleTimeout
  (clinics.portal_session_idle_minutes). Rutas en routes/portal.php con prefijo /portal, nombre portal.*,
  Cache-Control no-store. Un usuario del guard web no pasa auth:patient y un paciente no pasa auth del panel.
- app/Portal/PortalLoginService:
  * identify(document_type, document_number, birth_date, ip): ?Patient — compara en tiempo similar y SIEMPRE
    responde el mensaje genérico si algo no cuadra (no revela si el documento existe ni si tiene canales).
  * availableChannels(Patient): lista enmascarada (+51 9•• ••• 123 / ma•••@gmail.com); menor de 18 => datos del
    apoderado (guardian_phone_e164 / guardian_email).
  * start(Patient, method, channel): cancela desafíos pending previos, crea patient_login_challenges con
    code_hash = hash_hmac('sha256', code, APP_KEY) (code 6 dígitos random_int) o token_hash = sha256(token 64),
    expires_at = now + TTL de clinics, max_attempts de clinics; despacha el envío.
  * verifyCode(challenge, code) / verifyMagicLink(token): hash_equals; attempts++; locked al llegar al máximo;
    expired si pasó expires_at; verified => session()->regenerate(), Auth::guard('patient')->login,
    portal_last_login_at, audit 'portal.login' (actor_type patient). 3 locked en 1 h => portal_locked_until +30 min.
- app/Portal/Delivery: interfaz PortalCodeSender + EmailCodeSender (Mailable en español), y para WhatsApp el driver
  activo de integration_settings kind whatsapp_messaging: AssistedWhatsAppSender (delivery_status assisted_pending;
  aparece en la bandeja), WhatsAppCloudSender (Http a la API de WhatsApp Business con plantilla de autenticación;
  credenciales encrypted:array; Http::fake en tests), FakeWhatsAppSender (escribe en log; prohibido si
  environment = production). Registro en config/portal.php 'whatsapp_drivers'.
- RateLimiter::for: portal-identify (5/15 min por IP y 5/h por documento), portal-otp (verificación 10/15 min por
  IP), portal-booking (5/h por paciente). 429 con mensaje en español "Demasiados intentos. Espera {minutos} minutos
  e inténtalo de nuevo."
- Livewire Portal (layout móvil propio, sin barra del panel): Auth/Identify, Auth/ChooseChannel, Auth/VerifyCode
  (reenviar habilitado a los 60 s con contador; máx. 3 desafíos/15 min), Auth/MagicLinkLanding (ruta firmada
  /portal/acceso/{token}), Home (próxima cita, saldo, avisos), Appointments/Index (próximas e historial con fecha
  Lima y estado en lenguaje del paciente), Appointments/Book (servicio online -> profesional -> día -> hora usando
  AvailabilityService::slots), Appointments/Cancel (motivo opcional), Appointments/Reschedule, Quotes/Index y
  Quotes/Show (solo delivered/accepted/expired; PDF), Payments/Index (cobros vigentes y anulados tachados, saldo,
  recibo PDF), Documents/Index (comprobantes issued/voided; PDF con leyenda de prueba si driver fake o ambiente
  test), Profile/Show y Profile/EditContact (teléfono/email con verificación por código al destino NUEVO; dirección
  y distrito directos) y Profile/RequestChange (identidad => patient_update_requests).
- OnlineBookingService::bookForPatient(Patient, data) y ::cancelForPatient(Patient, Appointment, ?reason) y
  ::rescheduleForPatient (cancelar + crear en UNA transacción): source portal; status requested salvo
  clinics.portal_booking_auto_confirm; online_booking_requests con channel portal; máx. 2 citas futuras activas;
  ventana online_cancel_min_hours; cancel_reason = motivo o "Cancelada por el paciente desde el portal",
  cancelled_by NULL. Idempotencia por token de formulario (no doble clic).
- app/Policies/PortalPolicy: toda consulta parte de auth('patient')->user() (relaciones), ids en URL con Sqids; recurso
  ajeno => 403 genérico. PDFs (presupuesto, recibo, comprobante) por rutas autenticadas del portal reutilizando
  QuotePdf, el PDF de recibo interno RC-… (Prompt 9) y la vista pdf/sales-document.
- Panel del personal: en la ficha del paciente interruptor "Acceso al portal" (portal.manage), últimos accesos y
  "Desbloquear acceso"; Livewire Portal/Staff/CodeInbox "Códigos por WhatsApp pendientes" (portal_codes.deliver;
  botón que abre wa.me SOLO al número registrado con la plantilla portal_otp y marca assisted_sent + delivered_by;
  desafíos vencidos desaparecen); Portal/Staff/UpdateRequests "Cambios de datos por revisar"
  (patient_update_requests.review; aprobar aplica con las validaciones de M4 y audita; rechazar exige motivo >= 5).
  Badges en barra lateral y tablero.
- Configuración (M2): pestaña Portal (portal_enabled, portal_channels, TTLs, intentos, inactividad,
  portal_booking_auto_confirm) con validaciones de rango del modelo.
- AuditLogger acepta actor paciente (actor_type patient, actor_patient_id).

VALIDACIONES (mensajes exactos de especificacion M12B):
- Identificación: document_type requerido; document_number según §4.3; birth_date fecha válida no futura; cualquier
  falla de coincidencia => "No pudimos verificar tus datos. Revisa tu documento y fecha de nacimiento, o comunícate
  con el consultorio." (campo document_number).
- Código: 6 dígitos ("Ingresa los 6 dígitos del código."); incorrecto "El código no es correcto. Te quedan {n}
  intentos."; bloqueado "Superaste los intentos. Pide un código nuevo."; vencido "El código venció. Pide uno nuevo.";
  reenvío temprano "Ya te enviamos un código. Podrás pedir otro en {segundos} s."; enlace inválido "Este enlace ya no
  es válido. Solicita otro."
- Citas: slot "Ese horario ya no está disponible. Elige otro."; service_id "Este servicio no se puede reservar en
  línea."; dentist_id "Elige un profesional disponible."; límite "Ya tienes 2 citas pendientes. Cancela una o
  comunícate con el consultorio."; ventana "Faltan menos de {h} horas para tu cita. Para cancelarla, escríbenos por
  WhatsApp."; motivo <= 200.
- Datos: phone_e164 celular Perú; email válido <= 150; address <= 200; district <= 80; identidad con reglas de M4;
  una solicitud pendiente a la vez "Ya tienes una solicitud de cambio en revisión."
Todos los errores bajo su campo, en español, nunca un código HTTP visible.

TESTS (Pest, obligatorios):
- Identify: correcto => desafío pending; fecha errada y documento inexistente => MISMO mensaje y mismo status.
- OTP: correcto => sesión patient + audit portal.login; 5 errados => locked; a los 11 min => expired; código ya
  verificado no sirve; nuevo desafío cancela el anterior; reenvío < 60 s rechazado; 4.º desafío en 15 min rechazado;
  6.ª identificación desde una IP => 429 con mensaje en español.
- Enlace mágico: un solo uso; a los 16 min inválido.
- 3 desafíos locked en 1 h => portal_locked_until; el personal desbloquea.
- code_hash y token_hash nunca contienen el código/token en claro; el código no aparece en logs salvo driver fake.
- Assisted: desafío en bandeja; wa.me al número registrado (no editable); usuario sin portal_codes.deliver => 403.
  Fake en production => error al activar. Menor de edad => destino del apoderado.
- IDOR: paciente A pide PDF de presupuesto/recibo/comprobante de B => 403; la cita de B no se lista ni se cancela.
- Reserva desde el portal en hueco ocupado => error en slot; dos pacientes al mismo hueco en paralelo => una sola
  cita; 3.ª cita activa rechazada; source portal y aparece en la bandeja de M12 con canal portal; con
  portal_booking_auto_confirm => scheduled.
- Cancelar con menos de online_cancel_min_hours => rechazado; reprogramar a hueco ocupado deja la cita original
  intacta (transacción).
- Mis datos: dirección cambiada => audit_logs actor_type patient con antes/después; celular nuevo sin verificar no
  se guarda; solicitud de DNI => pending; aprobar con DNI de otro paciente => error; segunda solicitud => rechazada.
- clinics.portal_enabled false => /portal muestra "El portal no está disponible por el momento."; inactividad 30 min
  => sesión cerrada.
- Usuario del panel autenticado no entra a /portal/*; paciente autenticado no entra al panel.
- Presupuestos draft/superseded no se muestran; pagos anulados aparecen tachados.

CRITERIOS DE ACEPTACIÓN:
[ ] Un paciente entra desde el celular con su DNI y un código, sin contraseña, en menos de 1 minuto.
[ ] Nunca ve datos de otro paciente ni datos clínicos.
[ ] Agendar, cancelar y reprogramar usan las mismas reglas de solape y disponibilidad que el panel y la API pública.
[ ] Cada cambio de datos queda auditado con el paciente como actor; los cambios de identidad pasan por revisión.
[ ] Los mensajes de error aparecen bajo su campo y no revelan si un documento existe.
FUERA DE ALCANCE: aceptar presupuestos o pagar en línea, mostrar odontograma/evoluciones, notificaciones push.
```

---

## Prompt 13 · Tablero de inicio y reportes (M13)

```text
Lee CLAUDE.md, docs/especificacion.md (M13) y docs/modelo_datos.md.
CONTEXTO: Laravel 11 + Livewire 3; M0-M12B hechos.
OBJETIVO: tablero diario por rol y reportes con definiciones exactas, en fechas de Lima.

ARCHIVOS ESPERADOS:
- Livewire Dashboard/Home: saludo según hora Lima calculada en el servidor ("Buenos días/tardes/noches") y fecha
  larga en español; tarjetas: citas de hoy (línea de tiempo con marca de ahora y acciones de estado), confirmar
  mañana (x-whatsapp-button), solicitudes web/portal pendientes, códigos por WhatsApp pendientes y cambios de datos por
  revisar (según permisos), avisos de seguimiento de hoy, saldos más antiguos
  (admin/assistant), tratamientos aceptados sin cita, cumpleaños; indicadores 7 días vs 7 anteriores (citas,
  atendidas, cobrado) con delta % y "—" si el anterior es 0. Refresco con wire:poll.60s.
- app/Reports/* (una clase por reporte, método run(CarbonImmutable $fromLocal, $toLocal, ?User $dentist): array):
  Collected, Production, Quotes (presupuestado/aceptado/tasa), ReceivablesAging (0-30, 31-60, 61-90, >90 desde
  accepted_at), PatientCredit, AverageTicket, AgendaStats (no-show = no_show/(completed+no_show), ocupación),
  NewPatients, FollowUpStats, SalesDocumentsSummary (por tipo/serie, IGV). Rango Lima convertido a UTC para
  DATETIME y comparado directo para DATE.
- Livewire Reports/Index: selector de periodo (hoy, semana, mes, mes anterior, año, personalizado) y profesional;
  KPIs + gráficos (Chart.js vía Alpine, carga diferida) + tablas; exportar CSV y XLSX (maatwebsite/excel u
  openspout). Alcance (§3.3): agenda y producción filtradas con Appointment::visibleTo(user) y el mismo criterio por
  dentist_id en performed_procedures; con solo view_own el filtro de profesional queda fijo en el usuario y un
  ?dentist_id ajeno se ignora; reportes financieros globales exigen reports.view_all.

TESTS: cobrado = suma manual; producción por profesional = suma del detalle; no-show con 0 citas => null y la UI
muestra "—"; periodo 01-31 oct incluye un cobro de las 23:30 Lima del 31-oct; dentist recibe 403 en reportes
financieros globales; saludo a las 19:30 Lima = "Buenas noches" aunque el navegador esté en otra zona; Dr. A con solo view_own no ve
citas ni producción del Dr. B en tablero ni reportes aunque fuerce ?dentist_id; con view_all sí.

CRITERIOS DE ACEPTACIÓN:
[ ] Los números del tablero y de los reportes coinciden con Caja y Seguimiento.
[ ] Exportaciones con tildes correctas y montos con 2 decimales.
```

---

## Prompt 14 · PWA, móvil, seguridad, rendimiento y QA final (M14)

```text
Lee CLAUDE.md y docs/especificacion.md (M14 y sección 5 de defectos).
CONTEXTO: Laravel 11 + Livewire 3; todos los módulos hechos.
OBJETIVO: aplicación instalable y cómoda en tablet/celular, endurecida y verificada de punta a punta.

TAREAS:
1. PWA: vite-plugin-pwa (Workbox) con manifest (name, short_name, display standalone, theme #0E7490, background
   #EEF1F6, íconos 192/512 maskable), precache de assets versionados, página offline propia en español, runtime cache
   solo de assets/íconos/fuentes (NUNCA respuestas HTML/JSON con datos de pacientes, ni del panel ni de /portal), aviso de "sin conexión" y de
   "nueva versión disponible, recargar". Botón "Instalar aplicación" en Configuración (beforeinstallprompt) e
   instrucciones iOS.
2. Móvil: barra inferior (Inicio, Agenda, Pacientes, Seguimiento, Más), diálogos como hojas inferiores, inputs >= 44
   px, sin scroll horizontal a 360 px, agenda día con tira de 7 días, odontograma con zoom/paneo y sugerencia de
   girar a horizontal en celular.
3. Seguridad: middleware de cabeceras (HSTS, CSP con nonce para scripts de Livewire/Alpine, X-Frame-Options DENY,
   Referrer-Policy strict-origin-when-cross-origin, Permissions-Policy), cookies secure/httponly/samesite=lax,
   audit_logs 'patient.clinical_viewed' al abrir anamnesis/odontograma, revisión de Policies en TODAS las acciones
   Livewire (test que recorre rutas y acciones con cada rol), URLs firmadas de archivos, composer audit y npm audit
   en CI, backups diarios (spatie/laravel-backup) de BD + storage cifrados con retención 30 días y comando de prueba
   de restauración documentado.
4. Rendimiento: Model::preventLazyLoading() en local/testing; revisar N+1 en agenda, directorio, caja, reportes;
   índices del modelo verificados con EXPLAIN; agenda semanal < 300 ms con 2 000 citas sembradas; odontograma < 150 ms.
5. QA final:
   - Suite completa Pest en verde; e2e del odontograma QA-01..QA-16 en escritorio y tablet 820x1180 táctil.
   - Tests de regresión de los defectos D1-D13 de especificacion §5 agrupados en tests/Feature/Regression/
     (un test por defecto, con nombre D1_..., D2_...).
   - Test que escanea resources/views y lang/es buscando textos en inglés comunes ("Save", "Cancel", "Error",
     "Unprocessable", "Sign in") y códigos HTTP visibles.
   - Lighthouse (PWA >= 90, accesibilidad >= 95) documentado en docs/qa.md.
   - Recorrido completo documentado en docs/qa.md con capturas: paciente nuevo -> odontograma -> plan ->
     presupuesto PDF -> aceptación -> cita -> atención -> cobro Yape -> boleta modo prueba -> recall -> el paciente
     entra al portal con código, ve presupuesto/pago/boleta y reprograma su control.
   - Tests de autorización cruzada: guard web vs patient, IDOR del portal, visibilidad de agenda entre dos odontólogos.
6. Despliegue: docs/despliegue.md para VPS Ubuntu 24.04 (Nginx, PHP-FPM 8.3, MySQL 8, Supervisor para colas,
   cron para schedule:run, Chromium para PDF, certificados TLS, variables de entorno, PUBLIC_API_ALLOWED_ORIGINS,
   TURNSTILE_*; el proveedor OSE/PSE y el canal de WhatsApp NO van en .env: se configuran en Configuración >
   Integraciones; APP_KEY estable y respaldada porque cifra las credenciales y firma los códigos del portal).

CRITERIOS DE ACEPTACIÓN:
[ ] La app se instala en Android/iPad y abre en modo standalone; offline muestra la página propia y no datos de
    pacientes.
[ ] Tests de regresión D1-D13 en verde.
[ ] Ningún texto en inglés ni código HTTP visible al usuario.
[ ] El odontólogo completa el recorrido completo sin ayuda.
```

---

## Anexo A · Prompts de mantenimiento (usar cuando haga falta)

**A1 · Revisión de coherencia antes de cada commit grande**
```text
Revisa el diff actual contra docs/modelo_datos.md y docs/especificacion.md. Lista: (1) columnas/tablas/enums que no
existen en el modelo o con nombre distinto, (2) validaciones sin mensaje en español o distinto al de la
especificación, (3) cálculos de dinero con float, (4) fechas que usen now()->toDateString() o toISOString() en
fechas puras, (5) acciones Livewire sin authorize, (6) textos en inglés. Propón correcciones mínimas sin renombrar
nada del modelo.
```

**A2 · Corregir un bug con test primero**
```text
Bug: <describe>. Escribe primero un test Pest que lo reproduzca y falle. Luego corrige con el cambio mínimo, sin tocar
nombres del modelo de datos. Muestra el test en rojo, el arreglo y el test en verde. Indica si el bug es una regresión
de algún defecto D1-D13 de docs/especificacion.md §5.
```

**A3 · Agregar un hallazgo propio al odontograma**
```text
El odontólogo pide el hallazgo propio "<nombre>" (sigla <X>, color_rule <...>, marking_type <...>). Agrégalo a
MinsaFindingsSeeder con is_custom = true (sin modificar los 38 de la NTS), crea su símbolo Blade, actualiza la guía de
símbolos con la etiqueta "Convención de la clínica", y agrega snapshot azul/rojo y lint de color.
```

**A4 · Conectar un proveedor OSE/PSE (fase futura)**
```text
Implementa <Proveedor>Gateway que cumpla App\Contracts\ElectronicInvoicingGateway usando su API oficial
(incluye credentialFields() y testConnection()). No cambies
SalesDocumentService ni las Actions. Mapea SunatStatus, guarda XML/CDR en disco privado, registra cada llamada en
electronic_submissions, marca errores transitorios para reintento y agrega tests con respuestas simuladas (Http::fake).
Regístralo en config/einvoicing.php ('<clave>' => <Proveedor>Gateway::class). El admin lo configura y activa desde
Configuración > Integraciones (credenciales cifradas, probar conexión, primero ambiente test). No uses variables .env
para elegir driver.
```

---

## Anexo B · Mapa de trazabilidad (módulo ↔ tablas ↔ prompt)

| Módulo | Tablas principales | Prompt |
|---|---|---|
| M0 | — (soporte) | 0 |
| M1 | users, roles/permissions (spatie), audit_logs | 1 |
| M2 (+M2.T) | clinics (incl. datos tributarios y parámetros del portal), rooms, clinic_hours, professional_schedules, schedule_exceptions, message_templates, document_series, sequences, contact_logs | 2 |
| M3 | service_categories, services (igv_affectation), price_lists, service_prices (price NULL = sin precio) | 3 |
| M4 | patients, medical_histories, patient_files | 4 |
| M5 | appointments, appointment_plan_items | 5 |
| M6 | odontograms, odontogram_findings, minsa_findings, finding_service_rules | 6A–6D |
| M7 | treatment_plans, treatment_plan_items (unit_price NULL, price_source), quotes, quote_items | 7 |
| M8 | clinical_notes, performed_procedures, recalls | 8 |
| M9 | cash_sessions, payments, payment_allocations | 9 |
| M10 (+M10.P) | sales_documents, sales_document_items, electronic_submissions, integration_settings | 10 |
| M11 | recalls, contact_logs, message_templates (uso) | 11 |
| M12 | online_booking_requests, idempotency_keys | 12 |
| M12B | patient_login_challenges, patient_update_requests, patients (portal_*), clinics (portal_*), online_booking_requests (channel portal), audit_logs (actor paciente), integration_settings (whatsapp_messaging) | 12B |
| M13 | (lectura de todas) | 13 |
| M14 | — (transversal) | 14 |
