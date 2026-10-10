# Modelo de datos — Sistema de gestión para consultorio dental (Perú)

Versión 1.1 · 9 oct 2026 · Laravel 11 + MySQL 8.0 (InnoDB, utf8mb4_unicode_ci)

**Cambios v1.1:** configuración tributaria en `clinics` (`taxpayer_type`, `tax_regime`) · tabla `integration_settings` (proveedor OSE/PSE y canal WhatsApp intercambiables, credenciales cifradas) · `clinics.agenda_visibility` eliminado (la visibilidad de agenda pasa a permisos `appointments.view_own` / `appointments.view_all`) · portal de pacientes: campos `portal_*` en `clinics` y `patients`, tablas `patient_login_challenges` y `patient_update_requests`, `AppointmentSource::portal`, actor paciente en `audit_logs` · precios sin definir: `treatment_plan_items.unit_price` y `subtotal` admiten NULL + `price_source` · `sales_documents` guarda driver y ambiente de facturación · `patients.guardian_email`, `online_booking_requests.channel` (`web`/`portal`) y plantillas `portal_otp`, `portal_magic_link`.

Este documento es la **fuente única de nombres** de tablas, columnas, enums y estados. `especificacion.md` y `prompts_laravel.md` usan exactamente estos identificadores. Si algo cambia, se cambia aquí primero.

## 0. Convenciones

| Tema | Regla |
|---|---|
| Idioma de identificadores | Tablas, columnas, enums y clases en **inglés snake_case** (convención Laravel; funciona mejor con Cursor/Claude). Todo texto visible al usuario en **español** (labels en enums PHP `label()`, `lang/es`). Excepción: el catálogo MINSA (`minsa_findings`) conserva el vocabulario del JSON fuente (`siempre_azul`, `rango_piezas`, …). |
| Claves primarias | `id BIGINT UNSIGNED AUTO_INCREMENT`. Para referencias públicas (API web, enlaces) se usa un `public_code`/`ulid` aparte; **nunca** se expone el `id` autoincremental fuera del panel. |
| Fechas-hora | `DATETIME` **siempre en UTC** (`config/app.php timezone = 'UTC'`, conexión MySQL `timezone => '+00:00'`). Se muestran en `America/Lima` (zona de `clinics.timezone`). Sufijo `_at`. |
| Fechas puras | `DATE` sin conversión de zona (nacimiento, validez de presupuesto, fecha de emisión, vencimiento de recall). Sufijo `_on` o nombre explícito (`birth_date`, `issue_date`, `valid_until`). **Nunca** se convierten a datetime ni se serializan con `Z`. |
| Horas de horario | `TIME` interpretado en hora local de la clínica (Lima). |
| Dinero | `DECIMAL(12,2)` en soles (PEN). Cálculos con `brick/math` `BigDecimal`, redondeo `HALF_UP` a 2 decimales. Nunca `float`. Cast propio `App\Casts\Money` → `BigDecimal`. |
| Cantidades | `DECIMAL(10,2)` (permite 0.5 de una sesión); en la UI se valida entero ≥ 1 salvo servicios `per_unit`. |
| Enums | Columna `VARCHAR(30)` + **PHP backed enum** en `app/Enums` + regla `Rule::enum()`. No se usa `ENUM` nativo de MySQL (migraciones más simples). |
| Borrado | Datos clínicos y financieros: **nunca** se borran (`SoftDeletes` solo donde se indica; anulaciones con `voided_at` + motivo). |
| Auditoría | Toda tabla con `created_by` / `updated_by` (FK `users.id`, nullable para procesos del sistema) donde se indica, más `audit_logs`. |
| Teléfonos | Guardados en E.164 (`+51987654321`) en `*_e164`. |
| Piezas dentales | Número FDI (`TINYINT UNSIGNED`): 11–18, 21–28, 31–38, 41–48, 51–55, 61–65, 71–75, 81–85. Listas de piezas en `JSON` (array de enteros). |
| Caras | Códigos canónicos `M` (mesial), `D` (distal), `V` (vestibular), `L` (lingual/palatino), `O` (oclusal/incisal). La UI muestra `P` en superiores e `I` en anteriores, pero **se guarda el canónico**. |
| Instancia | **Un solo consultorio** (single-tenant). La tabla `clinics` tiene una única fila (`id = 1`). Multi-sede queda fuera de alcance (ver dudas). |

## 1. Enums (app/Enums)

| Enum PHP | Valores (value → etiqueta UI) |
|---|---|
| `UserRole` (rol spatie) | `admin` → Administrador(a) · `dentist` → Odontólogo(a) · `assistant` → Asistente / recepción |
| `IdentityDocumentType` | `dni` → DNI (SUNAT 1) · `ce` → Carné de extranjería (SUNAT 4) · `passport` → Pasaporte (SUNAT 7) · `ruc` → RUC (SUNAT 6, solo facturación) · `none` → Sin documento (SUNAT 0, solo menores/varios) |
| `Sex` | `female` → Femenino · `male` → Masculino · `other` → Otro / no indica |
| `PatientStatus` | `active` → Activo · `prospect` → Prospecto (reserva web sin confirmar) · `archived` → Archivado |
| `AppointmentStatus` | `requested` → Solicitada (web) · `scheduled` → Agendada · `confirmed` → Confirmada · `waiting` → En espera (llegó) · `in_chair` → En atención · `completed` → Atendida · `no_show` → No asistió · `cancelled` → Cancelada |
| `AppointmentSource` | `staff` · `phone` · `whatsapp` · `walk_in` · `online` (API pública) · `portal` (portal de pacientes) |
| `Dentition` | `adult` → Permanente (32) · `child` → Decidua (20) · `mixed` → Mixta (52) |
| `OdontogramType` | `initial` → Inicial · `evolution` → Evolución · `final` → Final / alta |
| `OdontogramStatus` | `active` → Vigente · `closed` → Cerrado (solo lectura) |
| `FindingCondition` | `good` → Buen estado (azul) · `bad` → Mal estado (rojo) |
| `FindingOrigin` | `tooth` · `surface` · `range` · `between` · `arch` · `pencil` · `auto` |
| `ToothSurface` | `M` · `D` · `V` · `L` · `O` |
| `ChargeMode` | `per_tooth` → Por pieza · `per_service` → Por servicio · `per_unit` → Por unidad |
| `IgvAffectation` | `10` → Gravado · `20` → Exonerado · `30` → Inafecto (catálogo SUNAT 07) |
| `TreatmentPlanStatus` | `draft` → En elaboración · `proposed` → Presentado · `accepted` → Aceptado · `in_progress` → En tratamiento · `completed` → Terminado · `rejected` → No aceptado · `cancelled` → Anulado · `expired` → Vencido |
| `PlanItemStatus` | `pending` → Por realizar · `scheduled` → Con cita · `done` → Realizado · `cancelled` → Anulado |
| `QuoteStatus` | `draft` → Borrador · `sent` → Entregado al paciente · `accepted` → Aceptado · `rejected` → Rechazado · `expired` → Vencido · `superseded` → Reemplazado por nueva versión |
| `DiscountType` | `none` · `percent` · `amount` |
| `PaymentMethod` | `cash` → Efectivo · `card` → Tarjeta · `transfer` → Transferencia · `yape` → Yape · `plin` → Plin · `other` → Otro |
| `PaymentStatus` | `valid` → Vigente · `voided` → Anulado |
| `CashSessionStatus` | `open` · `closed` |
| `SalesDocumentType` | `01` → Factura · `03` → Boleta de venta · `07` → Nota de crédito |
| `SalesDocumentStatus` | `draft` → Borrador · `issued` → Emitido · `voided` → Anulado (por NC o baja) |
| `SunatStatus` | `not_sent` → No enviado · `pending` → En proceso · `accepted` → Aceptado · `observed` → Aceptado con observaciones · `rejected` → Rechazado · `error` → Error de envío |
| `CreditNoteReason` | `01` Anulación de la operación · `06` Devolución total · `07` Devolución por ítem · `09` Disminución en el valor · `13` Otros (catálogo SUNAT 09, subconjunto) |
| `RecallReason` | `hygiene` → Limpieza / profilaxis · `control` → Control · `orthodontics` → Control de ortodoncia · `post_treatment` → Control post-tratamiento · `pending_plan` → Tratamiento pendiente · `other` → Otro |
| `RecallStatus` | `pending` → Pendiente de aviso · `contacted` → Contactado (esperando respuesta) · `scheduled` → Con cita · `completed` → Cumplido · `dormant` → Sin respuesta (pasa a reactivación) · `dismissed` → Descartado |
| `ContactChannel` | `whatsapp` · `call` · `sms` · `email` · `in_person` |
| `ContactOutcome` | `message_opened` → Se abrió WhatsApp · `no_answer` → No contestó · `scheduled` → Agendó · `declined` → No desea · `call_back` → Volver a llamar · `wrong_number` → Número equivocado |
| `OnlineBookingStatus` | `received` → Recibida · `confirmed` → Confirmada · `rejected` → Rechazada · `expired` → Vencida · `cancelled` → Cancelada por el paciente |
| `TaxpayerType` | `ruc10` → Persona natural con negocio (RUC 10) · `ruc20` → Persona jurídica (RUC 20) |
| `TaxRegime` | `nuevo_rus` → Nuevo RUS (solo boletas) · `rer` → Régimen Especial · `mype` → Régimen MYPE Tributario · `general` → Régimen General |
| `IntegrationKind` | `einvoicing` → Facturación electrónica (OSE/PSE) · `whatsapp_messaging` → Envío de códigos por WhatsApp |
| `IntegrationEnvironment` | `test` → Prueba / homologación · `production` → Producción |
| `PortalLoginMethod` | `otp` → Código de 6 dígitos · `magic_link` → Enlace de acceso |
| `PortalChannel` | `whatsapp` · `email` |
| `LoginChallengeStatus` | `pending` → Pendiente · `verified` → Verificado · `expired` → Vencido · `locked` → Bloqueado por intentos · `cancelled` → Reemplazado |
| `DeliveryStatus` | `queued` · `sent` · `failed` · `assisted_pending` (espera que recepción lo envíe por wa.me) · `assisted_sent` |
| `UpdateRequestStatus` | `pending` → Por revisar · `approved` → Aprobada · `rejected` → Rechazada |
| `PriceSource` | `catalog` → Precio del catálogo · `override` → Precio fijado en la línea |
| `FileCategory` | `xray` → Radiografía · `photo_intraoral` · `photo_extraoral` · `consent` → Consentimiento firmado · `lab` → Laboratorio · `document` → Documento · `other` |

