# Tablero de tareas

Estados: `pendiente` · `en curso` · `revisión` · `hecho` · `bloqueado`

> Prioridad: `matriz-funcionalidades-unificada.md`. Implementación UX: `informe-funcionalidades-saas-demo.md` + `prompts-v2.md` (Laravel). Réplica profunda: DentalPin. **1.ª pasada: Claude Opus alto** (Prompts 0–11 hasta donde llegue); Cursor después. Secuencial, una tarea `en curso`.
>
> Tablero en Asana (import + MCP): [`ASANA.md`](ASANA.md) · CSV: [`asana/import-fase-1.csv`](asana/import-fase-1.csv).

| ID | Fase | Módulo | Tarea | Agente | Estado | Rama | Notas |
|----|------|--------|-------|--------|--------|------|-------|
| F1-00 | 1 | Docs | Leer matriz + informe UX + guía v2 + DentalPin; dudas; ERD unificado; migraciones; alinear Prompts 0–11 con filas F1 | Claude Code (Opus alto) | hecho | — | Aprobado 2026-10-09. Commit docs `617fcc2` en `main` / `feat/claude-base`. ADR y riesgos F1-1…4 en `DECISIONES.md`; cron Verpex → F1-00b |
| F1-01 | 1 | Base | Prompt 0 → Laravel 12, tokens Tailwind, tablas base, seed `catalogo_minsa` | Claude Code (Opus alto) | revisión | feat/claude-base | **2026-10-10:** `database/data/minsa_hallazgos.json`, tabla `minsa_findings`, `CatalogoMinsaSeeder` (38 NTS + `extraccion_indicada`). Bootstrap, phpstan, errores web, CI (sin push), checklist navegador |
| F1-02 | 1 | SaaS | Migraciones/modelos: `clinics`, `branches`, global scope `clinic_id` | Cursor | revisión | feat/claude-base | **2026-10-10:** tabla `clinics` (fila 1) + `clinic_id` en `users`, `audit_logs`, `trusted_devices` y scope `BelongsToClinic`. Sin `branches` (ADR: fuera de F1) |
| F1-03 | 1 | Auth | Login, `spatie/laravel-permission`, roles MVP (admin, odontólogo, recepción, asistente), policies base | Cursor | revisión | feat/claude-base | **2026-10-10:** Equipo, auditoría en hora Lima, throttle 5/10 min, `must_change_password`, PIN en PC habilitada (`trusted_devices`). Sin `can_view_clinical` ni `clinic_id`. 2FA queda fuera (el prompt lo deja opcional). Policies de pacientes cuando exista el módulo |
| F1-04 | 1 | Config | Servicios, sedes, horarios, profesionales (COP), catálogo servicios/precios (backend) | Cursor | revisión | feat/claude-base | **2026-10-10:** rooms, clinic_hours, professional_schedules, schedule_exceptions, catálogo servicios/precios, seeders (horarios L-V+Sáb, 2 sillones, feriados 2026–27, 4 precios). PriceResolver/QuantityResolver/ClinicHoursGuard. Sin sedes. Sin UI Livewire ni plantillas/series (siguiente) |
| F1-05 | 1 | Pacientes | Migraciones, modelos, policies, servicios CRUD paciente (ubigeo, antecedentes, adjuntos) | Cursor | revisión | feat/claude-base | **2026-10-10:** `sequences`+SequenceService, patients/medical_histories/patient_files, Create/Archive/Unarchive, PatientPolicy, FK audit actor_patient. Sin UI Livewire ni Merge ni ubigeo seed (F1-06 / más adelante) |
| F1-06 | 1 | Pacientes | UI Livewire: listado, ficha, alta/edición, búsqueda y paginación | Cursor | revisión | feat/claude-base | **2026-10-10:** `/pacientes` listado (búsqueda sin tilde, celular, estado, 25), alta/edición, ficha con alertas y anamnesis según `clinical.view`, archivar. Sin archivos, merge ni pestañas de citas/pagos |
| F1-07 | 1 | Agenda | Migraciones, modelos, estados cita, asignación odontólogo/sillón/sede (backend) | Cursor | revisión | feat/claude-base | **2026-10-10:** appointments + appointment_plan_items (ítem de plan sin FK), estados, solape, horario/feriado, public_code. Sin sedes. Sin FullCalendar (F1-08). `slots()` vacío |
| F1-08 | 1 | Agenda | UI agenda FullCalendar + reprogramación y filtros | Cursor | pendiente | feat/appointments-ui | Depende F1-07 |
| F1-09 | 1 | Historia | Migraciones HC, auditoría accesos, soft delete; catálogo CIE-10 importable | Claude Code | pendiente | feat/clinical-record-backend | Normativa MINSA |
| F1-10 | 1 | Odontograma | Modelo y API interna odontograma MINSA (NTS 188-MINSA/DGIESP-2022, reemplaza RM 272-2019): inicial y evolución | Claude Code | pendiente | feat/odontogram-backend | PDFs en `/docs/normativa/` |
| F1-11 | 1 | Historia | UI historia clínica + componente odontograma (símbolos/colores oficiales) | Cursor | pendiente | feat/clinical-record-ui | Depende F1-09, F1-10 |
| F1-12 | 1 | Caja | Migraciones pagos, métodos, cierre de caja básico (backend) | Claude Code | pendiente | feat/cashier-backend | MVP sin cuotas (Fase 2) |
| F1-13 | 1 | Caja | UI caja: registro de pago, listados, cierre | Cursor | pendiente | feat/cashier-ui | Depende F1-12 |
| F1-14 | 1 | PDF | Plantillas DomPDF receta y consentimiento; servicio generación | Claude Code | pendiente | feat/pdf-prescription-consent | |
| F1-15 | 1 | PDF | UI: disparar/descargar PDF desde ficha y HC | Cursor | pendiente | feat/pdf-ui | Depende F1-14 |
| F1-16 | 1 | Layout | Prompt 1: rail 60px, móvil bottom bar, tema claro/oscuro | Cursor | pendiente | feat/layout-shell | Tras esqueleto Claude Prompt 1 |
| F1-17 | 1 | Auth | Prompt 2: clínica email/pass + PIN usuario, permisos, «Viendo como» | Claude/Cursor | pendiente | feat/auth-ui | Backend Claude; pulido Cursor |
| F1-18 | 1 | Presupuesto | Backend plan de tratamiento + presupuesto desde odontograma (spec M7 / Prompt 6E): sugerencias, agrupar, cantidad × precio, descuento, versiones, PDF | Claude Code | pendiente | feat/claude-quotes | Propuesta F1-00 (decisión humana: entra en F1). Depende F1-10 |
| F1-19 | 1 | Presupuesto | UI presupuesto bajo el odontograma + aceptación | Claude/Cursor | pendiente | feat/claude-quotes-ui | Propuesta F1-00. Depende F1-18 |
| F1-20 | 1 | Atención | Registrar atención: evolución, procedimientos realizados, CIE-10 (spec M8 / Prompt 5) | Claude Code | pendiente | feat/claude-clinical-care | Propuesta F1-00. Depende F1-07, F1-18 |
| F1-00b | 1 | Hosting | Humano: confirmar Cron Jobs en cPanel Verpex (`* * * * * php /ruta/artisan schedule:run`) y límite de ejecuciones | Humano | pendiente | — | Hasta confirmar: cola `database`, scheduler en README, sin Horizon (ADR riesgo F1-4) |
| F1-21 | 1 | Catálogos | Import CIE-10 / ubigeo completo — fuente y URL en DECISIONES cuando se confirme | Claude Code | bloqueado | — | Bloqueado: falta fuente oficial; F1 usa subconjunto demo |
