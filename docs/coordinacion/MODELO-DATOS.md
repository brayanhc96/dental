# Modelo de datos (ERD)

> Fuente de verdad del esquema. Claude Code completa el diagrama Mermaid tras leer `/docs` y antes de la primera migración. Se actualiza en cada migración nueva.

```mermaid
erDiagram
  PLACEHOLDER {
    string pendiente_aprobacion "ERD y lista de migraciones en primera sesión Claude Code"
  }
```

**Estado:** borrador vacío — esperando aprobación humana del modelo (ver `AGENTS.md` §9).

---

## Propuesta F1-00 (Claude Code, 2026-10-09) — **pendiente de aprobación**

### 1. Base y capa de cambios

- **Base:** `docs/especificacion/modelo_datos.md` v1.1 (fuente principal de columnas, tipos, enums, índices y reglas de integridad). Este archivo **no repite** cada columna: lista entidades, relaciones y lo que **cambia o se agrega**.
- **Δ1 — Multi-clínica (SaaS):** `modelo_datos.md` es de un solo consultorio. Se agrega `clinic_id BIGINT FK clinics (restrict)` + índice a **todas** las tablas de negocio, con global scope `BelongsToClinic` (trait) que filtra y rellena `clinic_id` desde el usuario autenticado (o desde el paciente en el portal). Catálogos globales sin `clinic_id`: `minsa_findings`, `icd10_codes`, `ubigeos`, tablas Spatie y tablas de sistema de Laravel.
- **Δ2 — Índices únicos por clínica:** los únicos de negocio pasan a llevar `clinic_id` delante: `patients (clinic_id, document_type, document_number)`, `patients (clinic_id, clinical_record_number)`, `rooms (clinic_id, name)`, `services (clinic_id, code)`, `price_lists (clinic_id, name)`, `service_categories (clinic_id, name)`, `message_templates (clinic_id, key)`, `document_series (clinic_id, document_type, series)`, `sales_documents (clinic_id, series, number)`, `quotes (clinic_id, number, version)`, `treatment_plans (clinic_id, number)`, `payments (clinic_id, number)`, `cash_sessions (clinic_id, open_marker)`, `integration_settings (clinic_id, kind, active_marker)`, `sequences` PK `(clinic_id, key)`, `idempotency_keys` PK `(clinic_id, scope, key)`. `odontograms (patient_id, active_marker)` ya es único por paciente. `users.email` sigue **único global** (login por correo; 1 usuario = 1 clínica).
- **Δ3 — Usuarios:** `users.clinic_id` (un usuario pertenece a una clínica; sin tabla de membresías N:M ni *teams* de Spatie). Se agregan `pin_hash VARCHAR(255) NULL`, `pin_set_at DATETIME NULL` (PIN opcional). Se **reemplaza** `can_view_clinical` por el permiso directo `clinical.view` (un solo mecanismo: Spatie) — ver ADR.
- **Δ4 — Roles:** 4 roles Spatie globales: `admin`, `dentist`, `receptionist`, `assistant` (spec tenía 3: su `assistant` = nuestro `receptionist`). Permisos directos asignables: `clinical.view` («ve historiales») y `appointments.view_all` («ve todas las agendas»).
- **Δ5 — Tablas nuevas** (no están en `modelo_datos.md`, las exige `COMPARTIDO.md` §4–§7): `trusted_devices`, `icd10_codes`, `clinical_note_diagnoses`, `ubigeos`, `prescriptions`, `prescription_items`, `consent_templates`, `patient_consents`.
- **Δ6 — Cifrado (Ley 29733):** casts `encrypted` (columna `TEXT`) en `medical_histories.current_illnesses`, `current_medications`, `allergies`, `conditions_other`; `clinical_notes.body`; `prescription_items.instructions`. No se cifran documento, nombres ni teléfono (necesitan búsqueda/único).
- **Δ7 — Auditoría de lectura:** `audit_logs` registra también `clinical_record.viewed` (abrir HC, odontograma, notas). Sin cambio de columnas.
- **Fuera de F1 (sin tabla aún):** `branches` (multi-sede; `modelo_datos` lo excluye), planes/feature flags SaaS, inventario, importación Excel.