**Estados que bloquean agenda** (`AppointmentStatus::blocking()`): `requested, scheduled, confirmed, waiting, in_chair, completed`. No bloquean: `no_show, cancelled`.

## 2. Tablas

### 2.1 Núcleo y seguridad

**`clinics`** (una fila)
| Columna | Tipo | Notas |
|---|---|---|
| id | BIGINT PK | siempre 1 |
| trade_name | VARCHAR(150) | nombre comercial |
| legal_name | VARCHAR(200) NULL | razón social (para comprobantes) |
| ruc | CHAR(11) NULL | validado con dígito verificador |
| fiscal_address | VARCHAR(255) NULL | domicilio fiscal |
| ubigeo | CHAR(6) NULL | INEI |
| phone_e164 | VARCHAR(20) NULL | |
| whatsapp_e164 | VARCHAR(20) NULL | número del consultorio para wa.me |
| email | VARCHAR(150) NULL | |
| logo_path | VARCHAR(255) NULL | |
| timezone | VARCHAR(40) | default `America/Lima` |
| currency | CHAR(3) | `PEN` |
| prices_include_igv | BOOLEAN | default true |
| igv_rate | DECIMAL(5,2) | default 18.00 |
| default_igv_affectation | VARCHAR(2) | default `10` |
| slot_minutes | SMALLINT | granularidad agenda, default 15 |
| taxpayer_type | VARCHAR(6) NULL | `TaxpayerType`; debe coincidir con el prefijo del `ruc` |
| tax_regime | VARCHAR(10) NULL | `TaxRegime`; `nuevo_rus` solo permite boletas y NC de boleta |
| quote_validity_days | SMALLINT | default 30 (rango 7–180) |
| default_recall_months | TINYINT | default 6 |
| online_booking_enabled | BOOLEAN | default false |
| online_min_lead_minutes | INT | default 120 |
| online_max_days_ahead | INT | default 60 |
| online_request_ttl_hours | INT | default 24 |
| online_cancel_min_hours | INT | default 12 |
| portal_enabled | BOOLEAN | default false (portal de pacientes) |
| portal_channels | JSON | canales de código habilitados, p. ej. `["email","whatsapp"]` |
| portal_otp_ttl_minutes | TINYINT | default 10 (3–30) |
| portal_otp_max_attempts | TINYINT | default 5 (3–10) |
| portal_magic_link_ttl_minutes | TINYINT | default 15 (5–60) |
| portal_session_idle_minutes | SMALLINT | default 30 (10–120) |
| portal_booking_auto_confirm | BOOLEAN | default false: citas del portal entran como `requested` |
| settings | JSON NULL | extras: `max_assistant_discount_percent` (default 10), `recall_first_notice_days_before` (7), `privacy_policy_url`, textos legales |
| timestamps | | |

**`users`** (Laravel + campos)
| Columna | Tipo | Notas |
|---|---|---|
| id | BIGINT PK | |
| name | VARCHAR(120) | nombre completo |
| email | VARCHAR(150) UNIQUE | login |
| password | VARCHAR(255) | bcrypt/argon |
| phone_e164 | VARCHAR(20) NULL | |
| title_prefix | VARCHAR(5) NULL | `Dr.` / `Dra.` |
| cop_number | VARCHAR(10) NULL | colegiatura COP; obligatorio si rol `dentist` |
| rne_number | VARCHAR(10) NULL | registro de especialidad |
| specialty | VARCHAR(100) NULL | visible en web pública |
| agenda_color | CHAR(7) | `#RRGGBB`, único entre usuarios activos |
| is_active | BOOLEAN | default true |
| is_bookable_online | BOOLEAN | default false (aparece en API pública) |
| can_view_clinical | BOOLEAN | default false; solo aplica a `assistant` |
| locale | VARCHAR(5) | `es_PE` |
| must_change_password | BOOLEAN | default true en altas hechas por admin |
| preferences | JSON NULL | recientes del odontograma, tema claro/oscuro, vista de agenda |
| last_login_at | DATETIME NULL | UTC |
| remember_token, email_verified_at, timestamps, deleted_at | | SoftDeletes |
Índices: `email` unique; `(is_active)`.

