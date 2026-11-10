# Mapa DentalPin -> Laravel (Brief H0, solo análisis)

Fecha: 2026-11-10. Fuente: `referencia/clinicareferencia_extracted/dentalpin-main/backend/app/modules/` (63 módulos; solo `manifest`/resumen en `__init__.py` y nombres de archivos, sin leer código). Licencia BSL: solo diseño, no se copia código.
Laravel inspeccionado: `routes/`, `app/Models`, `app/Services`, `database/migrations`, `resources/views/livewire/pages`.
Estado: **tengo** = funcional en UI/servicio · **a medias** = hay base (backend, PDF o stub) pero falta flujo/UI · **falta** = nada.
Esta tabla es por nombres y resúmenes: confirmar cada «tengo» al portar.

## Parte 1 — Clínico y agenda (módulos 1–10)

| módulo | qué hace (1 línea) | en Laravel | prioridad | archivos Laravel relacionados |
|---|---|---|---|---|
| patients | Identidad del paciente: nombre, contacto, demografía, estado | tengo | alta | `Patient`, `pages/patients/{index,form,show}`, `SequenceService` |
| patients_clinical | Anamnesis normalizada: alergias, medicación, contacto de emergencia | a medias (anamnesis en un solo `MedicalHistory`, sin tablas normalizadas) | media | `MedicalHistory`, `pages/patients/clinical` |
| agenda | Citas, agenda, sillones, estados, check-in por QR/ICS | tengo (falta ICS y QR check-in) | alta | `Appointment`, `AppointmentBookingService`, `AvailabilityService`, `pages/appointments/{index,attend}`, `Room` |
| schedules | Horarios de clínica y profesionales, excepciones | tengo | alta | `ClinicHour`, `ProfessionalSchedule`, `ScheduleException`, `pages/settings/schedule` |
| catalog | Catálogo de tratamientos, categorías, tipos de IGV/IVA | tengo (IGV sin tipos) | alta | `Service`, `ServiceCategory`, `ServicePrice`, `PriceList`, `pages/settings/services` |
| odontogram | Odontograma, estado dental, tratamientos clínicos | tengo (MINSA NTS 188, no tocar) | alta | `Odontogram`, `OdontogramFinding`, `MinsaFinding`, `OdontogramService`, `pages/patients/odontogram` |
| clinical_notes | Notas de evolución firmadas/cifradas | tengo | alta | `ClinicalNote`, `ClinicalNoteDiagnosis`, `Icd10Code`, `ClinicalNoteService` |
| treatment_plan | Plan de tratamiento con presupuesto y sync con odontograma | tengo | alta | `TreatmentPlan`, `TreatmentPlanItem`, `TreatmentPlanService`, `TreatmentOdontogramSync` |
| budget | Presupuestos con versiones y firma | a medias (hay presupuesto; faltan versiones y firma del paciente) | alta | `Quote`, `QuoteItem`, `QuoteService`, `PlanQuoteService`, `pages/patients/budget` |
| recalls | Recordatorios de retorno: lista mensual de llamadas e intentos | a medias (página y bitácora de contacto; sin máquina de estados/snooze/auto-enlace a cita) | alta | `pages/recalls/index`, `RecallSequence`, `ContactLog` |

## Parte 2 — Cobros, caja y facturación (módulos 11–20)

| módulo | qué hace (1 línea) | en Laravel | prioridad | archivos Laravel relacionados |
|---|---|---|---|---|
| payments | Pagos del paciente y asignación a deuda | tengo | alta | `Payment`, `PaymentAllocation`, `PaymentService`, `PatientBalance`, `pages/payments/*` |
| treasury | Cuentas de caja/banco, transferencias, correcciones | a medias (solo sesión de caja) | media | `CashSession`, `CashSessionService`, `pages/cash/session` |
| billing | Facturas, notas de crédito, PDF | falta (SUNAT solo como interfaz futura, ver COMPARTIDO §6) | media | `pages/payments/receipt` (solo recibo) |
| payment_gateways | Contrato neutral de pasarelas y solicitudes de pago | falta | baja | — |
| accounting_export | Exporta facturas y pagos para el contador | falta | media | `ReportExportController` (base de exportación) |
| expenses | Gastos fijos/recurrentes con totales mensuales | falta | media | — |
| payroll | Planilla de personal con datos cifrados | falta | baja | — |
| reports | Reportes cruzados: facturación, presupuestos, agenda | a medias | alta | `pages/reports/index`, `ReportExportController` |
| documents | Plantillas de documentos (consentimientos, etc.) con variables | tengo | media | `DocumentTemplate`, `DocumentKind`, `ClinicalPdfService`, `ClinicalPdfController` |
| prescriptions | Recetas clínicas con hooks de cumplimiento por país | a medias (PDF receta vía plantillas; sin entidad receta ni catálogo) | alta | `ClinicalPdfService`, `DocumentTemplate` |

## Parte 3 — Comunicación y paciente (módulos 21–30)