### 2. Tablas nuevas (detalle)

| Tabla | Columnas clave | Notas |
|---|---|---|
| `trusted_devices` | id, clinic_id, token_hash CHAR(64) UNIQUE, name VARCHAR(80), created_by FK users, last_used_at, revoked_at NULL, timestamps | PC habilitada tras un login completo; solo en ella se permite «cambiar de usuario con PIN». Cookie httpOnly firmada con el token. |
| `ubigeos` | code CHAR(6) PK, department, province, district | Catálogo INEI (global). **Necesita archivo fuente oficial.** |
| `icd10_codes` | code VARCHAR(7) PK, description VARCHAR(255), chapter VARCHAR(10) NULL, is_active | CIE-10 importable (global). **Necesita archivo fuente oficial.** |
| `clinical_note_diagnoses` | id, clinic_id, clinical_note_id FK, patient_id FK, icd10_code FK, type VARCHAR(12) (`presumptive`/`definitive`/`repeat`), teeth JSON NULL, created_by, timestamps | Diagnóstico CIE-10 por evolución; append-only como `clinical_notes`. |
| `prescriptions` | id, clinic_id, number VARCHAR(14) (`RX-2026-0001`, sequence), patient_id FK, dentist_id FK, appointment_id FK NULL, status (`draft`/`issued`/`voided`), issued_on DATE NULL, prescriber_snapshot JSON (nombre, COP, RNE), notes TEXT NULL, pdf_path NULL, voided_at/by/void_reason, timestamps | Inmutable al emitir. |
| `prescription_items` | id, clinic_id, prescription_id FK cascade, drug_name VARCHAR(150), presentation VARCHAR(100) NULL, dose VARCHAR(100), frequency VARCHAR(100), duration VARCHAR(60) NULL, quantity VARCHAR(30) NULL, instructions TEXT (cifrado) NULL, sort_order | Texto libre (sin catálogo de medicamentos en F1). |
| `consent_templates` | id, clinic_id, key VARCHAR(40), name VARCHAR(120), body TEXT, default_body TEXT, is_active, timestamps | Único `(clinic_id, key)`. Textos propios; **formatos los confirma la clínica** (spec §8.2-10). |
| `patient_consents` | id, clinic_id, patient_id FK, consent_template_id FK, treatment_plan_id FK NULL, body_snapshot TEXT, generated_pdf_path, signed_file_id FK patient_files NULL, signed_on DATE NULL, signer_name, signer_document, signer_relationship, created_by, timestamps | El escaneo firmado se sube como `patient_files` (`category = consent`). |

### 3. ERD (entidades y claves; columnas completas en `docs/especificacion/modelo_datos.md` + §2)