**spatie/laravel-permission**: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` (estándar del paquete). Roles: `admin`, `dentist`, `assistant`. Permisos listados en especificación §3. La visibilidad de agenda se resuelve con `appointments.view_own` (rol `dentist`) y `appointments.view_all` (roles `admin` y `assistant`, o asignado directamente a un odontólogo vía `model_has_permissions`).

**`audit_logs`**
| Columna | Tipo | Notas |
|---|---|---|
| id | BIGINT PK | |
| actor_type | VARCHAR(10) | `user` / `patient` (portal) / `system` |
| user_id | FK users NULL | actor personal |
| actor_patient_id | FK patients NULL | actor paciente (acciones en el portal) |
| action | VARCHAR(60) | p. ej. `appointment.created`, `finding.voided`, `sales_document.issued` |
| auditable_type | VARCHAR(120) | morph |
| auditable_id | BIGINT | |
| old_values | JSON NULL | |
| new_values | JSON NULL | |
| ip | VARCHAR(45) NULL | |
| user_agent | VARCHAR(255) NULL | |
| created_at | DATETIME | UTC |
Índices: `(auditable_type, auditable_id)`, `(user_id, created_at)`, `(action)`. Solo inserción (sin update/delete).

**`sequences`** (correlativos internos no tributarios)
| Columna | Tipo | Notas |
|---|---|---|
| key | VARCHAR(40) PK | `clinical_record`, `treatment_plan:2026`, `quote:2026`, `payment:2026` |
| next_value | BIGINT UNSIGNED | |
| updated_at | DATETIME | |
Se lee con `SELECT … FOR UPDATE` dentro de la transacción del documento (servicio `SequenceService::next($key)`).

### 2.2 Configuración de agenda

**`rooms`** (consultorios / sillones)
Columnas: `id` PK · `name` VARCHAR(60) UNIQUE · `color` CHAR(7) · `is_active` BOOLEAN · `sort_order` SMALLINT · `timestamps`

**`clinic_hours`** (horario del consultorio; varios turnos por día)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| weekday | TINYINT | 1 = lunes … 7 = domingo (ISO) |
| start_time | TIME | hora Lima |
| end_time | TIME | > start_time |
Índice `(weekday)`. Regla: turnos del mismo día no se solapan.

**`professional_schedules`**
Columnas: `id` PK · `user_id` FK users (cascade) · `weekday` TINYINT · `start_time` TIME · `end_time` TIME · `room_id` FK rooms NULL · `timestamps`
Índice `(user_id, weekday)`. Debe caer dentro de `clinic_hours` (validación).

**`schedule_exceptions`** (feriados, vacaciones, bloqueos)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| user_id | FK users NULL | NULL = aplica a todo el consultorio (feriado) |
| room_id | FK rooms NULL | bloqueo de sillón |
| type | VARCHAR(20) | `holiday`, `vacation`, `block`, `reduced_hours` |
| starts_at | DATETIME | UTC |
| ends_at | DATETIME | UTC, > starts_at |
| reason | VARCHAR(150) | |
| created_by | FK users | |
Índices: `(user_id, starts_at)`, `(starts_at, ends_at)`. Seed: feriados nacionales del Perú 2026–2027 (editables).

### 2.3 Catálogo y precios

**`service_categories`**: `id`, `name VARCHAR(80) UNIQUE`, `sort_order`, timestamps. Seed: Diagnóstico, Prevención, Operatoria, Endodoncia, Periodoncia, Cirugía, Prótesis, Ortodoncia, Odontopediatría, Estética, Radiología, Otros.

**`services`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| category_id | FK service_categories | restrict |
| code | VARCHAR(20) UNIQUE | p. ej. `OPE-RS`, `END-UNI`, `RX-PER` |
| name | VARCHAR(150) | |
| description | TEXT NULL | |
| charge_mode | VARCHAR(15) | `ChargeMode` |
| default_duration_min | SMALLINT | múltiplo de 5, 5–480 |
| igv_affectation | VARCHAR(2) | `IgvAffectation`, default de la clínica |
| sunat_unit_code | VARCHAR(3) | default `ZZ` (servicio) |
| is_bookable_online | BOOLEAN | aparece en API pública |
| show_price_online | BOOLEAN | default false |
| recall_months | TINYINT NULL | crea recall al realizarse |
| recall_reason | VARCHAR(20) NULL | `RecallReason` |
| result_finding_code | VARCHAR(40) NULL | FK minsa_findings.code: hallazgo azul que se propone al realizarlo |
| result_abbreviation | VARCHAR(5) NULL | sigla del hallazgo resultante (ej. `R`, `TC`) |
| is_active | BOOLEAN | |
| timestamps, deleted_at | | SoftDeletes |

**`price_lists`**: `id`, `name VARCHAR(80) UNIQUE` (Normal, convenios/seguros), `is_default BOOLEAN` (exactamente una), `is_active`, timestamps.

**`service_prices`**
Columnas: `id` PK · `service_id` FK services (cascade) · `price_list_id` FK price_lists (cascade) · `price` DECIMAL(12,2) NULL (NULL = sin precio definido; `0.00` es un precio explícito válido, p. ej. evaluación gratuita) · `cost` DECIMAL(12,2) NULL · `timestamps`
Índice único `(service_id, price_list_id)`.

### 2.4 Pacientes

**`patients`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| clinical_record_number | VARCHAR(12) UNIQUE | `HC-000123` (sequence `clinical_record`) |
| document_type | VARCHAR(10) | `dni`/`ce`/`passport`/`none` |
| document_number | VARCHAR(15) NULL | normalizado (mayúsculas, sin espacios) |
| first_names | VARCHAR(80) | |
| paternal_surname | VARCHAR(60) | |
| maternal_surname | VARCHAR(60) NULL | |
| preferred_name | VARCHAR(40) NULL | cómo llamarlo en mensajes |
| sex | VARCHAR(10) NULL | `Sex` |
| birth_date | DATE NULL | obligatorio salvo `prospect` |
| phone_e164 | VARCHAR(20) NULL | |
| email | VARCHAR(150) NULL | |
| address | VARCHAR(255) NULL | |
| district | VARCHAR(80) NULL | |
| ubigeo | CHAR(6) NULL | |
| occupation | VARCHAR(80) NULL | |
| referral_source | VARCHAR(40) NULL | redes, recomendado, web… |
| price_list_id | FK price_lists NULL | NULL = lista por defecto |
| primary_dentist_id | FK users NULL | |
| guardian_name | VARCHAR(150) NULL | apoderado (obligatorio si menor de 18) |
| guardian_document_type | VARCHAR(10) NULL | |
| guardian_document_number | VARCHAR(15) NULL | |
| guardian_phone_e164 | VARCHAR(20) NULL | |
| guardian_email | VARCHAR(150) NULL | canal del portal para menores (v1.1) |
| guardian_relationship | VARCHAR(30) NULL | madre, padre, tutor… |
| billing_document_type | VARCHAR(10) NULL | `dni`/`ce`/`passport`/`ruc` |
| billing_document_number | VARCHAR(15) NULL | |
| billing_name | VARCHAR(200) NULL | razón social o nombre |
| billing_address | VARCHAR(255) NULL | obligatorio si RUC |
| billing_email | VARCHAR(150) NULL | |
| whatsapp_opt_in | BOOLEAN | default true |
| do_not_contact | BOOLEAN | default false |
| data_consent_at | DATETIME NULL | consentimiento Ley 29733 |
| portal_enabled | BOOLEAN | default true (el portal global debe estar activo) |
| portal_last_login_at | DATETIME NULL | |
| portal_locked_until | DATETIME NULL | bloqueo temporal por intentos fallidos |
| status | VARCHAR(10) | `PatientStatus`, default `active` |
| archived_at | DATETIME NULL | |
| last_visit_on | DATE NULL | desnormalizado (última cita `completed`, fecha Lima) |
| notes | TEXT NULL | administrativas |
| created_by, updated_by | FK users NULL | |
| timestamps, deleted_at | | SoftDeletes (solo admin, nunca borrado físico) |
Índices: **único `(document_type, document_number)`** (MySQL admite varios NULL), `(paternal_surname, first_names)`, `(phone_e164)`, `(status)`, `(primary_dentist_id)`, FULLTEXT `(first_names, paternal_surname, maternal_surname)` opcional.

**`medical_histories`** (anamnesis, 1:1)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients UNIQUE (cascade) | |
| reason_for_visit | TEXT NULL | motivo de consulta |
| current_illnesses | TEXT NULL | |
| current_medications | TEXT NULL | |
| allergies | TEXT NULL | |
| has_allergies | BOOLEAN NULL | NULL = no preguntado; false = niega |
| conditions | JSON | array de claves: `hypertension, diabetes, cardiovascular, respiratory, hepatitis, hiv, anemia, coagulation, epilepsy, kidney, thyroid, other` |
| conditions_other | VARCHAR(255) NULL | |
| is_pregnant | BOOLEAN NULL | |
| takes_anticoagulants | BOOLEAN NULL | |
| smoker | BOOLEAN NULL | |
| bruxism | BOOLEAN NULL | |
| ohis | JSON NULL | IHO-S: `{date, plaque:{16V..46L}, calculus:{…}, score}` |
| updated_by | FK users | |
| timestamps | | |

**`patient_files`**
Columnas: `id` PK · `patient_id` FK (cascade restrict) · `category` VARCHAR(20) `FileCategory` · `disk` VARCHAR(20) · `path` VARCHAR(255) · `original_name` VARCHAR(200) · `mime` VARCHAR(80) · `size_bytes` INT · `taken_on` DATE NULL · `teeth` JSON NULL · `description` VARCHAR(255) NULL · `uploaded_by` FK users · `timestamps` · `deleted_at`
Índice `(patient_id, category)`. Disco privado (`storage/app/private`), URLs firmadas temporales.

### 2.5 Agenda

**`appointments`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| public_code | CHAR(8) UNIQUE | código legible para paciente (Crockford base32, sin 0/O/1/I) |
| patient_id | FK patients (restrict) | |
| dentist_id | FK users (restrict) | |
| room_id | FK rooms NULL | |
| service_id | FK services NULL | motivo principal (duración por defecto) |
| starts_at | DATETIME | UTC |
| ends_at | DATETIME | UTC, > starts_at |
| status | VARCHAR(15) | `AppointmentStatus` |
| source | VARCHAR(10) | `AppointmentSource` |
| reason | VARCHAR(255) NULL | texto libre |
| notes | TEXT NULL | administrativas |
| confirmed_at | DATETIME NULL | |
| checked_in_at | DATETIME NULL | llegó a sala |
| started_at | DATETIME NULL | entra a atención |
| completed_at | DATETIME NULL | |
| cancelled_at | DATETIME NULL | |
| cancel_reason | VARCHAR(255) NULL | obligatorio al cancelar |
| cancelled_by | FK users NULL | NULL si canceló el paciente (API pública o portal) |
| reminder_sent_at | DATETIME NULL | se abrió wa.me de confirmación |
| rescheduled_from_id | FK appointments NULL | |
| created_by, updated_by | FK users NULL | |
| timestamps | | |
Índices: `(dentist_id, starts_at, ends_at)`, `(room_id, starts_at, ends_at)`, `(patient_id, starts_at)`, `(status, starts_at)`.
**Invariante (servidor):** no existen dos citas con estado bloqueante que se crucen (`a.starts_at < b.ends_at AND a.ends_at > b.starts_at`) para el mismo `dentist_id`, el mismo `room_id` ni el mismo `patient_id`. Se garantiza con transacción + `lockForUpdate()` (ver especificación M5.4). Bordes que se tocan (10:00–11:00 y 11:00–12:00) **sí** se permiten.

**`appointment_plan_items`** (tratamientos del plan a realizar en la cita)
Columnas: `appointment_id` FK (cascade) · `treatment_plan_item_id` FK (cascade) · PK compuesta `(appointment_id, treatment_plan_item_id)`

**`online_booking_requests`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| public_code | CHAR(8) UNIQUE | = `appointments.public_code` |
| appointment_id | FK appointments NULL | |
| patient_id | FK patients NULL | encontrado por documento o creado como `prospect` |
| service_id | FK services | |
| dentist_id | FK users | |
| requested_start_at | DATETIME | UTC |
| document_type, document_number | VARCHAR | |
| first_names, last_names | VARCHAR(80) | tal como los escribió |
| phone_e164 | VARCHAR(20) | |
| email | VARCHAR(150) NULL | |
| comment | VARCHAR(500) NULL | |
| status | VARCHAR(10) | `OnlineBookingStatus` |
| channel | VARCHAR(10) | `web` (API pública) o `portal` (M12B), default `web` |
| manage_token_hash | CHAR(64) NULL | SHA-256 del token de gestión (el token solo se devuelve una vez); NULL si `channel = portal` |
| consent_at | DATETIME NULL | aceptó política de datos (obligatorio si `channel = web`) |
| ip | VARCHAR(45) | |
| user_agent | VARCHAR(255) NULL | |
| origin | VARCHAR(150) NULL | header Origin |
| decided_by | FK users NULL | quién confirmó/rechazó |
| decided_at | DATETIME NULL | |
| reject_reason | VARCHAR(255) NULL | |
| timestamps | | |
Índices: `(document_type, document_number, status)`, `(phone_e164, created_at)`, `(ip, created_at)`, `(status, created_at)`.

**`idempotency_keys`**
Columnas: `key` VARCHAR(80) · `scope` VARCHAR(40) (`public.bookings.store`) · `request_hash` CHAR(64) · `response_status` SMALLINT · `response_body` JSON · `created_at` · `expires_at` (24 h)
PK `(scope, key)`; índice `(expires_at)` para purga diaria.

### 2.6 Odontograma (NTS 188-MINSA/DGIESP-2022)

**`minsa_findings`** (catálogo; seed desde `seeds/minsa_hallazgos.json` + extras propios)
| Columna | Tipo | Notas |
|---|---|---|
| code | VARCHAR(40) PK | `id` del JSON (`lesion_caries`, `corona`, …) o propio (`extraccion_indicada`) |
| numeral | VARCHAR(10) NULL | `6.1.16`; NULL en extras |
| name | VARCHAR(120) | |
| abbreviations | JSON | array, p. ej. `["MB","CE","CD","CDP"]` |
| marking_type | VARCHAR(30) | `recuadro_sigla`, `pieza_grafico`, `cara`, `numero_pieza`, `entre_piezas`, `rango_piezas`, `arcada`, con sufijo `+recuadro` |
| color_rule | VARCHAR(25) | `siempre_azul`, `siempre_rojo`, `azul_bueno_rojo_malo` |
| location | VARCHAR(255) | |
| drawing | VARCHAR(500) | descripción del símbolo |
| notes | VARCHAR(500) NULL | |
| page | TINYINT NULL | página de la NTS |
| requires_variant | VARCHAR(20) NULL | `crown_type`, `missing_cause`, `mobility_grade`, `rotation_direction`, `restoration_material`, `position`, `dde_type` |
| is_custom | BOOLEAN | true = convención de la clínica, fuera de la NTS |
| is_active | BOOLEAN | |
| sort_order | SMALLINT | |
Test de seed: 38 filas con `is_custom = false` + 1 extra (`extraccion_indicada`, `siempre_rojo`, `pieza_grafico+recuadro`, sigla `EX`).

**`odontograms`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients (restrict) | |
| version | SMALLINT | 1, 2, 3… por paciente |
| type | VARCHAR(10) | `OdontogramType` |
| status | VARCHAR(10) | `OdontogramStatus` |
| active_marker | TINYINT NULL | `1` si `active`, NULL si `closed` → **único `(patient_id, active_marker)`** garantiza un solo vigente |
| dentition | VARCHAR(10) | `Dentition` |
| treatment_plan_id | FK treatment_plans NULL | plan al que da inicio/cierre |
| specifications | TEXT NULL | NTS 5.14 |
| observations | TEXT NULL | NTS 5.15 |
| recorded_on | DATE | fecha del odontograma (Lima) |
| opened_by | FK users | |
| closed_at | DATETIME NULL | |
| closed_by | FK users NULL | |
| timestamps | | |
Índices: único `(patient_id, version)`, único `(patient_id, active_marker)`.

**`odontogram_findings`** (append-only; nunca UPDATE de datos clínicos ni DELETE)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| odontogram_id | FK odontograms (restrict) | |
| finding_code | VARCHAR(40) FK minsa_findings.code | |
| tooth | TINYINT NULL | FDI; NULL si `arcada` |
| tooth_to | TINYINT NULL | 2.ª pieza (`entre_piezas`, `rango_piezas`, fusión) |
| teeth | JSON NULL | piezas involucradas (rango, prótesis removible: piezas reemplazadas) |
| arch | VARCHAR(5) NULL | `upper` / `lower` (solo `arcada`) |
| surfaces | JSON NULL | array de `ToothSurface` |
| condition | VARCHAR(4) | `good` / `bad` (derivado de `color_rule` si es fijo) |
| abbreviation | VARCHAR(6) NULL | sigla elegida (`CD`, `CMC`, `DEX`, `M2`, `TC`…) |
| variant | JSON NULL | p. ej. `{"rotation":"cw"}`, `{"abutments":[14,16]}` |
| stroke | JSON NULL | trazo de lápiz: `{"color":"red","width":3,"points":[[x,y,p],…]}` en coordenadas del viewBox |
| origin | VARCHAR(10) | `FindingOrigin` |
| auto_rule | VARCHAR(40) NULL | regla que lo generó/ajustó (`caries_by_surfaces`, `rr_full_crown`) |
| notes | VARCHAR(500) NULL | |
| recorded_by | FK users | |
| recorded_at | DATETIME | UTC |
| resolved_at | DATETIME NULL | tratado (sigue en historial) |
| resolved_by_procedure_id | FK performed_procedures NULL | |
| voided_at | DATETIME NULL | anulado por error de registro |
| voided_by | FK users NULL | |
| void_reason | VARCHAR(255) NULL | obligatorio si se anula |
| replaces_finding_id | FK odontogram_findings NULL | corrección: el nuevo apunta al anulado |
| created_at | DATETIME | |
Índices: `(odontogram_id, tooth)`, `(finding_code)`, `(odontogram_id, voided_at)`.
Vista "estado actual" = filas con `voided_at IS NULL`. Vista "pendiente de tratar" = además `condition='bad' AND resolved_at IS NULL`.

**`finding_service_rules`** (hallazgo en mal estado → servicio sugerido)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| finding_code | FK minsa_findings | |
| abbreviation | VARCHAR(6) NULL | NULL = cualquier sigla |
| condition | VARCHAR(4) | normalmente `bad` |
| service_id | FK services | |
| quantity_mode | VARCHAR(15) | `per_tooth`, `per_finding`, `fixed_one` |
| priority | TINYINT | orden de sugerencia |
Seed: `lesion_caries/CE → OPE-RS (Resina simple)`, `lesion_caries/CD → OPE-RC (Resina compuesta)`, `lesion_caries/CDP → END-GEN (Endodoncia)`, `tratamiento_conductos/bad → END-RET (Retratamiento)`, `extraccion_indicada → CIR-EXO`, `remanente_radicular → CIR-EXO-RR`, `restauracion_definitiva/bad → OPE-CAMB`, `corona/bad → PRO-COR`, `corona_temporal → PRO-COR`, `restauracion_temporal → OPE-RS`, `fractura → OPE-RC`.

### 2.7 Planes, presupuestos y atención clínica

**`treatment_plans`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| number | VARCHAR(14) UNIQUE | `PT-2026-0001` |
| patient_id | FK patients (restrict) | |
| dentist_id | FK users | responsable |
| odontogram_id | FK odontograms NULL | odontograma de partida |
| title | VARCHAR(150) | |
| status | VARCHAR(12) | `TreatmentPlanStatus` |
| diagnosis_notes | TEXT NULL | |
| internal_notes | TEXT NULL | solo personal |
| proposed_at, accepted_at, started_at, completed_at, closed_at | DATETIME NULL | |
| close_reason | VARCHAR(255) NULL | |
| created_by | FK users | |
| timestamps | | |
Índices: `(patient_id, status)`, `(status, updated_at)`.

**`treatment_plan_items`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| treatment_plan_id | FK (cascade) | |
| service_id | FK services (restrict) | |
| description | VARCHAR(255) | por defecto el nombre del servicio |
| teeth | JSON NULL | p. ej. `[16,26,36]`; NULL = boca completa |
| surfaces | JSON NULL | `{ "16":["O","M"] }` |
| quantity | DECIMAL(10,2) | ≥ 1 |
| unit_price | DECIMAL(12,2) NULL | copiado de la lista del paciente; **NULL = servicio sin precio definido** |
| price_source | VARCHAR(10) | `PriceSource`: `catalog` o `override` (fijado en la línea con `prices.override`) |
| subtotal | DECIMAL(12,2) NULL | **= quantity × unit_price** (servidor); NULL si `unit_price` es NULL |
| phase | TINYINT | fase / sesión (1 = urgencias) |
| sort_order | SMALLINT | |
| status | VARCHAR(10) | `PlanItemStatus` |
| source_finding_ids | JSON NULL | ids de `odontogram_findings` que la originan |
| dentist_id | FK users NULL | |
| done_at | DATETIME NULL | |
| timestamps | | |
Índices: `(treatment_plan_id, sort_order)`, `(status)`.

**`quotes`** (presupuesto = foto versionada del plan)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| number | VARCHAR(14) | `PR-2026-0001` |
| version | SMALLINT | 1, 2… |
| treatment_plan_id | FK treatment_plans | |
| patient_id | FK patients | |
| price_list_id | FK price_lists | |
| status | VARCHAR(12) | `QuoteStatus` |
| valid_from | DATE | hoy (Lima) |
| valid_until | DATE | valid_from + `quote_validity_days` |
| subtotal | DECIMAL(12,2) | Σ líneas |
| discount_type | VARCHAR(8) | `DiscountType` |
| discount_value | DECIMAL(12,2) | % (0–100) o S/ |
| discount_total | DECIMAL(12,2) | |
| total | DECIMAL(12,2) | subtotal − discount_total (≥ 0) |
| paid_total | DECIMAL(12,2) | desnormalizado desde `payment_allocations` |
| notes_for_patient | TEXT NULL | |
| internal_notes | TEXT NULL | |
| include_odontogram_in_pdf | BOOLEAN | default true |
| sent_at | DATETIME NULL | |
| accepted_at | DATETIME NULL | |
| accepted_by_name | VARCHAR(150) NULL | |
| accepted_by_document | VARCHAR(15) NULL | |
| accepted_relationship | VARCHAR(20) NULL | `patient`, `guardian`, `representative` |
| signature_path | VARCHAR(255) NULL | PNG de firma manuscrita (opcional) |
| signed_pdf_path | VARCHAR(255) NULL | |
| signed_pdf_sha256 | CHAR(64) NULL | |
| rejected_at | DATETIME NULL | |
| reject_reason | VARCHAR(255) NULL | |
| created_by | FK users | |
| timestamps | | |
Índices: **único `(number, version)`**, `(patient_id, status)`, `(status, valid_until)`.

**`quote_items`**
Columnas: `id` PK · `quote_id` FK (cascade) · `treatment_plan_item_id` FK NULL · `service_id` FK · `description` VARCHAR(255) · `teeth` JSON NULL · `surfaces` JSON NULL · `quantity` DECIMAL(10,2) · `unit_price` DECIMAL(12,2) · `line_subtotal` DECIMAL(12,2) · `discount_amount` DECIMAL(12,2) · `line_total` DECIMAL(12,2) · `igv_affectation` VARCHAR(2) · `sort_order` SMALLINT · `timestamps`

**`clinical_notes`** (evolución)
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients | |
| appointment_id | FK appointments NULL | |
| treatment_plan_id | FK treatment_plans NULL | |
| author_id | FK users | |
| kind | VARCHAR(15) | `evolution`, `diagnosis`, `plan`, `admin` |
| body | TEXT | 1–10 000 caracteres |
| teeth | JSON NULL | |
| signed_at | DATETIME NULL | al firmar queda bloqueada |
| addendum_of_id | FK clinical_notes NULL | corrección posterior |
| timestamps | | |
Índices: `(patient_id, created_at)`.

**`performed_procedures`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients | |
| appointment_id | FK appointments NULL | |
| treatment_plan_item_id | FK treatment_plan_items NULL | |
| service_id | FK services | |
| teeth | JSON NULL | |
| surfaces | JSON NULL | |
| quantity | DECIMAL(10,2) | |
| performed_by | FK users | |
| performed_on | DATE | fecha Lima (base del recall) |
| performed_at | DATETIME | UTC |
| notes | TEXT NULL | |
| voided_at, voided_by, void_reason | | anulación |
| timestamps | | |
Índices: `(patient_id, performed_on)`, `(performed_by, performed_on)`.

### 2.8 Recall y mensajería

**`recalls`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients | |
| reason | VARCHAR(15) | `RecallReason` |
| due_on | DATE | **fecha calculada en Lima con `addMonthsNoOverflow`** |
| due_month | CHAR(7) | `YYYY-MM` de `due_on` (columna generada STORED) |
| priority | VARCHAR(6) | `normal` / `high` |
| status | VARCHAR(10) | `RecallStatus` |
| attempts | TINYINT | avisos enviados (0–3) |
| next_contact_on | DATE NULL | siguiente aviso (día 0 / +20 / +65) |
| last_contacted_at | DATETIME NULL | |
| source_procedure_id | FK performed_procedures NULL | |
| appointment_id | FK appointments NULL | cita que lo cumple |
| notes | VARCHAR(500) NULL | |
| created_by | FK users NULL | |
| timestamps | | |
Índices: `(status, due_on)`, `(due_month, status)`, `(patient_id, status)`. Regla: un solo recall `pending/contacted` por `(patient_id, reason)`.

**`contact_logs`**
Columnas: `id` PK · `patient_id` FK · `recall_id` FK NULL · `appointment_id` FK NULL · `quote_id` FK NULL · `channel` VARCHAR(10) · `template_key` VARCHAR(40) NULL · `message_body` TEXT NULL · `outcome` VARCHAR(15) · `user_id` FK users · `contacted_at` DATETIME · `created_at`
Índices: `(patient_id, contacted_at)`, `(recall_id)`, `(user_id, contacted_at)`.

**`message_templates`**
Columnas: `id` PK · `key` VARCHAR(40) UNIQUE · `category` VARCHAR(20) (`recall`, `appointment`, `quote`, `birthday`, `payment`, `post_care`) · `name` VARCHAR(80) · `body` TEXT (≤ 1000) · `default_body` TEXT · `is_active` BOOLEAN · `timestamps`
Variables permitidas: `{paciente} {clinica} {fecha} {hora} {servicio} {doctor} {codigo} {monto} {enlace}`. Claves sembradas: `appointment_confirmation`, `appointment_reminder`, `recall_notice_1`, `recall_notice_2`, `recall_notice_3`, `quote_follow_up`, `birthday`, `payment_reminder`, `post_care`, `online_booking_received`, `online_booking_confirmed`, `online_booking_rejected`, `portal_otp`, `portal_magic_link` (v1.1).

### 2.9 Caja y cobros

**`cash_sessions`**
Columnas: `id` PK · `opened_by` FK users · `opened_at` DATETIME · `open_marker` TINYINT NULL (1 si open) · `opening_amount` DECIMAL(12,2) · `closed_by` FK users NULL · `closed_at` DATETIME NULL · `expected_cash` DECIMAL(12,2) NULL · `counted_cash` DECIMAL(12,2) NULL · `difference` DECIMAL(12,2) NULL · `totals_by_method` JSON NULL · `status` VARCHAR(6) · `notes` TEXT NULL · `timestamps`
Regla: una sola sesión `open` a la vez: índice único `(open_marker)`; `open_marker = 1` mientras está abierta y `NULL` al cerrar (mismo truco que `odontograms.active_marker`).

**`payments`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| number | VARCHAR(16) UNIQUE | `RC-2026-000001` (recibo interno, no tributario) |
| patient_id | FK patients | |
| cash_session_id | FK cash_sessions NULL | obligatorio si `cash` |
| amount | DECIMAL(12,2) | > 0 |
| method | VARCHAR(10) | `PaymentMethod` |
| reference | VARCHAR(40) NULL | nº de operación (obligatorio en transfer/yape/plin/card) |
| paid_at | DATETIME | UTC |
| status | VARCHAR(6) | `PaymentStatus` |
| voided_at, voided_by, void_reason | | |
| notes | VARCHAR(255) NULL | |
| received_by | FK users | |
| timestamps | | |
Índices: `(patient_id, paid_at)`, `(paid_at, method)`, `(cash_session_id)`.

**`payment_allocations`**
Columnas: `id` PK · `payment_id` FK (cascade) · `quote_id` FK quotes NULL · `sales_document_id` FK sales_documents NULL · `amount` DECIMAL(12,2) > 0 · `created_by` · `timestamps`
CHECK lógico: exactamente uno de `quote_id`/`sales_document_id`. **Saldo a favor del paciente** = Σ pagos vigentes − Σ asignaciones. Así un cobro asignado nunca aparece como anticipo (corrige el defecto observado).

### 2.10 Comprobantes electrónicos (diseño, sin integración real)

**`document_series`**
Columnas: `id` PK · `document_type` CHAR(2) (`01`/`03`/`07`) · `applies_to` CHAR(2) NULL (para NC: `01` o `03`) · `series` CHAR(4) · `next_number` INT UNSIGNED · `is_default` BOOLEAN · `is_active` BOOLEAN · `timestamps`
Único `(document_type, series)`. Formato: factura `F` + 3 alfanum (`F001`), boleta `B` + 3 (`B001`), NC de factura `F` (`FC01`), NC de boleta `B` (`BC01`).

**`sales_documents`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| document_type | CHAR(2) | `SalesDocumentType` |
| series | CHAR(4) | |
| number | INT UNSIGNED NULL | se asigna **al emitir** |
| full_number | VARCHAR(13) NULL | generado: `F001-00000123` |
| status | VARCHAR(8) | `SalesDocumentStatus` |
| issue_date | DATE NULL | fecha Lima al emitir |
| issued_at | DATETIME NULL | UTC |
| due_date | DATE NULL | si crédito |
| payment_terms | VARCHAR(8) | `cash` (contado) / `credit` |
| currency | CHAR(3) | `PEN` |
| patient_id | FK patients NULL | |
| quote_id | FK quotes NULL | origen |
| customer_document_type | VARCHAR(10) | snapshot al crear borrador |
| customer_document_number | VARCHAR(15) NULL | |
| customer_name | VARCHAR(200) | snapshot (nunca vacío) |
| customer_address | VARCHAR(255) NULL | obligatorio en factura |
| customer_email | VARCHAR(150) NULL | |
| taxable_amount | DECIMAL(12,2) | op. gravadas (sin IGV) |
| exempt_amount | DECIMAL(12,2) | op. exoneradas |
| unaffected_amount | DECIMAL(12,2) | op. inafectas |
| discount_total | DECIMAL(12,2) | |
| igv_amount | DECIMAL(12,2) | |
| total | DECIMAL(12,2) | |
| amount_in_words | VARCHAR(255) | "CIENTO VEINTE CON 00/100 SOLES" |
| paid_total | DECIMAL(12,2) | |
| related_document_id | FK sales_documents NULL | NC → documento afectado |
| credit_note_reason | CHAR(2) NULL | `CreditNoteReason` |
| credit_note_description | VARCHAR(255) NULL | |
| einvoicing_driver | VARCHAR(30) | snapshot del driver activo al emitir (`fake`, `nubefact`…) |
| einvoicing_environment | VARCHAR(10) | snapshot `test` / `production`; con `test` el PDF muestra la leyenda de modo prueba |
| sunat_status | VARCHAR(10) | `SunatStatus`, default `not_sent` |
| sunat_code | VARCHAR(10) NULL | código de respuesta |
| sunat_message | VARCHAR(500) NULL | |
| sunat_hash | VARCHAR(100) NULL | digest value |
| xml_path, cdr_path, pdf_path | VARCHAR(255) NULL | |
| external_id | VARCHAR(80) NULL | id en el OSE/PSE |
| notes | TEXT NULL | |
| created_by, issued_by | FK users | |
| timestamps | | |
Índices: **único `(series, number)`**, `(patient_id, issue_date)`, `(status, sunat_status)`, `(issue_date)`.

**`sales_document_items`**
Columnas: `id` PK · `sales_document_id` FK (cascade) · `quote_item_id` FK NULL · `service_id` FK NULL · `description` VARCHAR(255) · `unit_code` VARCHAR(3) (`ZZ`) · `quantity` DECIMAL(12,3) · `unit_value` DECIMAL(12,2) (sin IGV) · `unit_price` DECIMAL(12,2) (con IGV) · `discount_amount` DECIMAL(12,2) · `igv_affectation` VARCHAR(2) · `igv_rate` DECIMAL(5,2) · `line_value` DECIMAL(12,2) (sin IGV) · `igv_amount` DECIMAL(12,2) · `line_total` DECIMAL(12,2) (con IGV) · `sort_order` · `timestamps`

**`electronic_submissions`** (bitácora de envíos al futuro OSE/PSE)
Columnas: `id` PK · `sales_document_id` FK · `integration_setting_id` FK integration_settings · `provider` VARCHAR(30) (driver: `fake`, `nubefact`, …) · `environment` VARCHAR(10) · `operation` VARCHAR(15) (`send`, `status`, `void`) · `request_payload` JSON · `response_payload` JSON NULL · `http_status` SMALLINT NULL · `result` VARCHAR(10) · `attempt` TINYINT · `created_at`

### 2.11 Integraciones (proveedores intercambiables)

**`integration_settings`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| kind | VARCHAR(25) | `IntegrationKind` |
| driver | VARCHAR(30) | `einvoicing`: `fake` (por defecto), `nubefact`, `generic_ubl_ose`… · `whatsapp_messaging`: `assisted` (por defecto), `whatsapp_cloud`, `fake` |
| display_name | VARCHAR(80) | |
| environment | VARCHAR(10) | `IntegrationEnvironment` |
| credentials | TEXT NULL | cast `encrypted:array` (APP_KEY); nunca se devuelve en claro a la UI |
| settings | JSON NULL | opciones no secretas (endpoint, serie de prueba, `simulate` del driver fake, nombre de plantilla…) |
| is_active | BOOLEAN | |
| active_marker | TINYINT NULL | 1 si activo → **único `(kind, active_marker)`**: un solo proveedor activo por tipo |
| last_tested_at | DATETIME NULL | |
| last_test_ok | BOOLEAN NULL | |
| last_test_message | VARCHAR(255) NULL | |
| created_by, updated_by | FK users | |
| timestamps | | |
Regla: pasar a `environment = production` exige `last_test_ok = true` en las últimas 24 h. Los drivers declaran sus campos de credenciales (`credentialFields()`); el driver `fake` no se puede activar en `production` para `whatsapp_messaging`.

### 2.12 Portal de pacientes

**`patient_login_challenges`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients (cascade) | solo se crea si documento + fecha de nacimiento coinciden |
| method | VARCHAR(12) | `PortalLoginMethod` |
| channel | VARCHAR(10) | `PortalChannel` |
| destination_masked | VARCHAR(60) | `••• ••• 321` / `l***@gmail.com` (paciente o apoderado si es menor) |
| code_hash | CHAR(64) NULL | HMAC-SHA256 del código de 6 dígitos con APP_KEY |
| token_hash | CHAR(64) NULL UNIQUE | SHA-256 del token del enlace mágico (64 caracteres) |
| status | VARCHAR(10) | `LoginChallengeStatus` |
| attempts | TINYINT | intentos de código fallidos |
| max_attempts | TINYINT | copia de `clinics.portal_otp_max_attempts` |
| expires_at | DATETIME | UTC |
| verified_at | DATETIME NULL | |
| delivery_status | VARCHAR(16) | `DeliveryStatus` |
| delivered_by | FK users NULL | recepcionista que lo envió (driver `assisted`) |
| ip | VARCHAR(45) | |
| user_agent | VARCHAR(255) NULL | |
| timestamps | | |
Índices: `(patient_id, created_at)`, `(status, expires_at)`, `(delivery_status)`. Purga diaria de registros con más de 30 días.

**`patient_update_requests`**
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| patient_id | FK patients | |
| changes | JSON | `{ "first_names": {"old":"…","new":"…"}, … }` solo campos de identidad |
| status | VARCHAR(10) | `UpdateRequestStatus` |
| patient_comment | VARCHAR(500) NULL | |
| reviewed_by | FK users NULL | |
| reviewed_at | DATETIME NULL | |
| reject_reason | VARCHAR(255) NULL | |
| ip | VARCHAR(45) | |
| timestamps | | |
Índices: `(status, created_at)`, `(patient_id)`. Un solo `pending` por paciente.

## 3. Reglas de integridad transversales

1. Correlativos (`sequences`, `document_series.next_number`) solo se incrementan dentro de una transacción con `lockForUpdate()`; un número asignado nunca se reutiliza (si la transacción falla, no se consumió).
2. `appointments`: invariante de no solape (ver 2.5) garantizado por `AppointmentBookingService` (único punto de escritura de fechas/profesional/sillón).
3. `odontogram_findings` y `performed_procedures`: append-only; correcciones por anulación con motivo.
4. `quotes` aceptados, `sales_documents` emitidos y `payments` son inmutables (solo anulación con motivo y auditoría).
5. Totales (`subtotal`, `total`, `igv_amount`, `paid_total`) siempre se recalculan en servidor; el valor enviado por el cliente se ignora.
6. Toda FK hacia datos clínicos/financieros usa `restrictOnDelete()`.
7. Credenciales de integraciones solo en `integration_settings.credentials` (cifradas); nunca en logs, auditoría ni respuestas.
8. Todo acceso del portal se filtra por `patient_id = auth('patient')->id()`; ninguna consulta del portal recibe ids de paciente desde la petición.
9. Un presupuesto (`quotes`) no puede generarse si alguna línea del plan tiene `unit_price` NULL.

## 4. Diagrama entidad-relación

```mermaid
erDiagram
    clinics ||--o{ users : "configura"
    users ||--o{ professional_schedules : tiene
    users ||--o{ schedule_exceptions : tiene
    rooms ||--o{ professional_schedules : usa
    rooms ||--o{ appointments : aloja
    users ||--o{ appointments : atiende
    patients ||--o{ appointments : reserva
    services ||--o{ appointments : motivo
    appointments ||--o{ appointment_plan_items : incluye
    treatment_plan_items ||--o{ appointment_plan_items : "se agenda en"
    appointments ||--o| online_booking_requests : "nace de"
    patients ||--|| medical_histories : tiene
    patients ||--o{ patient_files : adjunta
    price_lists ||--o{ service_prices : define
    services ||--o{ service_prices : "tiene precio"
    service_categories ||--o{ services : agrupa
    price_lists ||--o{ patients : "aplica a"
    patients ||--o{ odontograms : tiene
    odontograms ||--o{ odontogram_findings : registra
    minsa_findings ||--o{ odontogram_findings : tipifica
    minsa_findings ||--o{ finding_service_rules : sugiere
    services ||--o{ finding_service_rules : "servicio sugerido"
    patients ||--o{ treatment_plans : tiene
    odontograms ||--o{ treatment_plans : origina
    treatment_plans ||--o{ treatment_plan_items : contiene
    services ||--o{ treatment_plan_items : "es"
    treatment_plans ||--o{ quotes : versiona
    quotes ||--o{ quote_items : contiene
    treatment_plan_items ||--o{ quote_items : "copia de"
    patients ||--o{ clinical_notes : evoluciona
    appointments ||--o{ clinical_notes : documenta
    patients ||--o{ performed_procedures : recibe
    treatment_plan_items ||--o{ performed_procedures : "se realiza en"
    performed_procedures ||--o{ odontogram_findings : resuelve
    performed_procedures ||--o{ recalls : genera
    patients ||--o{ recalls : tiene
    recalls ||--o{ contact_logs : registra
    patients ||--o{ contact_logs : contactado
    message_templates ||--o{ contact_logs : usa
    patients ||--o{ payments : paga
    cash_sessions ||--o{ payments : agrupa
    payments ||--o{ payment_allocations : "se asigna"
    quotes ||--o{ payment_allocations : recibe
    sales_documents ||--o{ payment_allocations : recibe
    document_series ||--o{ sales_documents : numera
    patients ||--o{ sales_documents : cliente
    quotes ||--o{ sales_documents : origen
    sales_documents ||--o{ sales_document_items : contiene
    sales_documents ||--o{ sales_documents : "NC afecta"
    sales_documents ||--o{ electronic_submissions : envia
    users ||--o{ audit_logs : genera
    patients ||--o{ audit_logs : "actua en portal"
    integration_settings ||--o{ electronic_submissions : usa
    patients ||--o{ patient_login_challenges : solicita
    users ||--o{ patient_login_challenges : "entrega (asistido)"
    patients ||--o{ patient_update_requests : pide
    users ||--o{ patient_update_requests : revisa

    patients {
        bigint id PK
        varchar clinical_record_number UK
        varchar document_type
        varchar document_number
        varchar first_names
        varchar paternal_surname
        date birth_date
        varchar phone_e164
        varchar status
    }
    appointments {
        bigint id PK
        char public_code UK
        bigint patient_id FK
        bigint dentist_id FK
        bigint room_id FK
        datetime starts_at "UTC"
        datetime ends_at "UTC"
        varchar status
        varchar source
    }
    odontograms {
        bigint id PK
        bigint patient_id FK
        smallint version
        varchar type
        varchar status
        varchar dentition
    }
    odontogram_findings {
        bigint id PK
        bigint odontogram_id FK
        varchar finding_code FK
        tinyint tooth
        tinyint tooth_to
        json surfaces
        varchar condition
        varchar abbreviation
        json stroke
        datetime voided_at
    }
    minsa_findings {
        varchar code PK
        varchar numeral
        varchar name
        json abbreviations
        varchar marking_type
        varchar color_rule
        boolean is_custom
    }
    treatment_plan_items {
        bigint id PK
        bigint treatment_plan_id FK
        bigint service_id FK
        json teeth
        decimal quantity
        decimal unit_price
        decimal subtotal
        varchar status
    }
    quotes {
        bigint id PK
        varchar number
        smallint version
        varchar status
        date valid_from
        date valid_until
        decimal total
    }
    payments {
        bigint id PK
        varchar number UK
        decimal amount
        varchar method
        datetime paid_at
        varchar status
    }
    sales_documents {
        bigint id PK
        char document_type
        char series
        int number
        varchar status
        varchar sunat_status
        decimal igv_amount
        decimal total
    }
    integration_settings {
        bigint id PK
        varchar kind
        varchar driver
        varchar environment
        text credentials "cifrado"
        tinyint active_marker
    }
    patient_login_challenges {
        bigint id PK
        bigint patient_id FK
        varchar method
        varchar channel
        char code_hash
        char token_hash UK
        varchar status
        tinyint attempts
        datetime expires_at "UTC"
    }
    patient_update_requests {
        bigint id PK
        bigint patient_id FK
        json changes
        varchar status
        bigint reviewed_by FK
    }
    recalls {
        bigint id PK
        bigint patient_id FK
        varchar reason
        date due_on
        char due_month
        varchar status
        tinyint attempts
    }
```

## 5. Seeds obligatorios

| Seeder | Contenido |
|---|---|
| `RolesAndPermissionsSeeder` | 3 roles + permisos de especificación §3.2 (incluye `appointments.view_own`, `tax_settings.manage`, `integrations.manage`, `portal.manage`, `patient_update_requests.review`, `portal_codes.deliver`) |
| `ClinicSeeder` | fila única con valores por defecto (Lima, PEN, IGV 18 %) |
| `MinsaFindingsSeeder` | lee `database/data/minsa_hallazgos.json` (copia de `seeds/minsa_hallazgos.json`) → 38 filas + `extraccion_indicada` |
| `ServiceCatalogSeeder` | categorías + servicios; lista **Normal** con precios conocidos: Resina simple (caries de esmalte) **S/ 120.00**, Resina compuesta (caries de dentina) **S/ 160.00**, Endodoncia (compromiso pulpar) **S/ 550.00**, Radiografía periapical **S/ 15.00** `per_unit`. **Resto con `price = NULL` (sin precio definido): no hay precio por defecto ni 0.00 implícito; se editan en el catálogo.** |
| `FindingServiceRulesSeeder` | mapeo de §2.6 |
| `MessageTemplatesSeeder` | plantillas por defecto (texto propio) |
| `DocumentSeriesSeeder` | `F001`, `B001`, `FC01` (NC→01), `BC01` (NC→03), `next_number = 1` |
| `IntegrationSettingsSeeder` | `einvoicing` → driver `fake`, ambiente `test`, activo · `whatsapp_messaging` → driver `assisted`, activo |
| `HolidaysSeeder` | feriados nacionales Perú 2026–2027 en `schedule_exceptions` |
| `DemoSeeder` (solo local) | 2 odontólogos, 1 asistente, 2 sillones, 60 pacientes ficticios con DNI de prueba, citas, planes |