| módulo | qué hace (1 línea) | en Laravel | prioridad | archivos Laravel relacionados |
|---|---|---|---|---|
| notifications | Plantillas de email, preferencias, SMTP, envío por eventos | a medias (plantillas de mensaje, sin envío automático) | alta | `MessageTemplate`, `MessageRenderer`, `pages/settings/messages` |
| whatsapp_kapso | WhatsApp vía Kapso (Meta Cloud API) | a medias (solo enlace wa.me) | media | `Support/WhatsAppLink` |
| whatsapp_webhook | WhatsApp vía webhook firmado (Zapier/Make/n8n) | falta | baja | — |
| sms_gateway | SMS por proveedores enchufables | falta | baja | — |
| recall_reminders | Recordatorio automático al crear un recall | falta | media | `MessageTemplate`, `ContactLog` |
| patient_timeline | Línea de tiempo unificada del paciente | tengo | media | `PatientTimelineService`, `pages/patients/show` |
| patient_segments | Etiquetas de paciente para campañas | falta | baja | — |
| patient_relationships | Parentescos entre pacientes | falta | baja | — |
| leads | Captación de prospectos/leads | a medias (solicitudes de reserva online) | media | `OnlineBookingRequest`, `OnlineBookingService`, `pages/appointments/requests`, `Api/Public/BookingController` |
| telephony | CTI: aviso de llamada entrante y registro de llamadas | falta | baja | — |

## Parte 4 — Clínico avanzado, inventario y plataforma (módulos 31–63)

| módulo | qué hace (1 línea) | en Laravel | prioridad | archivos Laravel relacionados |
|---|---|---|---|---|
| media | Documentos, fotos y radiografías del paciente | a medias (archivos adjuntos, sin visor/galería) | alta | `PatientFile`, `PatientFileController`, `FileCategory` |
| imaging_viewer | Visor DICOM en la app | falta | baja | — |
| imaging_ai | Segmentación IA sobre imágenes | falta | baja | — |
| periodontogram | Periodontograma SEPA (sondaje, BoP/PI/CAL) | falta | media | — |
| orthodontics | Casos de ortodoncia: controles, arcos, fotos | falta | media | — |
| lab_orders | Órdenes de laboratorio por paciente | falta | alta | — |
| medication_catalog | Lista de medicamentos con dosis/forma (56 ítems dentales) | falta | alta | — |
| medical_reference | Referencias médicas / catálogos de apoyo | a medias (CIE-10 sí) | baja | `Icd10Code`, `cie10:import` |
| inventory | Insumos: stock, mínimos, movimientos | falta | media | — |
| inventory_reorder | Sugerencias de reposición por consumo 90 días | falta | baja | — |
| treatment_consumables | Vincula tratamientos con insumos y cantidad | falta | baja | — |
| suppliers | Proveedores (extiende contacts) | falta | baja | — |
| supplier_items | Vincula insumos con proveedores | falta | baja | — |
| supplier_ratings | Métricas y calificación de proveedores | falta | baja | — |
| purchase_orders | Órdenes de compra con recepción y PDF | falta | baja | — |
| contacts | Directorio de laboratorios y proveedores externos | falta | media | — |
| staff_attendance | Marcación de entrada/salida del personal | falta | baja | — |
| staff_tasks | Tablero de tareas/handoffs internos | falta | baja | — |
| activity_journal | Registro append-only de actividad del personal | a medias (auditoría de accesos) | media | `AuditLog`, `AuditLogger`, `pages/settings/audit` |
| gdpr | Derechos del titular, consentimientos, retención | falta (equivalente Perú: Ley 29733, ARCO) | media | `AuditLog`, `DocumentTemplate` |
| migration_import | Importación desde otros sistemas (Excel/CSV) | falta | media | — |
| integrations | Webhooks salientes (REST Hooks) | falta | baja | — |
| copilot | Agente IA conversacional con permisos | falta | baja | — |
| india_gst | Facturación GST India | no aplica en Perú | — | — |
| razorpay | Pasarela Razorpay (India) | no aplica en Perú | — | — |
| sdi_it | FatturaPA/SDI Italia | no aplica en Perú | — | — |
| verifactu | Veri*Factu AEAT España | no aplica en Perú | — | — |
| nav_online | NAV Online Számla Hungría | no aplica en Perú | — | — |
| sistema_ts | Tessera Sanitaria Italia | no aplica en Perú | — | — |

Extras Laravel sin equivalente directo en DentalPin (no tocar): sala de espera/pantallas (`QueueCall`, `DisplayScreen`, `DisplayMediaItem`, `WaitingRoomService`), portal de pacientes (`PatientLoginChallenge`, `PatientPortal`, `pages/portal/*`), reserva pública, PIN/dispositivos de confianza (`TrustedDevice`), PDF odontograma MINSA.

## Orden sugerido de port (10 primeros)

1. **recalls** completo (estados, snooze, auto-enlace a cita, estadísticas) — alta, ya hay base.
2. **budget**: versiones y firma/aceptación del paciente — alta.
3. **prescriptions** + **medication_catalog**: receta como entidad con catálogo dental y PDF — alta.
4. **lab_orders**: órdenes de laboratorio por paciente — alta.
5. **media**: galería de fotos/radiografías por paciente — alta.
6. **notifications** (envío automático email por eventos) + **recall_reminders** — alta/media.
7. **reports**: completar reportes de facturación, presupuestos, agenda — alta.
8. **patients_clinical**: alergias, medicación y contactos de emergencia normalizados — media.
9. **agenda**: exportar ICS y check-in por QR (resto de agenda) — media.
10. **inventory** (+ **treatment_consumables**) — media; luego periodontograma y ortodoncia.

Nota: **billing** (comprobantes SUNAT) queda detrás de la interfaz `InvoicingService` (COMPARTIDO §6) y no se prioriza hasta definir OSE/PSE.