```mermaid
erDiagram
    clinics ||--o{ users : emplea
    clinics ||--o{ trusted_devices : habilita
    clinics ||--o{ patients : atiende
    clinics ||--o{ rooms : tiene
    clinics ||--o{ clinic_hours : abre
    clinics ||--o{ services : ofrece
    clinics ||--o{ price_lists : define
    clinics ||--o{ message_templates : usa
    clinics ||--o{ consent_templates : usa
    clinics ||--o{ document_series : numera
    clinics ||--o{ integration_settings : configura
    clinics ||--o{ sequences : correlativos
    clinics ||--o{ audit_logs : registra

    users ||--o{ professional_schedules : tiene
    users ||--o{ schedule_exceptions : tiene
    rooms ||--o{ professional_schedules : usa
    rooms ||--o{ schedule_exceptions : bloquea

    service_categories ||--o{ services : agrupa
    services ||--o{ service_prices : "tiene precio"
    price_lists ||--o{ service_prices : define
    price_lists ||--o{ patients : "aplica a"

    ubigeos ||--o{ patients : ubica
    users ||--o{ patients : "odontologo principal"
    patients ||--|| medical_histories : anamnesis
    patients ||--o{ patient_files : adjunta

    patients ||--o{ appointments : reserva
    users ||--o{ appointments : atiende
    rooms ||--o{ appointments : aloja
    services ||--o{ appointments : motivo
    appointments ||--o{ appointment_plan_items : incluye
    treatment_plan_items ||--o{ appointment_plan_items : "se agenda en"
    appointments ||--o| online_booking_requests : "nace de"

    patients ||--o{ odontograms : tiene
    odontograms ||--o{ odontogram_findings : registra
    minsa_findings ||--o{ odontogram_findings : tipifica
    minsa_findings ||--o{ finding_service_rules : sugiere
    services ||--o{ finding_service_rules : "servicio sugerido"

    patients ||--o{ treatment_plans : tiene
    odontograms ||--o{ treatment_plans : origina
    treatment_plans ||--o{ treatment_plan_items : contiene
    services ||--o{ treatment_plan_items : es
    treatment_plans ||--o{ quotes : versiona
    price_lists ||--o{ quotes : precio
    quotes ||--o{ quote_items : contiene
    treatment_plan_items ||--o{ quote_items : "copia de"

    patients ||--o{ clinical_notes : evoluciona
    appointments ||--o{ clinical_notes : documenta
    clinical_notes ||--o{ clinical_note_diagnoses : diagnostica
    icd10_codes ||--o{ clinical_note_diagnoses : codifica
    patients ||--o{ performed_procedures : recibe
    treatment_plan_items ||--o{ performed_procedures : "se realiza en"
    performed_procedures ||--o{ odontogram_findings : resuelve

    patients ||--o{ prescriptions : recibe
    users ||--o{ prescriptions : prescribe
    prescriptions ||--o{ prescription_items : contiene
    patients ||--o{ patient_consents : firma
    consent_templates ||--o{ patient_consents : genera
    patient_files ||--o| patient_consents : escaneo

    performed_procedures ||--o{ recalls : genera
    patients ||--o{ recalls : tiene
    recalls ||--o{ contact_logs : registra
    patients ||--o{ contact_logs : contactado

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
    integration_settings ||--o{ electronic_submissions : usa

    patients ||--o{ patient_login_challenges : solicita
    patients ||--o{ patient_update_requests : pide
    users ||--o{ audit_logs : genera

    clinics {
        bigint id PK
        varchar trade_name
        char ruc "nullable"
        char ubigeo
        varchar timezone "America/Lima"
        char currency "PEN"
        varchar ipress_code "nuevo, nullable"
        json settings
    }
    users {
        bigint id PK
        bigint clinic_id FK
        varchar email UK
        varchar cop_number
        char agenda_color
        varchar pin_hash "nuevo, nullable"
        boolean is_active
    }
    trusted_devices {
        bigint id PK
        bigint clinic_id FK
        char token_hash UK
        datetime last_used_at
        datetime revoked_at
    }
    patients {
        bigint id PK
        bigint clinic_id FK
        varchar clinical_record_number
        varchar document_type
        varchar document_number
        varchar first_names
        varchar paternal_surname
        date birth_date
        varchar phone_e164
        char ubigeo FK
        bigint price_list_id FK
        bigint primary_dentist_id FK
        varchar status
    }
    medical_histories {
        bigint id PK
        bigint clinic_id FK
        bigint patient_id FK "UK"
        text allergies "cifrado"
        json conditions
        json ohis
    }
    appointments {
        bigint id PK
        bigint clinic_id FK
        char public_code UK
        bigint patient_id FK
        bigint dentist_id FK
        bigint room_id FK
        datetime starts_at "UTC"
        datetime ends_at "UTC"
        varchar status
    }
    minsa_findings {
        varchar code PK
        varchar numeral
        json abbreviations
        varchar marking_type
        varchar color_rule
        boolean is_custom
    }
    odontograms {
        bigint id PK
        bigint clinic_id FK
        bigint patient_id FK
        smallint version
        varchar type
        varchar status
        tinyint active_marker
        varchar dentition
    }
    odontogram_findings {
        bigint id PK
        bigint clinic_id FK
        bigint odontogram_id FK
        varchar finding_code FK
        tinyint tooth
        tinyint tooth_to
        json surfaces
        varchar condition
        json stroke
        datetime voided_at
    }
    treatment_plans {
        bigint id PK
        bigint clinic_id FK
        varchar number
        bigint patient_id FK
        bigint odontogram_id FK
        varchar status
    }
    treatment_plan_items {
        bigint id PK
        bigint clinic_id FK
        bigint treatment_plan_id FK
        bigint service_id FK
        json teeth
        decimal quantity
        decimal unit_price "nullable"
        decimal subtotal
        varchar status
    }
    quotes {
        bigint id PK
        bigint clinic_id FK
        varchar number
        smallint version
        varchar status
        decimal total
        decimal paid_total
    }
    clinical_notes {
        bigint id PK
        bigint clinic_id FK
        bigint patient_id FK
        bigint author_id FK
        text body "cifrado"
        datetime signed_at
    }
    clinical_note_diagnoses {
        bigint id PK
        bigint clinic_id FK
        bigint clinical_note_id FK
        varchar icd10_code FK
        varchar type
    }
    prescriptions {
        bigint id PK
        bigint clinic_id FK
        varchar number
        bigint patient_id FK
        bigint dentist_id FK
        varchar status
        json prescriber_snapshot
    }
    patient_consents {
        bigint id PK
        bigint clinic_id FK
        bigint patient_id FK
        bigint consent_template_id FK
        bigint signed_file_id FK
        date signed_on
    }
    payments {
        bigint id PK
        bigint clinic_id FK
        varchar number
        bigint patient_id FK
        bigint cash_session_id FK
        decimal amount
        varchar method
        varchar status
    }
    cash_sessions {
        bigint id PK
        bigint clinic_id FK
        tinyint open_marker
        decimal expected_cash
        decimal counted_cash
        varchar status
    }
    sales_documents {
        bigint id PK
        bigint clinic_id FK
        char document_type
        char series
        int number
        varchar sunat_status
        decimal total
    }
    audit_logs {
        bigint id PK
        bigint clinic_id FK
        varchar actor_type
        bigint user_id FK
        varchar action
        varchar auditable_type
        bigint auditable_id
    }
```

