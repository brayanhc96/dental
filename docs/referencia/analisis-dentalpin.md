# Análisis de referencia — DentalPin (Python)

> **Origen:** `referencia/clinicareferencia.zip` → proyecto **DentalPin** v2 (`dentalpin-main`).
> **Referencia principal** del producto. Puede haber material adicional en `docs/referencia/` (secundario).
> **No copiar código:** DentalPin es **BSL 1.1**. Implementación propia en Laravel.

## Objetivo de producto: réplica con mejoras

- **Réplica:** mismas áreas, flujos y jerarquía de pantallas que DentalPin (código en `referencia/`, demo en [demo.dentalpin.com](https://demo.dentalpin.com)), hasta donde el alcance y el tiempo lo permitan en cada fase — **no dejar funcionalidad clave sin equivalente** si ya existe en la referencia y está en scope.
- **Mejoras:** Perú (MINSA, ubigeo, COP, IPRESS, Ley 29733), stack acordado (Livewire, Verpex, Redis), y lo que el humano documente en `/docs/mejoras.md`. Las mejoras **suman** o **adaptan**; no recortar la réplica sin decisión en `DECISIONES.md`.
- **Primera pasada de implementación:** la ejecuta **Claude Code con modelo Opus (alto / razonamiento)** — arquitectura, datos, backend y **tantas vistas Livewire/Blade como alcance esa pasada** para acercar el sitio a la referencia. **Cursor** entra después para pulir UX, bugs y refactors pequeños (secuencial, ver `COMPARTIDO.md` §8).
- **Criterio de “listo” en réplica:** un usuario de la demo DentalPin reconoce navegación, módulos instalados por defecto y acciones principales en nuestro entorno (español Perú).

---

## 1. Qué es DentalPin (panorama)

| Capa | Tecnología referencia | Nuestro objetivo |
|------|----------------------|------------------|
| API | FastAPI, async, `/api/v1` | Laravel: rutas web + Livewire (sin SPA API-first obligatoria) |
| BD | **PostgreSQL** (UUID, JSONB) | **MySQL** (UUID `char(36)` o `binary(16)`, columnas `json`) |
| Frontend | **Nuxt 3** (Vue), módulos en `module_layers/` | Blade + Livewire 3 + Tailwind + FullCalendar |
| Auth | JWT en cookies HttpOnly + refresh, RBAC en BD, MFA TOTP opcional | Session + Spatie Permission; MFA en fase posterior si se pide |
| Arquitectura | ~55 módulos instalables (`BaseModule`, Alembic por módulo) | Monolito modular por dominio (`app/Services`, `app/Livewire`); sin marketplace de módulos en MVP |
| IA | Copiloto agentic (herramientas por módulo, RBAC en ejecución) | **Fuera del MVP** Perú (Fase 3+ o nunca, según spec) |
| Despliegue | Docker, Caddy | Verpex: PHP-FPM, MySQL, Redis, Cloudflare |

Demo pública: `admin@demo.clinic` / `demo1234` — útil para validar UX al replicar pantallas.

---

## 2. Núcleo transversal (core, no es un “módulo” de negocio)

- **`app/core/auth`:** `Clinic`, `User`, `ClinicMembership`, `Role`, permisos granulares (`module.action`), roles sistema (admin, dentist, hygienist, assistant, receptionist) + roles custom por clínica.
- **`app/core/plugins`:** descubrimiento, orden topológico por `depends`, install/uninstall, montaje de routers.
- **`app/core/agents`:** infraestructura Copiloto (cola de aprobación, auditoría).
- **`app/core/scheduler`:** APScheduler (recordatorios, tareas).
- **Eventos** entre módulos (handlers transaccionales — ver ADR 0019 en su repo).

**Equivalente Laravel:** multi-tenant `clinic_id`, Spatie roles/permissions, Events/Listeners, Scheduler en cron, **sin** sistema de plugins dinámico al inicio.

---

## 3. Módulos backend (lista completa)

```
accounting_export, activity_journal, agenda, billing, budget, catalog,
clinical_notes, contacts, copilot, documents, expenses, gdpr, imaging_ai,
imaging_viewer, india_gst, integrations, inventory, inventory_reorder,
lab_orders, leads, media, medical_reference, medication_catalog,
migration_import, nav_online, notifications, odontogram, orthodontics,
patient_relationships, patient_segments, patient_timeline, patients,
patients_clinical, payment_gateways, payments, payroll, periodontogram,
prescriptions, purchase_orders, razorpay, recall_reminders, recalls,
reports, schedules, sdi_it, sistema_ts, sms_gateway, staff_attendance,
staff_tasks, supplier_items, supplier_ratings, suppliers, telephony,
treasury, treatment_consumables, treatment_plan, verifactu,
whatsapp_kapso, whatsapp_webhook
```

### 3.1 Instalación automática típica (`auto_install: true`)

Referencia de “clínica estándar” al instalar:

| Módulo | Rol funcional |
|--------|----------------|
| patients | Identidad paciente |
| patients_clinical | Antecedentes, alergias, contacto emergencia (tablas normalizadas) |
| patient_timeline | Línea de tiempo unificada en ficha |
| agenda | Citas, gabinetes/sillones, estados, kanban |
| schedules | Horarios de profesionales / disponibilidad |
| odontogram | Piezas FDI, superficies, tratamientos, historial |
| clinical_notes | Notas clínicas / evolución |
| catalog | Catálogo de tratamientos y precios |
| budget | Presupuestos (enlaces públicos, 2FA en ADR) |
| billing | Facturas (país-específico vía hooks) |
| payments | Cobros, asignación a presupuesto, reembolsos |
| prescriptions | Recetas (inmutables al emitir) |
| media | Archivos / fotos paciente |
| notifications | Notificaciones internas |
| copilot | IA (omitir en MVP Perú salvo decisión explícita) |

El resto es **opcional** (inventario, recalls, WhatsApp, nómina, país ES/IT/IN, etc.).

---

## 4. Modelo de datos (entidades clave para replicar)

### 4.1 Organización y auth

- **clinics:** nombre, tax_id, legal_name, address (JSON), phone, email, **timezone**, **currency**, settings (JSON).
- **users:** email, password, nombre, `professional_id` (colegiado), memberships N:M con clínica.
- **cabinets** (agenda): sillón/gabinete por clínica (nombre, color, orden).

**Perú:** `tax_id` → RUC; `professional_id` → COP; `currency` PEN; `timezone` America/Lima; ampliar con código IPRESS en configuración (spec propia).

### 4.2 Pacientes (`patients`)

- Demografía: nombre, teléfono, email, fecha nacimiento, género.
- Documento: `national_id`, `national_id_type` (dni, nie, passport) → mapear a DNI, CE, pasaporte.
- Dirección JSON, foto, idioma preferido, estado active/archived, `do_not_contact`.
- Facturación opcional: billing_name, billing_tax_id, billing_address, billing_email.

### 4.3 Clínico normalizado (`patients_clinical`)

- `MedicalContext` 1:1 (embarazo, anticoagulantes, tabaco, bruxismo, anestesia…).
- `Allergy` N:1 (nombre, tipo, severidad, reacción).
- Más tablas: medicación habitual, contacto emergencia, tutor legal (ver archivo completo en referencia).

**Laravel:** equivalente a tablas relacionadas, no JSON blob en paciente (alineado con buena práctica y Ley 29733).

### 4.4 Agenda (`agenda`)

- **Appointment:** patient, professional, cabinet_id, start/end (tz), treatment_type, **estados:**  
  `scheduled` → `confirmed` → `checked_in` → `in_treatment` → `completed` | `cancelled` | `no_show`.
- Eventos de cambio de gabinete (auditoría).
- Enlaces a tratamientos / notas según módulo.

**UI referencia:** vista semanal + **kanban** por estado (replicar concepto en Livewire + FullCalendar).

### 4.5 Odontograma (`odontogram`)

- **ToothRecord:** por paciente + número **FDI** (11–48, 51–85), tipo permanente/decidua, condición general, **superficies (JSON)**, notas, marcadores ortodóncicos.
- **Treatment:** acto clínico (`clinical_type`, `scope`: tooth | multi_tooth | global_mouth | global_arch), enlace opcional a catálogo.
- **TreatmentTooth:** piezas involucradas, roles (pilar/póntico…).
- **OdontogramHistory:** auditoría de cambios de estado de pieza.

**Perú:** cruzar con **NTS 188-MINSA/DGIESP-2022** (reemplaza a la RM 272-2019/MINSA) (colores rojo/azul, inicial/evolución) — DentalPin usa lógica propia FDI + tipos clínicos; **no asumir** que coincide 100 % con MINSA sin matriz de equivalencia en spec.

### 4.6 Catálogo y planes

- **catalog:** ítems de tratamiento, precios, duración estimada.
- **treatment_plan:** planes por fases (depende catalog, odontogram, patients).
- **budget:** presupuestos, líneas, estados, enlace público paciente (compliance ADR 0006).

→ **Nuestra Fase 2** (planes + presupuestos + cuotas).

### 4.7 Caja y pagos (`payments`)

- **Payment:** monto, moneda, método (cash, card, bank_transfer, …), fecha, notas.
- **PaymentAllocation:** asignación a presupuesto o “a cuenta”.
- **Refund** con códigos de motivo.

→ **Nuestra Fase 1 “caja básica”:** cobros y métodos; asignación completa a presupuesto puede ser Fase 2.

### 4.8 Recetas y documentos

- **prescriptions:** draft → issued → cancelled; ítems de medicación; snapshot de prescriptor al emitir; **inmutable** tras emisión.
- **documents:** consentimientos, plantillas, firmas (ver módulo).

→ **Fase 1:** DomPDF receta + consentimiento (nuestro stack).

### 4.9 Otros (fases posteriores)

- **inventory**, **purchase_orders**, **suppliers** — inventario Fase 3.
- **recalls**, **recall_reminders**, **leads** — marketing / recall Fase 2.
- **reports**, **treasury**, **expenses** — reporting y finanzas.
- **billing** + **verifactu** / **sdi_it** / **india_gst** — facturación electrónica por país → nuestro `InvoicingService` vacío SUNAT.
- **periodontogram**, **orthodontics**, **imaging_*** — especialidades; no MVP salvo spec.

---

## 5. Frontend (referencia UX)

- Nuxt, i18n multilenguaje, navegación por módulo (`nav.*`, permisos).
- Constantes odontograma: `frontend/app/config/odontogramConstants.ts`, `constants/odontogram.ts`.
- Patrones: `DataListLayout`, gráficos en dashboard, onboarding “puesta en marcha”.
- Manual ES: `docs/user-manual/es/` (pacientes, agenda).

**Replicar:** flujos y jerarquía de pantallas, no componentes Vue.

---

## 6. Seguridad y cumplimiento (referencia)

- RBAC por clínica, permisos relativos (ADR 0005).
- Cookies HttpOnly + rotación refresh (ADR 0023).
- MFA TOTP staff (ADR 0022).
- Copiloto: redacción PHI antes de LLM.
- GDPR module (UE).

**Perú:** priorizar Ley 29733, auditoría HC, cifrado campos sensibles (`COMPARTIDO.md` §4–6).

---

## 7. Mapa referencia → nuestras fases (Perú)

| DentalPin (concepto) | Nuestra fase | Notas |
|----------------------|--------------|--------|
| auth + clinics + cabinets | F1 | Sedes `branch_id` si multi-sede |
| patients + patients_clinical | F1 | Ubigeo INEI en spec Perú |
| agenda + schedules | F1 | FullCalendar + horarios profesional |
| odontogram + clinical_notes | F1 | Ajuste normativa MINSA |
| payments (básico) | F1 | Cierre de caja en spec |
| prescriptions + documents (consent) | F1 | DomPDF |
| catalog + treatment_plan + budget | F2 | |
| payments allocations / deudas / cuotas | F2 | |
| reports + recalls + notifications | F2 | |
| inventory + migration_import | F3 | Excel Maatwebsite |
| billing SUNAT | F3 | InvoicingService stub |
| copilot | — | No planificado MVP |

---

## 8. Diferencias técnicas al portar a Laravel

1. **IDs:** UUID en referencia → `uuid` en Laravel o `bigint` interno + uuid público; decidir en F1-00.
2. **Async:** SQLAlchemy async → Eloquent síncrono (suficiente en Verpex).
3. **Migraciones:** una por módulo Alembic → migraciones Laravel ordenadas por dominio.
4. **API REST vs Livewire:** referencia es API-first; nosotros acciones en componentes + FormRequest.
5. **PDF:** WeasyPrint en referencia → DomPDF (ya en stack).
6. **Modularidad extrema:** no replicar install/uninstall de módulos en v1; sí carpetas por dominio.

---

## 9. Próximos pasos (cuando el humano pase prompts)

1. Matriz **pantalla DentalPin → Livewire** por módulo F1.
2. ERD Laravel inspirado en §4, validado con MINSA y `especificacion-funcional.md`.
3. Lista de migraciones F1 (sin copiar nombres de tablas si chocan con convención interna).
4. Opcional: checklist comparativo contra demo en vivo.

---

## 10. Archivos útiles dentro del zip

| Ruta | Para qué |
|------|----------|
| `backend/app/modules/<modulo>/models.py` | Esquema |
| `backend/app/modules/<modulo>/router.py` | Operaciones HTTP |
| `backend/app/modules/<modulo>/service.py` | Reglas de negocio |
| `frontend/modules.json` | Rutas UI |
| `docs/workflows/plan-budget-flow.md` | Flujo presupuesto |
| `docs/adr/0012-multi-tenancy-brief.md` | Multi-clínica |
| `docs/user-manual/es/` | UX esperada en español |

Extracción local: `referencia/clinicareferencia_extracted/dentalpin-main/` (no commitear el zip entero si pesa; sí esta doc).

---

## 11. Segunda referencia UX (demo SaaS, oct 2026)

Auditoría pantalla a pantalla (51 capturas): **`informe-funcionalidades-saas-demo.md`** y pptx en `referencia/informe_funcionalidades.pptx`.  
Priorización al combinar DentalPin + demo + COMPARTIDO: **`matriz-funcionalidades-unificada.md`**.