> Las demás tablas (`rooms`, `clinic_hours`, `professional_schedules`, `schedule_exceptions`, `service_categories`, `services`, `price_lists`, `service_prices`, `patient_files`, `appointment_plan_items`, `online_booking_requests`, `idempotency_keys`, `finding_service_rules`, `quote_items`, `performed_procedures`, `recalls`, `contact_logs`, `message_templates`, `payment_allocations`, `document_series`, `sales_document_items`, `electronic_submissions`, `integration_settings`, `patient_login_challenges`, `patient_update_requests`, `sequences`, `prescription_items`, `consent_templates`, `icd10_codes`, `ubigeos`) siguen `modelo_datos.md` / §2 **+ `clinic_id`** (salvo catálogos globales).
> `clinics.ipress_code VARCHAR(8) NULL` es nuevo (COMPARTIDO §6, código RENIPRESS).
> **Aplicado 2026-10-10:** `clinics` + `clinic_id` en `users`, `audit_logs` y `trusted_devices`. Scope `BelongsToClinic`. Sin `branches`. El resto de tablas de negocio recibe `clinic_id` cuando se creen.
> **Aplicado 2026-10-10 (F1-09/F1-10):** `icd10_codes`, `clinical_notes`, `clinical_note_diagnoses`, `odontograms`, `odontogram_findings`. `treatment_plan_id` y `resolved_by_procedure_id` quedan sin FK hasta el plan y los procedimientos.

### 4. Migraciones previstas (orden de ejecución)

Prefijo de fecha real al crearlas; aquí `NNNN` = orden. **Fase** según propuesta de §5 del resumen F1-00 (en `docs/ia/CLAUDE-LOG.md`).

| # | Archivo | Propósito | Fase |
|---|---|---|---|
| 0001 | `create_clinics_table` | Tenant raíz (cols. `modelo_datos` 2.1 + `ipress_code`) | 1 |
| 0002 | `create_users_table` (+ `password_reset_tokens`, `sessions`) | Laravel base + `clinic_id`, COP, color, PIN | 1 |
| 0003 | `create_cache_table`, `create_jobs_table` | Drivers `database` (fallback de Redis / cola) | 1 |
| 0004 | `create_permission_tables` | Spatie (sin teams) | 1 |
| 0005 | `create_trusted_devices_table` | PC de confianza para PIN | 1 |
| 0006 | `create_audit_logs_table` | Solo inserción | 1 |
| 0007 | `create_sequences_table` | Correlativos por clínica | 1 |
| 0008 | `create_rooms_table` | Sillones | 1 |
| 0009 | `create_clinic_hours_table` | Horario del consultorio | 1 |
| 0010 | `create_professional_schedules_table` | Horario por profesional | 1 |
| 0011 | `create_schedule_exceptions_table` | Feriados, vacaciones, bloqueos | 1 |
| 0012 | `create_message_templates_table` | Plantillas wa.me | 1 |
| 0013 | `create_service_categories_table` | Categorías | 1 |
| 0014 | `create_services_table` | Servicios (afectación IGV, recall) | 1 |
| 0015 | `create_price_lists_table` | Listas (Normal, convenios) | 1 |
| 0016 | `create_service_prices_table` | Precio por lista (`NULL` = sin precio) | 1 |
| 0017 | `create_ubigeos_table` | Catálogo INEI | 1 |
| 0018 | `create_patients_table` | Pacientes | 1 |
| 0019 | `create_medical_histories_table` | Anamnesis (cifrada) + IHO-S | 1 |
| 0020 | `create_patient_files_table` | Adjuntos (disco privado) | 1 |
| 0021 | `create_appointments_table` | Citas (sin solape, por servidor) | 1 |
| 0022 | `create_minsa_findings_table` | Catálogo NTS 188 (seed JSON) | 1 |
| 0023 | `create_odontograms_table` | Versiones por paciente | 1 |
| 0024 | `create_treatment_plans_table` | Planes | 1 |
| 0025 | `create_treatment_plan_items_table` | Líneas del plan | 1 |
| 0026 | `create_appointment_plan_items_table` | Pivot cita ↔ línea | 1 |
| 0027 | `create_quotes_table` | Presupuestos versionados | 1 |
| 0028 | `create_quote_items_table` | Líneas del presupuesto | 1 |
| 0029 | `create_performed_procedures_table` | Procedimientos realizados | 1 |
| 0030 | `create_odontogram_findings_table` | Hallazgos (append-only; FK a procedures) | 1 |
| 0031 | `add_treatment_plan_fk_to_odontograms` | `odontograms.treatment_plan_id` FK tras crear `treatment_plans` (rompe el ciclo odontograms ↔ treatment_plans) | 1 |
| 0032 | `create_finding_service_rules_table` | Hallazgo → servicio sugerido | 1 |
| 0033 | `create_icd10_codes_table` | CIE-10 | 1 |
| 0034 | `create_clinical_notes_table` | Evolución (cifrada) | 1 |
| 0035 | `create_clinical_note_diagnoses_table` | Diagnósticos CIE-10 | 1 |
| 0036 | `create_prescriptions_table` + `create_prescription_items_table` | Recetas | 1 |
| 0037 | `create_consent_templates_table` + `create_patient_consents_table` | Consentimientos | 1 |
| 0038 | `create_cash_sessions_table` | Caja | 1 |
| 0039 | `create_payments_table` | Cobros | 1 |
| 0040 | `create_payment_allocations_table` | Imputación (FK `sales_document_id` se añade en 0045) | 1 |
| 0041 | `create_recalls_table` | Controles (due_month generada) | 2 |
| 0042 | `create_contact_logs_table` | Contactos wa.me / llamadas | 2 |
| 0043 | `create_integration_settings_table` | OSE/PSE y WhatsApp intercambiables | 2 |
| 0044 | `create_document_series_table` | Series SUNAT | 2 |
| 0045 | `create_sales_documents_table` + `_items` + `add_sales_document_fk_to_payment_allocations` | Comprobantes (driver `fake`) | 2 |
| 0046 | `create_electronic_submissions_table` | Bitácora OSE | 2 |
| 0047 | `create_online_booking_requests_table` + `create_idempotency_keys_table` | API pública | 3 |
| 0048 | `create_patient_login_challenges_table` + `create_patient_update_requests_table` | Portal de pacientes | 3 |

**Seeders (F1):** `RolesAndPermissionsSeeder` (4 roles), `DemoClinicSeeder`, `MinsaFindingsSeeder` (38 + `extraccion_indicada`; test `count = 38` no custom), `ServiceCatalogSeeder` (4 precios conocidos; resto `NULL`), `FindingServiceRulesSeeder`, `MessageTemplatesSeeder`, `ConsentTemplatesSeeder`, `HolidaysSeeder`, `UbigeoSeeder` y `Icd10Seeder` (cuando haya archivo fuente), `DemoSeeder` (solo local).

### Cambio v2 — respuestas del humano (2026-10-09)

- Δ1, Δ2, Δ3, Δ5, Δ6, Δ7 y la lista de migraciones: **aceptados en enfoque**; falta el «aprobado» explícito antes de M0.
- Δ4 se **ajusta**: `assistant` (asistente dental) **sí** crea/edita marcaciones de odontograma y notas/procedimientos de la atención, **sin borrar** nada y **sin ver montos** (presupuestos, caja, precios). Sin cambio de esquema: se resuelve con permisos Spatie + Policies (ver `DECISIONES.md`).
- El diseño debe permitir una segunda sede / venta SaaS después: `branches` se agregará como migración nueva (`branch_id` nullable) sin romper `clinic_id`.
- Fases de la tabla §4: se mantienen (0041–0046 en F2 con SUNAT solo driver `fake`; 0047–0048 en F3).

### Apéndice — Pantalla sala de espera (TV), 2026-10-12

| Tabla | Notas |
|-------|--------|
| `rooms.short_code` | `VARCHAR(10)` NOT NULL; `UNIQUE(clinic_id, short_code)`; badge en TV (ej. `C-1`) |
| `display_screens` | Pantalla física: `code` (slug URL), `name`, `access_token_hash` (SHA-256), `footer_text`, `poll_interval_seconds`, `voice_enabled`, `is_active` |
| `display_screen_rooms` | PK `(display_screen_id, room_id)` — qué consultorios muestra cada TV |
| `queue_calls` | Llamados append-only: cita, room, paciente, odontólogo, `called_at`, `is_recall`, `display_screen_id` opcional |
| `display_media_items` | Carrusel: `kind` (`image`/`video`/`youtube`), `path` o `external_url`, `sort_order`; `display_screen_id` NULL = toda la clínica |

Permiso nuevo: `display_screens.manage`. Cola en recepción: `appointments.manage` (sin tabla de estados aparte; estados = `AppointmentStatus`).
