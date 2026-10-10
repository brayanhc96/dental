# Especificación funcional — Sistema de gestión para consultorio dental (Perú)

Versión 1.1 · 9 oct 2026 · Documento para construir **desde cero** con Laravel 11 usando Claude y Cursor.
Documentos hermanos: `modelo_datos.md` (fuente única de tablas, columnas y estados) y `prompts_laravel.md` (un prompt por módulo, en el mismo orden que aquí).

### Registro de cambios
| Versión | Fecha | Cambios |
|---|---|---|
| 1.1 | 9 oct 2026 | Respuestas a dudas §8: **(1)** configuración tributaria editable desde el sistema (tipo de RUC, régimen, IGV, afectación por servicio, series; M2.T) y proveedor OSE/PSE como driver intercambiable con driver `fake` por defecto y credenciales cifradas (`integration_settings`, M10.P). **(2)** Corona: cuadrado según la norma, confirmado. **(3)** Agenda multi-odontólogo por permisos `appointments.view_own` / `appointments.view_all` (se elimina `clinics.agenda_visibility`); ajustes en M1, M5, M12, M13 (§3.3). **(4)** Nuevo módulo **M12B Portal de pacientes** (documento + código por WhatsApp/email o enlace mágico, guard `patient`). **(5)** Precios: solo 4 conocidos; el resto sin precio y no presupuestable hasta definirlo (regla explícita en M3/M7). |
| 1.0 | 9 oct 2026 | Versión inicial. |

---

## 1. Propósito, alcance y fuentes

### 1.1 Qué se construye
Una aplicación web instalable (PWA) para **un consultorio odontológico en Perú** (1 sede, 1–4 profesionales, 1–3 sillones) que cubre: pacientes e historia clínica, **odontograma según NTS N.° 188-MINSA/DGIESP-2022**, plan de tratamiento y presupuesto automático desde los hallazgos, agenda con bloqueo real de solapes, atención clínica (evolución y procedimientos), caja y cobros (incluye Yape/Plin), diseño del módulo de **comprobantes electrónicos SUNAT** (boleta, factura y nota de crédito, sin integración real todavía), seguimiento de pacientes (recall) por **WhatsApp con enlaces wa.me**, tablero y reportes, una **API pública** para que la web informativa del consultorio muestre disponibilidad y reciba solicitudes de cita, y un **portal de pacientes** (citas, presupuestos, pagos, comprobantes y datos personales). El diseño es **multi-odontólogo** aunque hoy atiende un solo doctor.

### 1.2 Fuera de alcance de la versión 1
Integración real con un OSE/PSE concreto (se entregan la interfaz, la pantalla de configuración y el driver de prueba `fake`), envío automático de recordatorios o campañas por WhatsApp (solo el código de acceso al portal puede salir por un canal configurable), SMS, aceptación de presupuestos y pagos en línea desde el portal, multi-sede, inventario, laboratorio, periodontograma con sondaje, módulo de casos de ortodoncia, recetas con firma digital, contabilidad.

### 1.3 Fuentes usadas
| Fuente | Uso |
|---|---|
| `dentalpin-study/notas_funcionales.md` + 48 capturas | Flujos funcionales de un software de referencia (plan → presupuesto → factura → cobro, agenda, recalls, informes) y **defectos observados** que aquí se corrigen. |
| `recall/reunion_odontograma.md` | Requisitos del odontólogo (7 oct 2026): odontograma MINSA, reglas de caries, lápiz, presupuesto automático, precios en S/. |
| `slides/…/minsa_hallazgos.md` y `.json` | Catálogo de 38 hallazgos de la NTS 188 con siglas, colores, tipo de marcado y página. Copia en `dental-spec/seeds/minsa_hallazgos.json`. |
| `slides/…/prompts_v2.md` | Guía previa (Next.js/Supabase) basada en otra demo: se reaprovechan la estructura de prompts del odontograma (6A–6F), las pruebas QA-01…QA-14, los tokens de diseño y la lógica de seguimiento 0/20/65 días. |
| `recall/shots/` (52 capturas) | Patrones de UX de la demo de referencia peruana (alta de paciente con ficha clínica, odontograma con catálogo y modos de marcado, caja con saldos, seguimiento, horarios, usuarios). |

### 1.4 Regla de sala limpia (obligatoria)
- No existe ni debe existir código de DentalPin en este proyecto ni en el contexto de Claude/Cursor. Licencia BSL 1.1 (ver `recall/repos_comparacion.md`).
- Esta especificación describe comportamientos **con palabras propias**. Las etiquetas, textos de botones, mensajes y nombres de pantallas son **nuevos**; no se copian frases de su interfaz ni de la demo de referencia.
- Prohibido pegar capturas de DentalPin en los prompts. Las capturas de la demo de referencia solo se usan como inspiración visual general.
- Si una IA propone un texto "como en DentalPin", se rechaza y se reescribe.

---

## 2. Decisiones de arquitectura

### 2.1 Stack elegido
| Capa | Elección | Motivo |
|---|---|---|
| Lenguaje / framework | **PHP 8.3 + Laravel 11** | Pedido por el cliente; ecosistema maduro en Perú; hosting VPS barato. |
| Base de datos | **MySQL 8.0** (InnoDB, utf8mb4) | Pedido; soporta `SELECT … FOR UPDATE`, JSON, columnas generadas. |
| UI | **Livewire 3 + Blade + Alpine.js + Tailwind CSS 3** (opción principal) | Ver 2.2. |
| Componentes ricos | Alpine.js + módulos JS propios (`resources/js/odontogram/*.js`) para SVG, lápiz (Pointer Events) y gestos táctiles | El odontograma necesita interacción fina en el cliente; Alpine se integra nativo con Livewire (`$wire`, `@entangle`). |
| Autenticación | Laravel Breeze (stack Livewire) + `laravel/fortify` 2FA opcional para admin | Rápido, en español, sin SPA. |
| Permisos | `spatie/laravel-permission` | Roles + permisos granulares; middleware y `@can`. |
| Dinero | `brick/math` (BigDecimal) + cast propio `Money` | Sin errores de coma flotante. |
| Teléfonos | `propaganistas/laravel-phone` (libphonenumber) | Validación y normalización E.164 (+51). |
| PDF | `spatie/laravel-pdf` (Browsershot + Chromium headless) | Renderiza el mismo Blade + Tailwind + SVG del odontograma con fidelidad. Alternativa sin Chromium: `barryvdh/laravel-dompdf` + PNG del odontograma con Imagick. |
| Colas / scheduler | Cola `database` (o Redis), `schedule:run` cada minuto | Expiración de reservas web, recalls, vencimientos. |
| Tests | **Pest 3** (+ `pestphp/pest-plugin-livewire`), Laravel Dusk o Playwright para e2e del odontograma | |
| Calidad | Laravel Pint, Larastan nivel 6, `composer audit` | |
| PWA | Manifest + service worker propio (Workbox vía `vite-plugin-pwa`) | Instalable en tablet/celular; offline solo de lectura (ver M14). |
| Despliegue | VPS Ubuntu 24.04 (Forge/Ploi o Docker), Nginx, PHP-FPM, Supervisor, backups diarios | Chromium para PDF y workers requieren VPS (no hosting compartido). |

### 2.2 ¿Livewire o Inertia? — Decisión: **Livewire 3**
- **Errores por campo sin trabajo extra**: la validación de Laravel llena `$errors` y Livewire los muestra bajo cada input (`@error`). Así se elimina de raíz el defecto de "422 crudo en un toast". Con Inertia también es posible, pero exige disciplina en cada formulario Vue/React.
- **Un solo lenguaje y una sola fuente de verdad**: reglas de negocio, bloqueo de agenda (transacciones + locks) y cálculos de dinero viven en servicios PHP; el cliente nunca decide totales ni disponibilidad.
- **Mejor para Claude/Cursor**: un componente Livewire = una clase PHP + una vista Blade; menos piezas (sin store JS, sin tipos duplicados, sin API interna) → menos alucinaciones y prompts más cortos.
- **Equipo pequeño PHP**: mantenimiento sin cadena de build compleja.
- **Costo asumido**: la interacción del odontograma se hace con Alpine + JS modular (aceptable), y el modo offline es limitado (se decide no permitir escrituras offline para proteger la integridad clínica).
- **Cuándo cambiar a Inertia (Vue 3)**: si en el futuro se exige trabajo offline completo o una app móvil con la misma base de componentes.

### 2.3 Estructura de código (resumen)
```
app/
  Enums/                    # backed enums con label() en español
  Models/                   # Eloquent, casts Money/Date
  Livewire/<Modulo>/...     # componentes de pantalla
  Livewire/Forms/...        # Livewire Form Objects (validación por campo)
  Services/                 # lógica de negocio (AppointmentBookingService, AvailabilityService,
                            # QuoteCalculator, OdontogramRuleEngine, RecallScheduler,
                            # SalesDocumentService, SequenceService, WhatsAppLinkBuilder…)
  Actions/                  # casos de uso de una sola acción (IssueSalesDocument…)
  Rules/                    # reglas de validación (PeruvianDni, PeruvianRuc, CarnetExtranjeria…)
  Support/                  # ClinicClock (zona horaria), MoneyFormatter, AmountInWords
  Http/Controllers/Api/Public/V1/   # API pública
  Contracts/ElectronicInvoicingGateway.php
database/data/minsa_hallazgos.json
lang/es/ (validation.php, auth.php, attributes)
resources/js/odontogram/  # render SVG, lápiz, gestos
tests/Feature, tests/Unit, tests/Browser
```

---

## 3. Roles y permisos

### 3.1 Roles
| Rol (`UserRole`) | Quién | Resumen |
|---|---|---|
| `admin` | Titular del consultorio (normalmente también odontólogo) | Todo, incluida configuración, usuarios, anulaciones, reportes completos y auditoría. Un admin puede además tener `cop_number` y atender (agenda propia). |
| `dentist` | Odontólogo(a) que atiende | Historia clínica, odontograma, planes, presupuestos, atención, **solo su propia agenda por defecto** (`appointments.view_own`; el admin puede darle `appointments.view_all`), cobrar. Sin configuración ni anulaciones de comprobantes. |
| `assistant` | Asistente dental / recepción | Pacientes (datos administrativos), agenda completa, confirmar reservas web, caja y cobros, emitir boletas/facturas, recall/WhatsApp. **Datos clínicos solo si `users.can_view_clinical = true`** (solo lectura). Siempre ve las **alertas médicas** (alergias, anticoagulantes, embarazo) por seguridad. |
| Paciente | Usuario del **portal** (guard `patient`, separado del personal) | Sin contraseña: entra con documento + fecha de nacimiento + código de un solo uso (WhatsApp o email) o enlace mágico. Ve y gestiona **solo sus** citas, presupuestos, pagos, comprobantes y datos (M12B). Sin roles spatie. También puede usar la API pública sin cuenta. |

### 3.2 Matriz de permisos (`spatie/laravel-permission`)
| Permiso | admin | dentist | assistant |
|---|:-:|:-:|:-:|
| `patients.view` / `patients.create` / `patients.update` | ✓ | ✓ | ✓ |
| `patients.archive` | ✓ | ✓ | ✓ |
| `patients.merge` (fusionar duplicados) | ✓ | — | — |
| `clinical.view` (anamnesis completa, odontograma, notas) | ✓ | ✓ | solo si `can_view_clinical` |
| `clinical.edit` (anamnesis, notas, procedimientos) | ✓ | ✓ | — |
| `odontogram.edit` / `odontogram.void_finding` / `odontogram.close` | ✓ | ✓ | — |
| `plans.manage` | ✓ | ✓ | — |
| `quotes.manage` (generar, editar descuento) | ✓ | ✓ | ✓ (solo descuento ≤ tope configurable) |
| `quotes.accept` (registrar aceptación/firma) | ✓ | ✓ | ✓ |
| `prices.override` (cambiar precio unitario en una línea) | ✓ | ✓ | — |
| `appointments.view_own` (ver/gestionar citas con `dentist_id` = uno mismo) | ✓ | ✓ | ✓ |
| `appointments.view_all` (ver/gestionar citas de todos los profesionales) | ✓ | — (asignable por admin a un odontólogo concreto) | ✓ |
| `appointments.manage` (crear, mover, cancelar, cambiar estado dentro de lo visible) | ✓ | ✓ | ✓ |
| `online_bookings.decide` (confirmar/rechazar web) | ✓ | ✓ | ✓ |
| `payments.create` | ✓ | ✓ | ✓ |
| `payments.void` | ✓ | — | — |
| `cash.open_close` | ✓ | — | ✓ |
| `sales_documents.issue` | ✓ | — | ✓ |
| `sales_documents.credit_note` | ✓ | — | — |
| `recalls.manage` / `messages.send_link` | ✓ | ✓ | ✓ |
| `reports.view_own` | ✓ | ✓ | — |
| `reports.view_all` (financieros de todo el consultorio) | ✓ | — | — |
| `settings.manage` (clínica, horarios, plantillas, parámetros del portal) | ✓ | — | — |
| `tax_settings.manage` (tipo de RUC, régimen, IGV, afectaciones, series) | ✓ | — | — |
| `integrations.manage` (proveedor OSE/PSE, canal WhatsApp de códigos, credenciales) | ✓ | — | — |
| `portal.manage` (activar/desactivar portal por paciente, desbloquear, ver accesos) | ✓ | — | ✓ |
| `patient_update_requests.review` (aprobar cambios de identidad pedidos en el portal) | ✓ | — | ✓ |
| `portal_codes.deliver` (enviar por wa.me códigos del portal con el driver asistido) | ✓ | — | ✓ |
| `services.manage` (catálogo y precios) | ✓ | — | — |
| `users.manage` | ✓ | — | — |
| `audit.view` | ✓ | — | — |

Reglas: un admin no puede quitarse su propio rol si es el último admin activo; los permisos se verifican **en servidor** (Policies + `authorize()` en cada acción Livewire), nunca solo ocultando botones.

### 3.3 Visibilidad de la agenda (multi-odontólogo)
- Hoy atiende un solo doctor, pero todo se diseña para varios: cada cita tiene `dentist_id` y la visibilidad se decide por permisos, no por una opción global.
- Scope `Appointment::scopeVisibleTo(Builder $q, User $u)`: con `appointments.view_all` → sin filtro; solo con `appointments.view_own` → `where('dentist_id', $u->id)`; sin ninguno → vacío.
- `AppointmentPolicy` (`view`, `update`, `cancel`, `transition`): permitido si `view_all`, o si `view_own` y `dentist_id = user.id`; además `appointments.manage` para escribir. Crear: un usuario con solo `view_own` únicamente agenda en su propia agenda ("Solo puedes agendar citas en tu propia agenda.").
- El **bloqueo de solapes es global** (M5.4) aunque el usuario no vea la otra cita. Si el cruce es con una cita que no puede ver, el mensaje **no revela al paciente**: "El horario se cruza con otra cita del profesional. Elige otro horario."
- Alcance del scope: Agenda (día/semana/mes), tablero del día, tablero de inicio, "confirmar mañana" de Seguimiento, bandeja de solicitudes web/portal, reportes de agenda y producción (M13). En la pestaña Citas de la ficha del paciente, las citas con otros profesionales se muestran solo como fecha, profesional y estado (sin notas ni acciones).
- El admin concede o retira `appointments.view_all` a un odontólogo desde Equipo (casilla "Ve la agenda de todos"), como permiso directo del usuario, auditado.

---

## 4. Reglas transversales (aplican a todos los módulos)

### 4.1 Fecha, hora y zona horaria (corrige el desfase de fechas)
1. `config/app.php`: `'timezone' => 'UTC'`. Conexión MySQL con `'timezone' => '+00:00'`. Todos los `DATETIME` se guardan en UTC.
2. Zona del consultorio: `clinics.timezone = 'America/Lima'` (UTC−5, sin horario de verano). Servicio `App\Support\ClinicClock`: `now()` (Lima), `today()` (fecha Lima), `toLocal(CarbonInterface)`, `fromLocal(string $date, string $time): CarbonImmutable` (UTC), `localDate(DATETIME): string Y-m-d`.
3. **Fechas puras** (`DATE`: nacimiento, validez, emisión, vencimiento de recall) **nunca** pasan por conversión de zona: cast `'date:Y-m-d'` inmutable, se muestran con `format('d/m/Y')`, se envían a `<input type="date">` como `Y-m-d` y en JSON como `"2026-10-09"` (sin hora ni `Z`). Esta es la causa típica del "día menos/día más" entre pantalla y PDF.
4. Al calcular una fecha pura a partir de un instante (ej. `performed_on`, `issue_date`, `valid_from`), se usa **la fecha en Lima** (`ClinicClock::today()`), nunca `now()->toDateString()` en UTC (a las 19:00–23:59 Lima ya es "mañana" en UTC).
5. Formularios con fecha + hora (citas): el usuario escribe hora Lima → `ClinicClock::fromLocal()` → UTC al guardar. Al mostrar → `toLocal()`.
6. API: respuestas con ISO 8601 **con offset** `2026-10-12T10:00:00-05:00`; entradas aceptan offset explícito o hora local sin offset (se asume Lima).
7. Saludos y "ahora" del tablero se calculan con la hora Lima del servidor, no con la del navegador.
8. PDF, pantallas, exportaciones y API usan **el mismo helper** de formato (`fmt_date()`, `fmt_datetime()`, `fmt_money()`).
9. Prueba obligatoria: con el reloj congelado en `2026-10-09 23:30 America/Lima` (= `2026-10-10 04:30 UTC`), un presupuesto creado muestra `09/10/2026` en pantalla, en el PDF y en el JSON.

### 4.2 Dinero, IGV y redondeo
- Moneda única PEN, formato `S/ 1,234.50` (`Intl`/`NumberFormatter` locale `es_PE`), 2 decimales siempre.
- `clinics.prices_include_igv = true` por defecto: el precio de catálogo es lo que paga el paciente.
- Afectación por servicio (`IgvAffectation`): `10` gravado (18 %), `20` exonerado, `30` inafecto. **El tratamiento tributario exacto de los servicios odontológicos lo confirma el contador** (ver Dudas); el sistema soporta los tres.
- Cálculo por línea gravada con precio que incluye IGV: `line_total = round(qty × unit_price − discount, 2)`; `line_value = round(line_total / 1.18, 2)`; `igv_amount = line_total − line_value`. Exonerado/inafecto: `igv_amount = 0`, `line_value = line_total`.
- Descuento global de presupuesto o comprobante: se **prorratea** entre líneas en proporción a `line_subtotal`, redondeando a 2 decimales; la diferencia de redondeo se asigna a la línea de mayor importe para que `Σ discount_amount = discount_total` exacto.
- `percent`: 0 < valor ≤ 100. `amount`: 0 < valor ≤ subtotal. Total nunca negativo.
- Todos los totales se recalculan **en servidor** al guardar; en la UI se recalculan en vivo (Alpine/Livewire) solo como vista previa.

### 4.3 Documentos de identidad (reglas `App\Rules`)
| Tipo | Regla | Normalización | Mensaje de error |
|---|---|---|---|
| DNI | `^\d{8}$` | quitar espacios/puntos | "El DNI debe tener exactamente 8 dígitos." |
| CE | `^[A-Z0-9]{8,12}$` | mayúsculas, sin espacios | "El carné de extranjería debe tener entre 8 y 12 caracteres (letras o números)." |
| Pasaporte | `^[A-Z0-9]{6,12}$` | mayúsculas | "El pasaporte debe tener entre 6 y 12 caracteres (letras o números)." |
| RUC | `^(10|15|16|17|20)\d{9}$` + dígito verificador módulo 11 (pesos 5,4,3,2,7,6,5,4,3,2; `r = 11 − (suma mod 11)`; 10→0, 11→1) | solo dígitos | "El RUC no es válido. Verifica los 11 dígitos." |
| Sin documento | Solo permitido si el paciente es menor de edad **y** tiene apoderado, o para prospectos web | — | "Indica el documento del paciente o registra a su apoderado." |
Unicidad: `(document_type, document_number)` única en `patients` → mensaje: "Ya existe un paciente con este documento: {nombre} (HC-000123)." con enlace a la ficha.

### 4.4 Teléfonos y WhatsApp
- Entrada con selector de país (por defecto Perú +51). Celular peruano: 9 dígitos que empiezan con 9 (`^9\d{8}$`). Fijo de Lima: `01` + 7 dígitos. Se guarda E.164 (`+51987654321`).
- Mensaje de error: "Ingresa un celular válido de 9 dígitos que empiece con 9 (ej. 987 654 321)."
- `App\Services\WhatsAppLinkBuilder::for(string $e164, string $text): string` → `https://wa.me/51987654321?text=<rawurlencode(texto)>` (sin `+`, sin espacios). Texto renderizado desde `message_templates` reemplazando variables; variables desconocidas se dejan vacías y se registran en log.
- Excepción única: el **código de acceso al portal** (M12B) puede salir por el canal configurado en `integration_settings` (`whatsapp_cloud`); con el driver por defecto `assisted` lo envía recepción con un clic en wa.me.
- Abrir WhatsApp **nunca** es automático: siempre por clic explícito del usuario; cada clic registra un `contact_logs` (`outcome = message_opened`). Pacientes con `do_not_contact = true` o `whatsapp_opt_in = false` no muestran el botón (se ve el motivo).

### 4.5 Validación y errores (corrige el "422 crudo")
1. Toda validación de formularios del panel usa **Livewire Form Objects** con reglas en PHP y `lang/es/validation.php` (paquete `laravel-lang/lang`) + `attributes` en español (`'birth_date' => 'fecha de nacimiento'`).
2. Cada error se muestra **debajo del campo**, el campo se marca en rojo (`aria-invalid="true"`, `aria-describedby`) y el foco va al primer campo con error. Arriba del formulario: resumen "Revisa N campos marcados" con enlaces a cada campo.
3. Validación en vivo (`wire:model.blur`) para formato (DNI, celular, email); la validación completa vuelve a correr al guardar.
4. Errores de negocio (solape de cita, correlativo, estado inválido) se lanzan como `ValidationException::withMessages(['campo' => '…'])` para que caigan en el campo correcto, o como `App\Exceptions\DomainRuleException` con mensaje amigable mostrado en un aviso del formulario.
5. Prohibido mostrar al usuario: códigos HTTP, URLs, nombres de clases, trazas, textos en inglés. Hook global JS de Livewire (`Livewire.hook('request', …)`) para fallos de red/500: aviso "No pudimos guardar los cambios. Revisa tu conexión e inténtalo otra vez." y el formulario conserva lo escrito.
6. API JSON: `422` con `{ "message": "Revisa los datos enviados.", "errors": { "patient.phone": ["Ingresa un celular válido…"] } }`, mensajes en español; `409` para conflictos de negocio con `code` estable (`slot_unavailable`).
7. Botones de guardar se deshabilitan mientras envían (`wire:loading.attr="disabled"`) para evitar dobles envíos.

### 4.6 Numeración interna
`SequenceService::next(string $key): int` con `lockForUpdate()` dentro de la transacción. Formatos: historia clínica `HC-000123`, plan `PT-2026-0001`, presupuesto `PR-2026-0001` (versiones v1, v2…), recibo de caja `RC-2026-000001`. Año = año Lima del momento de creación. Los comprobantes SUNAT usan `document_series` (M10).

### 4.7 Auditoría
`audit_logs` registra: login/logout fallido y exitoso, creación/edición/cancelación de citas, cambios de estado, hallazgos registrados/anulados, cierre de odontograma, aceptación de presupuestos, cobros y anulaciones, emisión/NC de comprobantes, cambios de precios y de configuración, cambios de rol. Visible solo para `admin`.

### 4.8 Confirmaciones de acciones irreversibles
Emitir comprobante, anular cobro, cerrar odontograma, aceptar presupuesto, cancelar cita, anular hallazgo: diálogo de confirmación con resumen y, cuando corresponde, motivo obligatorio. No hay acciones de "enviar" a un clic: abrir WhatsApp siempre muestra antes el texto que se enviará.

### 4.9 Interfaz, idioma y accesibilidad
- Todo en español de Perú, incluido el login (locale por defecto `es`, no depende del usuario autenticado).
- Diseño propio inspirado en la paleta de la guía previa (`design_tokens_notas.md`): fondo `#EEF1F6`, tarjetas blancas, acento teal `#0E7490`, botón primario navy `#1E293B`, peligro `#C0271F`; tipografía Inter (UI) y una tipografía tabular para cifras/horas. Modo claro/oscuro.
- Responsive: barra lateral en ≥ 900 px; barra inferior en móvil. Objetivos táctiles ≥ 44 px (≥ 32 px en caras del odontograma con zoom).
- Contraste AA, foco visible, `prefers-reduced-motion`.

---

## 5. Defectos observados en el software de referencia y cómo se corrigen

| # | Defecto observado (descrito con palabras propias) | Causa probable | Corrección obligatoria en este sistema | Prueba |
|---|---|---|---|---|
| D1 | Fechas que cambian de día entre la pantalla y el PDF del presupuesto; reloj del tablero en otra zona que el saludo. | Fechas puras tratadas como instantes UTC; mezcla de zona del navegador y del servidor. | §4.1: UTC en BD, Lima para mostrar, `DATE` sin conversión, helper único de formato, saludo calculado en servidor. | `DateConsistencyTest` con reloj a 23:30 Lima (pantalla = PDF = JSON). |
| D2 | Al guardar un paciente con teléfono/email inválidos aparece un aviso genérico con el código 422 y la URL interna, sin marcar campos. | La UI no mapeaba el cuerpo de error a los campos. | §4.5: Form Objects, errores por campo en español, resumen con enlaces, nunca códigos/URLs. | `PatientFormValidationTest`: el HTML contiene el mensaje bajo el campo y **no** contiene "422" ni "Unprocessable". |
| D3 | Una cita que se cruza con otra del mismo profesional y sillón solo muestra advertencia y se guarda igual. | Validación "blanda" solo en cliente. | M5.4: bloqueo en servidor dentro de transacción con `lockForUpdate()` del profesional, sillón y paciente; sin opción de forzar. | `AppointmentOverlapTest` (mismo profesional, mismo sillón, mismo paciente, bordes que se tocan permitidos, cita cancelada no bloquea, concurrencia simulada). |
| D4 | La lista de recalls abre en un mes que no es el actual; vencimientos en mes equivocado. | Cálculo de mes en UTC / desfase de índice de mes / `addMonths` con desborde. | M11: `due_on` calculado con fecha Lima + `addMonthsNoOverflow`; `due_month` columna generada; filtro por defecto = mes actual Lima. | `RecallSchedulerTest` (31-ago + 6 m = 28-feb; 31-ene + 1 m = 28/29-feb; procedimiento a las 22:00 Lima del 31-oct → base 31-oct). |
| D5 | Un cobro asignado a una factura aparece también como saldo a favor del paciente. | Pago sin modelo de imputación. | M9: `payment_allocations`; saldo a favor = pagos − asignaciones. | `PatientBalanceTest`. |
| D6 | Borrador de factura sin nombre del cliente aunque el formulario lo mostraba. | Datos del cliente leídos solo al emitir. | M10: snapshot de datos del cliente al crear el borrador; `customer_name` nunca vacío. | `SalesDocumentDraftTest`. |
| D7 | Totales del presupuesto no se actualizan al editar el descuento hasta guardar. | Cálculo solo en servidor tras guardar. | M7: vista previa en vivo + recálculo definitivo en servidor. | Test Livewire: cambiar `discount_value` actualiza `total` sin guardar. |
| D8 | Nombre del PDF descargado con guion bajo al final. | Concatenación incorrecta. | Nombres de archivo con slug: `presupuesto-PR-2026-0001-v1.pdf`. | Test de cabecera `Content-Disposition`. |
| D9 | Tablero de citas marca como "retrasada" una cita confirmada o futura. | Cálculo de retraso que ignora estado y zona. | M5: "retrasada" solo si `status ∈ {scheduled, confirmed}` y `now(Lima) > starts_at + 10 min`. | Test unitario `isLate()`. |
| D10 | Pantalla de acceso en inglés aunque la cuenta esté en español. | Locale ligado al usuario. | Locale `es` global por defecto. | Test: `/login` contiene "Ingresar". |
| D11 | Botones de envío al paciente a un clic en estados borrador. | — | §4.8: confirmación previa con vista del texto. | Test de UI. |
| D12 | Mensajes de error de la API en inglés. | Traducciones incompletas. | `lang/es` completo + test que recorre las reglas usadas. | `TranslationsCompletenessTest`. |
| D13 | Arrastrar/soltar para marcar transposición falla; aparato fijo a veces requiere doble clic; lápiz no pasa al presupuesto; "agregar procedimiento" guarda otra pieza; cantidad × precio no calcula (fallas de la demo de referencia, reunión del 7 oct). | Interacciones frágiles y valores por índice. | M6/M7: selección por dos toques (sin drag & drop), creación en un solo `pointerup`, trazo siempre asociado a una pieza, valor guardado = número FDI, subtotal calculado en servidor. | QA-01…QA-14 (M6/M7). |

---

## 6. Módulos en orden de construcción

| Orden | Módulo | Depende de | Prompt |
|---|---|---|---|
| M0 | Fundamentos del proyecto (setup, zona horaria, dinero, validación, layout, CI) | — | Prompt 0 |
| M1 | Acceso, usuarios, roles, permisos y auditoría | M0 | Prompt 1 |
| M2 | Configuración del consultorio (datos fiscales, horarios, sillones, feriados, plantillas, series) | M1 | Prompt 2 |
| M3 | Catálogo de servicios y listas de precios | M2 | Prompt 3 |
| M4 | Pacientes, anamnesis y archivos | M3 | Prompt 4 |
| M5 | Agenda y citas (bloqueo de solapes, llegada y espera) | M4 | Prompt 5 |
| M6 | Odontograma MINSA (6A base y FDI · 6B catálogo y símbolos · 6C modos de marcado · 6D reglas automáticas y versiones) | M4 | Prompts 6A–6D |
| M7 | Plan de tratamiento y presupuesto (automático desde hallazgos, PDF, aceptación) | M3, M6 | Prompt 7 |
| M8 | Atención clínica: evolución y procedimientos realizados | M5, M7 | Prompt 8 |
| M9 | Caja y cobros (asignaciones, saldo a favor, cierre de caja) | M7 | Prompt 9 |
| M10 | Comprobantes electrónicos SUNAT + proveedor OSE/PSE intercambiable (driver `fake` por defecto) | M9, M2.T | Prompt 10 |
| M11 | Recall y seguimiento por WhatsApp (wa.me) | M5, M8 | Prompt 11 |
| M12 | API pública de disponibilidad y reserva | M5 | Prompt 12 |
| M12B | Portal de pacientes (código OTP / enlace mágico, citas, presupuestos, pagos, comprobantes, datos) | M12, M7, M9, M10 | Prompt 12B |
| M13 | Tablero de inicio y reportes | M5–M12B | Prompt 13 |
| M14 | PWA, móvil, seguridad, rendimiento y QA final | todos | Prompt 14 |

Formato de cada módulo: **Objetivo · Pantallas · Campos y validaciones (mensaje por campo) · Reglas de negocio · Cálculos · Estados y transiciones · Casos de prueba (Pest)**.

---

### M0. Fundamentos del proyecto

**Objetivo:** dejar listas las bases que todos los módulos reutilizan, para que ninguno reinvente fechas, dinero ni errores.

**Entregables:**
- Proyecto Laravel 11, PHP 8.3, MySQL 8, Breeze (Livewire), Tailwind, Alpine, Pest, Pint, Larastan.
- `config/app.php` timezone `UTC`, locale `es`, fallback `es`, faker `es_PE`. `config/clinic.php` (zona, moneda, IGV por defecto).
- `App\Support\ClinicClock`, `App\Support\Money` (wrapper de `BigDecimal`), cast `App\Casts\Money`, `App\Support\MoneyFormatter` (`S/ 1,234.50`), `App\Support\AmountInWords` (importe en letras para comprobantes).
- Helpers Blade: `fmt_date()`, `fmt_datetime()`, `fmt_time()`, `fmt_money()`.
- `lang/es` completo (`laravel-lang/lang`) + `lang/es/attributes.php` propio.
- Componentes Blade base: `x-input`, `x-select`, `x-date`, `x-money`, `x-phone`, `x-document-input` (tipo + número), `x-field-error`, `x-form-error-summary`, `x-confirm-dialog`, `x-toast`, `x-empty-state`, `x-badge-status` (color por enum).
- Layout autenticado: barra lateral (Inicio, Agenda, Pacientes, Seguimiento, Caja, Comprobantes, Reportes, Configuración) y barra inferior en móvil.
- Hook global de errores Livewire (§4.5.5).
- `App\Exceptions\DomainRuleException` + render JSON/HTML amigable.
- CI (GitHub Actions): Pint, Larastan, Pest con MySQL 8 de servicio.

**Casos de prueba:**
- `ClinicClockTest`: `today()` a las 23:30 Lima del 9-oct devuelve `2026-10-09` aunque en UTC sea 10-oct; `fromLocal('2026-10-12','10:00')` → `2026-10-12 15:00:00 UTC`.
- `MoneyTest`: `0.1 + 0.2 = 0.30`; `round(100/1.18, 2) = 84.75`; formato `S/ 1,234.50`.
- `AmountInWordsTest`: `108.00` → "CIENTO OCHO CON 00/100 SOLES"; `1550.50` → "MIL QUINIENTOS CINCUENTA CON 50/100 SOLES".
- `TranslationsCompletenessTest`: toda regla usada tiene mensaje en `lang/es`.

---

### M1. Acceso, usuarios, roles y auditoría

**Objetivo:** que solo personal autorizado entre y que cada quien vea y haga lo que su rol permite.

**Pantallas:** Ingresar · Olvidé mi contraseña · Mi perfil (nombre, teléfono, contraseña, color de agenda) · Configuración › Equipo (lista de usuarios, crear/editar, desactivar) · Configuración › Auditoría (filtro por usuario, acción, fechas).

**Campos y validaciones (usuario):**
| Campo | Reglas | Mensaje |
|---|---|---|
| `name` | requerido, 3–120 | "Escribe el nombre completo (mínimo 3 letras)." |
| `email` | requerido, email:rfc,dns, único | "Ese correo ya está registrado para otro usuario." |
| `role` | requerido, `admin`/`dentist`/`assistant` | "Elige un rol." |
| `title_prefix` | opcional, `Dr.`/`Dra.` | "Elige Dr. o Dra." |
| `cop_number` | requerido si rol = dentist, `^\d{3,6}$` | "Ingresa el número de colegiatura (COP) del odontólogo." |
| `agenda_color` | requerido, `#RRGGBB`, único entre activos | "Ese color ya lo usa {nombre}. Elige otro." |
| `password` (alta) | mín. 10, letras y números, confirmada | "La contraseña debe tener al menos 10 caracteres con letras y números." |
| `can_view_clinical` | booleano, solo editable si rol = assistant | — |

**Reglas de negocio:**
- Alta de usuarios solo por admin; se define contraseña temporal y se obliga a cambiarla en el primer ingreso (`users.must_change_password`).
- Bloqueo por intentos: 5 fallos en 10 min por email+IP → espera de 10 min ("Demasiados intentos. Vuelve a intentarlo en 10 minutos.").
- Desactivar usuario (no borrar) cierra sus sesiones; sus citas futuras se listan para reasignar.
- No se puede desactivar ni degradar al último admin activo.
- Sesión expira tras 8 h de inactividad (configurable); "Recordarme" máx. 30 días.
- 2FA (TOTP) opcional, recomendado para admin.

**Agenda multi-odontólogo en Equipo:** casilla "Ve la agenda de todos" por odontólogo (otorga/retira el permiso directo `appointments.view_all`, auditado). Por defecto desmarcada.

**Casos de prueba:** login correcto/incorrecto con mensajes en español; throttle a los 5 intentos; seed: `dentist` tiene `appointments.view_own` y no `view_all`, `assistant` y `admin` tienen `view_all`; marcar la casilla da `view_all` solo a ese odontólogo y queda en auditoría; asistente sin `can_view_clinical` recibe 403 en `/patients/{id}/clinical` y no ve la pestaña; asistente con el permiso ve en solo lectura; último admin no se puede degradar; color duplicado rechazado; cada login queda en `audit_logs`.

---

### M2. Configuración del consultorio

**Objetivo:** datos que alimentan comprobantes, agenda, mensajes y API pública.

**Pantallas (solo admin):** Datos del consultorio · Horario de atención · Sillones · Horarios por profesional · Feriados y bloqueos · Plantillas de WhatsApp · **Configuración tributaria** (M2.T, incluye series) · Reserva en línea · Portal de pacientes (parámetros de M12B: activar, canales, TTL, intentos, inactividad, auto-confirmación).

**Campos y validaciones principales:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `trade_name` | requerido, 2–150 | "Escribe el nombre del consultorio." |
| `ruc` | opcional; si existe, regla RUC | "El RUC no es válido. Verifica los 11 dígitos." |
| `legal_name` | requerido si hay RUC | "Escribe la razón social tal como figura en SUNAT." |
| `fiscal_address` | requerido si hay RUC | "Escribe el domicilio fiscal." |
| `whatsapp_e164` | celular válido | "Ingresa un celular válido de 9 dígitos que empiece con 9." |
| `clinic_hours[*].start_time/end_time` | `H:i`, fin > inicio, sin solape en el mismo día | "La hora de cierre debe ser posterior a la de apertura." / "Este turno se cruza con otro del mismo día." |
| `professional_schedules` | dentro del horario del consultorio | "El horario del profesional debe estar dentro del horario de atención del consultorio." |
| `schedule_exceptions.ends_at` | > `starts_at` | "La fecha final debe ser posterior a la inicial." |
| `slot_minutes` | 5, 10, 15, 20, 30 | "Elige un intervalo válido." |
| `quote_validity_days` | 7–180 | "La validez debe estar entre 7 y 180 días." |
| `message_templates.body` | 1–1000, solo variables permitidas | "La variable {xyz} no existe. Usa: {paciente}, {clinica}, {fecha}, {hora}, {servicio}, {doctor}, {codigo}, {monto}, {enlace}." |
| `document_series.series` | factura `^F[A-Z0-9]{3}$`, boleta `^B[A-Z0-9]{3}$`, único por tipo | "La serie de factura debe empezar con F y tener 4 caracteres (ej. F001)." |
| `document_series.next_number` | ≥ 1, no menor al último emitido + 1 | "El correlativo no puede ser menor a {n}, que ya fue usado." |

**Reglas de negocio:**
- Crear una excepción (feriado/vacaciones) que se cruza con citas existentes **no** las cancela: muestra la lista de citas afectadas para reprogramar.
- Cambiar el horario no afecta citas ya creadas; solo la disponibilidad futura.
- Plantillas: botón "volver al texto original" (`default_body`) y vista previa con datos de ejemplo.
- Seeds de plantillas (texto propio), claves: `appointment_confirmation`, `appointment_reminder`, `recall_notice_1`, `recall_notice_2`, `recall_notice_3`, `quote_follow_up`, `birthday`, `payment_reminder`, `post_care`, `online_booking_received`, `online_booking_confirmed`, `online_booking_rejected`.

**Casos de prueba:** RUC `20100066603` aceptado (dígito verificador correcto) y `20100066604` rechazado; turnos solapados rechazados; plantilla con variable desconocida rechazada; serie `F001` duplicada rechazada; bajar correlativo por debajo del último emitido rechazado.

#### M2.T Configuración tributaria (sin tocar código)
**Objetivo:** que el contador o el titular cambien tipo de contribuyente, régimen, IGV, afectación por servicio y series desde una pantalla, sin desplegar código. El sistema **no decide** el régimen: aplica lo que se configure.

**Pantalla "Configuración tributaria"** (permiso `tax_settings.manage`), con pestañas:
1. **Contribuyente**: RUC, razón social, domicilio fiscal, ubigeo, `taxpayer_type` (RUC 10 persona natural con negocio / RUC 20 persona jurídica), `tax_regime` (Nuevo RUS, RER, MYPE Tributario, General).
2. **IGV**: `igv_rate` (por defecto 18.00), `prices_include_igv`, `default_igv_affectation` (10 gravado / 20 exonerado / 30 inafecto) y una vista previa calculada ("S/ 120.00 → valor S/ 101.69 + IGV S/ 18.31").
3. **Afectación por servicio**: tabla de servicios por categoría con selector 10/20/30 (`services.igv_affectation`), cambio masivo por categoría y botón "Aplicar afectación por defecto a todos".
4. **Series**: `document_series` (factura, boleta, NC de factura, NC de boleta), próximo número, activar/desactivar, vista previa `B001-00000001`.
5. **Proveedor de facturación electrónica**: enlace a M10.P (permiso `integrations.manage`).

**Validaciones:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `taxpayer_type` | requerido si hay RUC; `ruc10` exige RUC que empiece con 10, `ruc20` con 20 | "Tu RUC empieza con {xx}: corresponde a {tipo}. Revisa el tipo de contribuyente." |
| `tax_regime` | requerido si hay RUC; enum `TaxRegime` | "Elige el régimen tributario." |
| `tax_regime = nuevo_rus` | sin series de factura activas ni facturas en borrador | "En el Nuevo RUS no se emiten facturas. Desactiva la serie {F001} o cambia de régimen." / "Hay {n} facturas en borrador: elimínalas antes de cambiar al Nuevo RUS." |
| `igv_rate` | 0.00–30.00, 2 decimales | "La tasa de IGV debe estar entre 0 % y 30 %." |
| `default_igv_affectation`, `services.igv_affectation` | `10`/`20`/`30` | "Elige la afectación al IGV." |
| Series | reglas de M2 | mensajes de M2 |

**Reglas de negocio:**
- Los cambios aplican **solo a documentos nuevos**: presupuestos (`quote_items.igv_affectation`) y comprobantes (`sales_document_items.igv_rate`, `igv_affectation`) guardan su snapshot; nada emitido se recalcula.
- `tax_regime = nuevo_rus`: solo boletas y NC de boleta; activar una serie de factura se rechaza con el mensaje anterior.
- Todo cambio queda en `audit_logs` (`tax_settings.updated`) con antes/después y la pantalla avisa: "Estos cambios afectan los comprobantes que emitas desde ahora. Consúltalo con tu contador."
- Sin RUC y régimen configurados no se emite ningún comprobante ("Configura el RUC y el régimen del consultorio antes de emitir comprobantes.").

**Casos de prueba:** `ruc10` con RUC `20100066603` rechazado y `ruc20` aceptado; cambiar a `nuevo_rus` con F001 activa rechazado y, tras desactivarla, aceptado; con `nuevo_rus` crear borrador de factura → error; `igv_rate = 35` rechazado; cambiar la tasa no altera comprobantes emitidos ni presupuestos generados y sí el siguiente borrador; cambio masivo de afectación por categoría; `assistant` y `dentist` reciben 403; cada cambio crea registro de auditoría.

---

### M3. Catálogo de servicios y listas de precios

**Objetivo:** catálogo editable con precios en soles que alimenta planes, presupuestos, agenda y comprobantes.

**Pantallas:** Configuración › Servicios (tabla por categoría, búsqueda por código/nombre, edición en línea del precio por lista) · Listas de precios (Normal + convenios).

**Campos y validaciones (servicio):**
| Campo | Reglas | Mensaje |
|---|---|---|
| `code` | requerido, `^[A-Z0-9-]{2,20}$`, único | "El código ya existe." / "Usa solo mayúsculas, números y guiones." |
| `name` | requerido, 3–150 | "Escribe el nombre del servicio." |
| `category_id` | requerido, existe | "Elige una categoría." |
| `charge_mode` | enum | "Elige cómo se cobra." |
| `default_duration_min` | 5–480, múltiplo de 5 | "La duración debe ser múltiplo de 5 minutos (5 a 480)." |
| `price` (por lista) | null o 0.00–99 999.99, 2 decimales | "Ingresa un precio válido en soles (ej. 120.00)." |
| `igv_affectation` | `10`/`20`/`30` | "Elige la afectación al IGV." |
| `recall_months` | null o 1–36 | "El control debe programarse entre 1 y 36 meses." |

**Reglas de negocio:**
- `charge_mode`: `per_tooth` → cantidad por defecto = número de piezas; `per_service` → 1 (boca completa o una vez); `per_unit` → cantidad editable (ej. 3 radiografías).
- **Regla de precios (decisión v1.1):** solo hay 4 precios conocidos (S/ 120.00 resina simple, S/ 160.00 resina compuesta, S/ 550.00 endodoncia, S/ 15.00 radiografía periapical por unidad). Todos los demás servicios se siembran **sin precio** (`service_prices.price = NULL`); no existe precio por defecto ni se asume 0.00 (0.00 solo si alguien lo escribe a propósito, p. ej. evaluación gratuita). En el catálogo se ven con la etiqueta "Sin precio" y un filtro "Solo sin precio".
- Un servicio sin precio: se puede **sugerir** desde el odontograma y **agregar al plan** en elaboración (la línea muestra "Sin precio", `unit_price`/`subtotal` quedan NULL y el total del plan dice "Total parcial · faltan precios de N servicios"), pero **no se puede generar ni entregar un presupuesto** mientras alguna línea no tenga precio ("Falta definir el precio de {servicio}. Defínelo en el catálogo o fija un precio para esta línea."). Se resuelve de dos formas: (a) quien tenga `services.manage` define el precio en el catálogo (enlace directo desde el mensaje) y las líneas `price_source = catalog` sin precio se actualizan; (b) quien tenga `prices.override` fija un precio solo para esa línea (`price_source = override`), sin tocar el catálogo.
- Precio de la línea = precio de la lista del paciente; si la lista no tiene precio para ese servicio, se usa la lista por defecto.
- Cambiar un precio no altera presupuestos ya generados (son fotos).
- Servicios con historial no se eliminan: se desactivan.
- Seed: ver `modelo_datos.md` §5 (precios conocidos S/ 120, 160, 550, 15).

**Casos de prueba:** seed trae los 4 precios y el resto con `price = NULL` (ninguno en 0.00); vaciar un precio en la edición en línea guarda NULL; precio `12.345` rechazado; servicio desactivado no aparece en buscadores pero sí en planes antiguos; precio por convenio prevalece sobre Normal; fallback a Normal si convenio sin precio.

---

### M4. Pacientes, anamnesis y archivos

**Objetivo:** historia clínica digital desde el primer contacto, sin duplicados, con alertas médicas visibles.

**Pantallas:**
- **Directorio**: búsqueda instantánea por nombre, apellidos, DNI, HC o celular (sin acentos, debounce 250 ms); filtros: estado, con saldo pendiente, con recall vencido, sin contacto; orden por apellido, última visita, alta reciente. Fila: nombre, HC, documento, celular con botones llamar/WhatsApp, saldo, próxima cita.
- **Nuevo paciente** (pantalla completa, dos bloques): datos personales + contacto + apoderado (si menor) y anamnesis. Tres botones: **Guardar**, **Guardar y abrir odontograma**, **Guardar y agendar** (requisito del odontólogo).
- **Ficha** con pestañas: Resumen (próxima cita, plan activo con avance, saldo, hallazgos sin tratar, alertas médicas, último contacto) · Datos · Anamnesis · Odontograma · Planes y presupuestos · Citas · Evolución · Pagos y comprobantes · Archivos · Actividad.
- Acción **Archivar** (y reactivar). **Fusionar duplicados** (admin).

**Campos y validaciones (paciente):**
| Campo | Reglas | Mensaje |
|---|---|---|
| `first_names` | requerido, 2–80, letras/espacios/apóstrofe/guion | "Escribe los nombres del paciente." |
| `paternal_surname` | requerido, 2–60 | "Escribe el apellido paterno." |
| `maternal_surname` | opcional, 2–60 | "El apellido materno debe tener al menos 2 letras." |
| `document_type` + `document_number` | §4.3; único | Mensajes de §4.3 / "Ya existe un paciente con este documento…" |
| `birth_date` | requerida, fecha ≤ hoy (Lima), ≥ 1900-01-01 | "La fecha de nacimiento no puede ser futura." |
| `sex` | opcional, enum | — |
| `phone` | requerido salvo que haya apoderado con celular; §4.4 | "Ingresa un celular válido de 9 dígitos que empiece con 9 (ej. 987 654 321)." |
| `email` | opcional, `email:rfc` | "Escribe un correo válido (ej. nombre@correo.com)." |
| `guardian_*` | requeridos si edad < 18 | "El paciente es menor de edad: registra a su apoderado (nombre, documento y celular)." |
| `billing_document_type = ruc` | `billing_document_number` RUC válido + `billing_name` + `billing_address` | "Para emitir factura necesitas RUC, razón social y dirección." |
| `data_consent` | aceptado (checkbox) en alta presencial | "Confirma que el paciente aceptó el tratamiento de sus datos personales." |
| Anamnesis `allergies` | requerido si `has_allergies = true` | "Indica a qué es alérgico el paciente." |

**Reglas de negocio:**
- Edad calculada con la fecha Lima; dentición sugerida para el odontograma: < 6 años decidua, 6–12 mixta, ≥ 13 permanente.
- Detección de duplicados al escribir: mismo documento (bloquea) o mismo celular + apellido (avisa con enlace "¿Es esta persona?").
- Nombre mostrado: "Apellido paterno Apellido materno, Nombres"; en mensajes se usa `preferred_name` o el primer nombre.
- **Alertas médicas** (alergias, anticoagulantes, embarazo, condiciones sistémicas): franja roja visible en ficha, agenda (ícono en la cita), odontograma y atención, también para asistentes.
- Archivar oculta del directorio y de recalls; conserva todo. Pacientes `prospect` (reserva web) solo aparecen con filtro "Prospectos".
- Fusionar: mueve citas, planes, pagos, archivos y odontogramas al paciente que se conserva; deja registro en auditoría; no se puede deshacer.
- Archivos: JPG/PNG/WEBP/PDF/DICOM (.dcm) hasta 20 MB; disco privado; miniaturas; URL firmada de 10 min; categoría obligatoria; se pueden asociar piezas.
- IHO-S simplificado (opcional en anamnesis): 6 piezas índice (16V, 11V, 26V, 36L, 31V, 46L), placa y cálculo 0–3; `score = promedio placa + promedio cálculo` (solo celdas con valor); interpretación 0–1.2 bueno, 1.3–3.0 regular, 3.1–6.0 malo.

**Estados:** `active ↔ archived`; `prospect → active` (al confirmar reserva web o completar datos); `prospect → archived` (purga a los 90 días sin cita).

**Casos de prueba (Pest):**
- Alta válida crea `HC-000001` y anamnesis vacía en una transacción.
- DNI `1234567` → error en `document_number` con el mensaje exacto; el HTML no contiene "422".
- Celular `abc` y email `no-es-email` → dos errores, cada uno bajo su campo.
- DNI duplicado → error con nombre y HC del existente.
- Menor de 17 años sin apoderado → error en `guardian_name`.
- Fecha de nacimiento mañana (Lima) → error.
- "Guardar y abrir odontograma" redirige a `/patients/{id}/odontogram`.
- Asistente sin permiso clínico no ve la pestaña Anamnesis completa pero sí la franja de alertas.
- Búsqueda "perez" encuentra "Pérez"; búsqueda por `987654321` encuentra `+51987654321`.

---

### M5. Agenda y citas

**Objetivo:** agendar sin cruces, con vista clara del día y flujo de llegada y espera.

**Pantallas:**
- **Agenda**: vistas Día (columnas por profesional o por sillón), Semana y Mes; navegación anterior/siguiente/hoy; filtros por profesional y sillón; franjas fuera de horario y feriados sombreadas; línea de "ahora" (hora Lima); clic en hueco libre abre "Nueva cita" con fecha/hora/profesional precargados.
- **Tablero del día** (columnas): Por llegar · En espera · En atención · Atendidas · No asistió/Canceladas. Cambios por botones (no depende de arrastrar).
- **Diálogo de cita**: paciente (buscador con alta rápida), profesional, sillón, servicio (duración por defecto), fecha, hora de inicio, duración (15/30/45/60/90/120 o libre múltiplo de `slot_minutes`), tratamientos del plan a realizar (multi-selección de ítems `pending`), motivo, notas. Botones: Guardar · Cancelar cita (con motivo) · WhatsApp de confirmación (abre wa.me con plantilla).
- **Solicitudes web**: bandeja de `online_booking_requests` con estado `received` (confirmar / rechazar con motivo / reprogramar).

**Campos y validaciones:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `patient_id` | requerido, paciente activo o prospecto | "Elige un paciente." |
| `dentist_id` | requerido, usuario activo con rol dentist/admin con COP | "Elige el profesional que atenderá." |
| `room_id` | opcional, sillón activo | "Ese sillón no está disponible." |
| `date` | requerida, `Y-m-d`; no pasada salvo permiso (registro tardío) | "No puedes agendar en una fecha pasada." |
| `start_time` | requerida, `H:i`, múltiplo de `slot_minutes` | "La hora debe ser en intervalos de 15 minutos (ej. 10:00, 10:15)." |
| `duration_min` (campo del formulario; en BD se guarda `ends_at`) | 5–480, múltiplo de 5 | "La duración debe estar entre 5 y 480 minutos." |
| Horario | dentro de `clinic_hours` ∩ `professional_schedules` y fuera de `schedule_exceptions` | "El Dr(a). {nombre} no atiende el {día} a esa hora. Su horario es de {inicio} a {fin}." / "Ese día es feriado: {motivo}." |
| Solape profesional | ver M5.4 | **"El Dr(a). {nombre} ya tiene una cita de {hh:mm} a {hh:mm} ({paciente}). Elige otro horario."** (en `start_time`) |
| Solape sillón | ver M5.4 | **"El {sillón} está ocupado de {hh:mm} a {hh:mm}. Elige otro sillón u horario."** (en `room_id`) |
| Solape paciente | ver M5.4 | **"{paciente} ya tiene una cita de {hh:mm} a {hh:mm} ese día."** (en `patient_id`) |
| `cancel_reason` | requerido al cancelar, 3–255 | "Indica el motivo de la cancelación." |

**Visibilidad (§3.3):** todas las vistas de agenda, el tablero del día y las búsquedas de citas usan `Appointment::visibleTo(auth()->user())` y cada acción pasa por `AppointmentPolicy`. Un odontólogo con solo `view_own` ve únicamente su columna y el selector de profesional solo lo lista a él. Admin y asistente ven todas y filtran por profesional.

**M5.4 Bloqueo de solapes (regla dura, corrige D3):**
1. Único punto de escritura: `AppointmentBookingService::create(array $data)` / `reschedule()` / `changeResources()`. Ningún componente escribe `starts_at/ends_at/dentist_id/room_id` directamente.
2. Dentro de `DB::transaction(fn () => …, attempts: 3)`:
   a. Bloquear en orden fijo para evitar interbloqueos: `User::whereKey($dentistId)->lockForUpdate()->first()`, luego `Room::whereKey($roomId)->lockForUpdate()` (si hay), luego `Patient::whereKey($patientId)->lockForUpdate()`.
   b. Consultar choques: `Appointment::whereIn('status', AppointmentStatus::blocking())->where('starts_at', '<', $end)->where('ends_at', '>', $start)->where(fn($q) => $q->where('dentist_id', …)->orWhere('room_id', …)->orWhere('patient_id', …))->when($ignoreId, …)`.
   c. Si hay choque → `ValidationException::withMessages([...])` con el campo y mensaje correspondiente (API: 409 `slot_unavailable`). **No existe opción de "guardar de todos modos".**
   d. Validar horario y excepciones con `AvailabilityService::isWithinWorkingHours()`.
   e. Insertar/actualizar y registrar auditoría.
3. Cancelar o marcar "no asistió" libera el horario.
4. El mismo servicio lo usan el panel, la API pública, el portal de pacientes (M12B) y la reprogramación.
5. El chequeo de cruce ignora la visibilidad (es global); si la cita en conflicto no es visible para el usuario, el mensaje omite el nombre del paciente (§3.3).

**Estados y transiciones (`AppointmentStatus`):**
| Desde → Hacia | Quién | Condición / efecto |
|---|---|---|
| (nuevo) → `scheduled` | personal | creación en panel |
| (nuevo) → `requested` | API pública | bloquea el horario; expira a las `online_request_ttl_hours` |
| `requested` → `scheduled`/`confirmed` | personal | confirma solicitud web; paciente `prospect` → `active` si completa datos |
| `requested` → `cancelled` | personal (rechazo), paciente (token) o job de expiración | motivo obligatorio |
| `scheduled` → `confirmed` | personal | `confirmed_at` |
| `scheduled`/`confirmed` → `waiting` | personal | llegó: `checked_in_at` |
| `waiting` → `in_chair` | personal | `started_at` |
| `in_chair` → `completed` | profesional | `completed_at`; actualiza `patients.last_visit_on` (fecha Lima); abre registro de atención (M8) |
| `scheduled`/`confirmed` → `no_show` | personal | solo después de `starts_at` |
| `scheduled`/`confirmed`/`waiting` → `cancelled` | personal | motivo obligatorio |
| `completed`, `no_show`, `cancelled` | — | finales (para reprogramar se crea cita nueva con `rescheduled_from_id`) |
Transición inválida → mensaje "No se puede pasar una cita {estado actual} a {estado nuevo}."

**Cálculos:** `ends_at = starts_at + duration_min`; "retrasada" (D9) solo si `status ∈ {scheduled, confirmed}` y `now(Lima) > starts_at + 10 min`; tiempo en sala = `started_at − checked_in_at`.

**Casos de prueba (Pest):**
- Crear 10:00–11:00 con Dr. A; intentar 10:30–11:30 con Dr. A → error en `start_time`, no se crea.
- Mismo sillón con otro profesional → error en `room_id`.
- Mismo paciente con otro profesional y sillón → error en `patient_id`.
- 11:00–12:00 tras 10:00–11:00 → permitido (bordes).
- Cita `cancelled` o `no_show` en el horario → no bloquea.
- Reprogramar una cita sobre sí misma (mover 15 min) → permitido (se ignora su propio id).
- Concurrencia: dos procesos (`pcntl_fork` o dos conexiones con transacciones abiertas) intentan el mismo hueco → exactamente una cita creada.
- Fuera de horario del profesional → error con su horario en el mensaje.
- Feriado → error con el motivo.
- Cita creada para 12-oct 10:00 Lima se guarda `15:00 UTC` y se muestra 10:00.
- `isLate()` falso para cita confirmada futura.
- Transición `completed → scheduled` rechazada.
- Visibilidad: Dr. A (solo `view_own`) no ve en la agenda la cita del Dr. B y recibe 403 al abrirla por URL o al intentar moverla; con `view_all` concedido la ve; el asistente ve ambas.
- Dr. A con solo `view_own` intenta crear una cita para el Dr. B → error en `dentist_id` "Solo puedes agendar citas en tu propia agenda."
- Cruce con una cita no visible → mensaje sin nombre del paciente.

---

### M6. Odontograma MINSA (NTS N.° 188-MINSA/DGIESP-2022)

**Objetivo:** registrar hallazgos tal como manda la norma (numeración FDI, solo azul y rojo, recuadros de siglas, especificaciones y observaciones), rápido en tablet y celular, y alimentar automáticamente el plan y el presupuesto.

#### M6.0 Principios normativos que el software respeta
| NTS | Cómo se implementa |
|---|---|
| 5.4 Numeración FDI dígito dos | Piezas guardadas con su número FDI. |
| 5.6 Un odontograma por paciente; hallazgos inalterables | Un solo odontograma `active` por paciente (índice único). Los hallazgos guardados no se editan ni borran: se **anulan con motivo** y quedan visibles en el historial. |
| 5.8 Solo hallazgos, no procedimientos por hacer | Los procedimientos van en el plan (M7). "Extracción indicada" se trata como **convención propia de la clínica** (`is_custom = true`), separada del catálogo oficial. |
| 5.10–5.11 Al iniciar y al culminar el plan; nuevo odontograma al reingreso | Tipos `initial`, `evolution`, `final`; botón "Cerrar y abrir nuevo odontograma" (versiones). |
| 5.12–5.13 Solo azul (bueno/no patológico) y rojo (malo/temporal/patológico) | `color_rule` por hallazgo; la paleta del lienzo solo tiene `#1C4FD1` (azul) y `#C0271F` (rojo); el gráfico base en negro/gris. |
| 5.14 Especificaciones / 5.15 Observaciones | Dos campos de texto con dictado por voz opcional. |
| 5.16 Varios hallazgos por pieza | El recuadro de la pieza concatena todas las siglas, cada una en su color. |
| 5.17 Gráfico único | Un solo componente de dibujo para pantalla y PDF. |

#### M6A. Base visual, numeración y dentición
- Lienzo SVG con `viewBox` fijo y escalado al ancho. Cada pieza: recuadro de siglas (arriba en superiores, abajo en inferiores), número, raíz(es) según tipo (1 en anteriores; 2 en primeros premolares superiores y molares inferiores; 3 en molares superiores) y corona en vista oclusal con 5 zonas: V, L/P, M, D y O/I.
- La cara **M siempre apunta a la línea media** (se invierte en cuadrantes 1/4 vs 2/3 y 5/8 vs 6/7).
- Dentición: Permanente (32), Decidua (20) o Mixta (52, orden del Anexo pág. 22: recuadros + 18–28; recuadros + 55–65; 85–75 + recuadros; 48–38 + recuadros). Valor por defecto según edad; cambiar de dentición **no borra hallazgos**, solo cambia qué piezas se ven.
- Pie: Especificaciones, Observaciones, fecha del odontograma (Lima), profesional.
- Accesibilidad: cada zona con `aria-label` ("Pieza 16, cara oclusal"), navegación por teclado, zonas táctiles ≥ 32 px con zoom/paneo con dos dedos.
- **Una sola implementación del dibujo**: `App\Odontogram\SvgRenderer` (PHP) genera el SVG a partir de los hallazgos; la vista Livewire lo inserta y Alpine añade la interacción; el PDF usa el mismo renderer. Los símbolos son parciales Blade en `resources/views/odontogram/symbols/{code}.blade.php`.

#### M6B. Catálogo MINSA como datos y símbolos
Catálogo completo cargado desde `database/data/minsa_hallazgos.json` en `minsa_findings` (38 numerales + extra propio). Columnas y vocabulario en `modelo_datos.md` §2.6.

| # | code | Numeral | Hallazgo | Siglas | color_rule | marking_type | Pág. |
|---|---|---|---|---|---|---|---|
| 1 | `aparato_ortodontico_fijo` | 6.1.1 | Aparato ortodóntico fijo | — | azul_bueno_rojo_malo | rango_piezas | 6 |
| 2 | `aparato_ortodontico_removible` | 6.1.2 | Aparato ortodóntico removible | — | azul_bueno_rojo_malo | arcada | 6 |
| 3 | `corona` | 6.1.3 | Corona | CM, CF, CMC, CV, CLM | azul_bueno_rojo_malo | pieza_grafico+recuadro | [6, 7] |
| 4 | `corona_temporal` | 6.1.4 | Corona temporal | CT | siempre_rojo | pieza_grafico+recuadro | 7 |
| 5 | `defectos_desarrollo_esmalte` | 6.1.5 | Defectos de desarrollo del esmalte (DDE) | O, PE | siempre_rojo | recuadro_sigla | [7, 8] |
| 6 | `diastema` | 6.1.6 | Diastema | — | siempre_azul | entre_piezas | 8 |
| 7 | `edentulo_total` | 6.1.7 | Edéntulo total superior / inferior | — | siempre_azul | arcada | 8 |
| 8 | `espigo_munon` | 6.1.8 | Espigo – muñón | — | azul_bueno_rojo_malo | pieza_grafico | 9 |
| 9 | `fosas_fisuras_profundas` | 6.1.9 | Fosas y fisuras profundas | FFP | siempre_azul | recuadro_sigla | 9 |
| 10 | `fractura` | 6.1.10 | Fractura dental | — | siempre_rojo | pieza_grafico | 9 |
| 11 | `fusion` | 6.1.11 | Fusión | — | siempre_azul | numero_pieza | 10 |
| 12 | `geminacion` | 6.1.12 | Geminación | — | siempre_azul | numero_pieza | 10 |
| 13 | `giroversion` | 6.1.13 | Giroversión | — | siempre_azul | pieza_grafico | 10 |
| 14 | `impactacion` | 6.1.14 | Impactación | I | siempre_azul | recuadro_sigla | 11 |
| 15 | `implante_dental` | 6.1.15 | Implante dental | IMP | azul_bueno_rojo_malo | recuadro_sigla | 11 |
| 16 | `lesion_caries` | 6.1.16 | Lesión de caries dental | MB, CE, CD, CDP | siempre_rojo | cara+recuadro | 11 |
| 17 | `macrodoncia` | 6.1.17 | Macrodoncia | MAC | siempre_azul | recuadro_sigla | 12 |
| 18 | `microdoncia` | 6.1.18 | Microdoncia | MIC | siempre_azul | recuadro_sigla | 12 |
| 19 | `movilidad_patologica` | 6.1.19 | Movilidad patológica | M1, M2, M3 | siempre_rojo | recuadro_sigla | 12 |
| 20 | `pieza_ausente` | 6.1.20 | Pieza dentaria ausente | DNE, DEX, DAO | siempre_azul | pieza_grafico+recuadro | 13 |
| 21 | `pieza_en_clavija` | 6.1.21 | Pieza dentaria en clavija | — | siempre_azul | pieza_grafico | 13 |
| 22 | `pieza_ectopica` | 6.1.22 | Pieza dentaria ectópica | E | siempre_azul | recuadro_sigla | 13 |
| 23 | `pieza_en_erupcion` | 6.1.23 | Pieza dentaria en erupción | — | siempre_azul | pieza_grafico | 14 |
| 24 | `pieza_extruida` | 6.1.24 | Pieza dentaria extruida | — | siempre_azul | pieza_grafico | 14 |
| 25 | `pieza_intruida` | 6.1.25 | Pieza dentaria intruida | — | siempre_azul | pieza_grafico | 14 |
| 26 | `pieza_supernumeraria` | 6.1.26 | Pieza dentaria supernumeraria | S | siempre_azul | entre_piezas | 15 |
| 27 | `pulpotomia` | 6.1.27 | Pulpotomía | PP | azul_bueno_rojo_malo | pieza_grafico+recuadro | 15 |
| 28 | `posicion_anormal` | 6.1.28 | Posición anormal dentaria | M, D, V, P, L | siempre_azul | recuadro_sigla | 15 |
| 29 | `protesis_parcial_fija` | 6.1.29 | Prótesis dental parcial fija | — | azul_bueno_rojo_malo | rango_piezas | 16 |
| 30 | `protesis_completa` | 6.1.30 | Prótesis dental completa superior / inferior | — | azul_bueno_rojo_malo | arcada | 16 |
| 31 | `protesis_parcial_removible` | 6.1.31 | Prótesis dental parcial removible | — | azul_bueno_rojo_malo | rango_piezas | 16 |
| 32 | `remanente_radicular` | 6.1.32 | Remanente radicular | RR | siempre_rojo | recuadro_sigla | 17 |
| 33 | `restauracion_definitiva` | 6.1.33 | Restauración definitiva | AM, R, IV, IM, IE, C | azul_bueno_rojo_malo | cara+recuadro | 17 |
| 34 | `restauracion_temporal` | 6.1.34 | Restauración temporal | — | siempre_rojo | cara | 17 |
| 35 | `sellantes` | 6.1.35 | Sellantes | S | azul_bueno_rojo_malo | cara+recuadro | 18 |
| 36 | `superficie_desgastada` | 6.1.36 | Superficie desgastada | DES | siempre_rojo | pieza_grafico+recuadro | 18 |
| 37 | `tratamiento_conductos` | 6.1.37 | Tratamiento de conductos / pulpectomía | TC, PC | azul_bueno_rojo_malo | pieza_grafico+recuadro | [18, 19] |
| 38 | `transposicion` | 6.1.38 | Transposición dentaria | — | siempre_azul | entre_piezas | 19 |
| 39 | `extraccion_indicada` | — (propio) | Extracción indicada | EX | siempre_rojo | pieza_grafico+recuadro | — |

**Color (función pura `FindingColor::for(MinsaFinding $f, FindingCondition $c)`):** `siempre_azul` → azul; `siempre_rojo` → rojo; `azul_bueno_rojo_malo` → azul si `good`, rojo si `bad`. El selector "Buen estado / Mal estado" del panel solo se habilita para `azul_bueno_rojo_malo`. Siglas del recuadro con el mismo color del símbolo.

**Variantes (`requires_variant`):**
| Hallazgo | Variante a elegir | Siglas |
|---|---|---|
| Corona | tipo | CM metálica · CF fenestrada · CMC metal cerámica · CV veneer · CLM libre de metal |
| Pieza ausente | causa | DNE no erupcionada · DEX por extracción · DAO otras razones |
| Movilidad | grado | M1 · M2 · M3 (la norma no fija el máximo; se permiten 1–3 configurables) |
| Restauración definitiva | material | AM · R · IV · IM · IE · C |
| Tratamiento de conductos | tipo | TC · PC (pulpectomía) |
| Posición anormal | una o dos | M · D · V · P · L (ej. D/L) |
| DDE | tipo | O opacidad · PE pigmentación (fluorosis en Especificaciones) |
| Giroversión | sentido | horario / antihorario |
| Lesión de caries | sigla | MB y CDP manuales; CE/CD automáticas (M6D) |

**Panel de catálogo:** buscador (atajo `/`, sin acentos, por nombre o sigla: "cd" encuentra caries de dentina), "Recientes" (últimos 8 del usuario, guardados en `users.preferences` JSON), "Más usados" (top 8 del consultorio por conteo de `odontogram_findings` de los últimos 90 días), lista A–Z con índice, variantes en submenú, mini-ícono del símbolo en cada fila. Botón "Guía de símbolos" que genera la leyenda desde el mismo catálogo con numeral y página de la NTS.

**Dibujo por símbolo (resumen; detalle en el JSON `drawing`):** aparato fijo (cuadrado con cruz en las piezas extremas unidos por línea a nivel de ápices) · aparato removible (zig-zag en ápices de la arcada) · corona (**cuadrado** que bordea la corona + sigla; decisión confirmada por el odontólogo en v1.1, se descarta el círculo) · corona temporal (cuadrado rojo + CT) · diastema (")(" entre dos piezas) · edéntulo total (línea horizontal sobre la arcada) · espigo-muñón (línea en raíz + cuadrado en corona) · fractura (línea sobre corona/raíz) · fusión (dos circunferencias que se cruzan sobre los dos números) · geminación (circunferencia en el número) · giroversión (flecha curva) · pieza ausente (aspa + sigla) · clavija (triángulo) · en erupción (flecha en zig-zag hacia oclusal) · extruida / intruida (flecha vertical fuera de la pieza) · supernumeraria (círculo con S entre ápices) · pulpotomía (pulpa coronal pintada + PP) · prótesis fija (línea con verticales en pilares) · prótesis completa (dos líneas paralelas en la arcada) · prótesis removible (dos líneas paralelas sobre piezas reemplazadas) · tratamiento de conductos (línea vertical en raíz + TC/PC) · sellante (trazo por fisuras + S) · superficie desgastada (trazo rojo + DES) · caries y restauraciones (caras pintadas + sigla) · restauración temporal (solo contorno rojo de las caras) · transposición (dos flechas curvas cruzadas sobre los números) · solo sigla: DDE, FFP, I, IMP, MAC, MIC, M1–M3, E, posición, RR · **extracción indicada (propio)**: aspa roja + EX.

#### M6C. Modos de marcado
| Modo | Para | Gesto | Resultado |
|---|---|---|---|
| Por pieza (por defecto) | `recuadro_sigla`, `pieza_grafico`, `numero_pieza` | elegir hallazgo (+estado/variante) → **un toque** en la pieza | 1 hallazgo creado en `pointerup`; antirrebote de 300 ms para no duplicar por doble toque. **Nunca requiere doble clic.** |
| Por caras | `cara`, `cara+recuadro` | tocar una o varias caras de la misma pieza → "Listo" o tocar otra pieza confirma; `Esc` cancela | 1 hallazgo con `surfaces[]` |
| Entre dos piezas / rango | `entre_piezas`, `rango_piezas`, fusión | tocar pieza A y luego pieza B (**sin arrastrar y soltar**) | transposición: flechas cruzadas sobre A y B (ej. 36↔37; no adyacentes de la misma arcada permitidas con aviso, ej. 38→36) · diastema: entre A y B contiguas (incluye 11|21) · aparato fijo: A y B extremos, **se crea con esos dos toques** · prótesis fija: tramo A–B con pilares editables · prótesis removible: piezas reemplazadas seleccionables · supernumeraria: entre A y B · fusión: A y B vecinas |
| Arcada | `arcada` | elegir Superior/Inferior | aparato removible, prótesis completa, edéntulo total |
| Lápiz | cualquier hallazgo o "solo dibujo" | trazo libre rojo o azul con dedo o stylus (Pointer Events, presión, rechazo de palma) | al soltar, el trazo **se asocia a la pieza que más toca**; si es ambiguo, se pregunta "¿A qué pieza corresponde?" con candidatas + selector de cualquier pieza. **Ningún trazo queda sin pieza.** Luego se elige el hallazgo (o "solo dibujo", que igual queda vinculado a la pieza y puede pasar al presupuesto como línea manual). |
| Corregir | — | Deshacer/Rehacer (Ctrl+Z / Ctrl+Shift+Z, pila 50) **antes de guardar**; "Quitar marca" tocando el símbolo (antes de guardar) | Cambios en borrador local; se persisten en lote con "Guardar odontograma". Después de guardar: solo **Anular** con motivo (`odontogram.void_finding`). |

**Persistencia:** el componente Livewire recibe un lote de comandos `{op: add|remove, finding:{…}}` del store Alpine y los aplica en una transacción (`OdontogramService::applyBatch`). El servidor revalida cada hallazgo (pieza existe en la dentición, caras válidas para la pieza, variante requerida, color derivado de la regla) y ejecuta las reglas automáticas (M6D). Respuesta: SVG actualizado + lista de errores por comando ("Pieza 16: el hallazgo Corona requiere elegir el tipo.").

**Validaciones de hallazgo:**
| Caso | Mensaje |
|---|---|
| Pieza fuera de la dentición del odontograma | "La pieza {n} no corresponde a la dentición seleccionada." |
| Cara inexistente para la pieza (O en anterior → se guarda O pero se muestra I; no hay error) | — |
| `cara` sin caras | "Selecciona al menos una cara de la pieza {n}." |
| Variante faltante | "Elige {variante} para {hallazgo}." |
| `entre_piezas` en arcadas distintas | "Las dos piezas deben estar en la misma arcada." |
| Diastema en piezas no contiguas | "El diastema se marca entre dos piezas vecinas." |
| Caries o restauración sobre pieza ausente | "La pieza {n} está registrada como ausente." |
| Estado `good` en hallazgo `siempre_rojo` | se fuerza `bad` (sin error) |
| Anular sin motivo | "Escribe el motivo de la anulación (mínimo 5 caracteres)." |

#### M6D. Reglas automáticas y versiones
Funciones puras en `App\Odontogram\RuleEngine` con 100 % de cobertura:
1. **Caries por número de caras** (pedido del odontólogo; la NTS clasifica por profundidad): al registrar `lesion_caries` por caras sin sigla manual → 1 cara = **CE**, 2 o más caras de la misma pieza = **CD**. Al agregar o anular caras de caries en la misma pieza se recalcula (CE ↔ CD) creando el registro nuevo y anulando el anterior con motivo automático "Reclasificación automática por número de caras". **MB y CDP son manuales y la regla nunca las cambia.** Siempre rojo.
2. **Color estricto**: todo hallazgo en mal estado se dibuja y rotula en rojo; en buen estado, azul. Tratamiento de conductos/endodoncia en mal estado → línea y sigla **rojas** (corrige el fallo reportado).
3. **Extracción indicada** (propio): aspa roja + EX. Cuando el procedimiento de exodoncia se registra como realizado (M8), se propone `pieza_ausente` con **DEX** en azul y la extracción indicada queda `resolved_at`.
4. **Remanente radicular**: sigla RR roja (NTS 6.1.32) **y además** las 5 caras de la corona pintadas de rojo (pedido del odontólogo, también en deciduos). La parte adicional se marca `auto_rule = 'rr_full_crown'` para distinguirla de la norma.
5. Corona temporal y restauración temporal: siempre rojo. Movilidad exige grado. Pieza ausente desactiva sus caras para otros hallazgos. Edéntulo total aplica a toda la arcada.
6. Corona + caries en la misma pieza: pide confirmación ("La pieza {n} tiene corona. ¿Registrar caries de todos modos?").
7. **Sugerencias para el plan**: cada hallazgo `bad` sin resolver se mapea con `finding_service_rules` → `{service_id, teeth[], quantity}`.
8. **Resultado de un procedimiento**: si el servicio tiene `result_finding_code`, al realizarlo (M8) se propone el hallazgo resultante en azul (ej. Resina → Restauración definitiva **R** en las mismas caras; Endodoncia → **TC** azul) y el hallazgo rojo origen pasa a `resolved_at` (sigue en el historial).

**Versiones (NTS 5.10–5.11):**
- Al crear el primer plan de tratamiento se marca el odontograma vigente como `initial` (si no tenía tipo).
- "Cerrar odontograma" (permiso `odontogram.close`): pasa a `closed`, solo lectura, `closed_at`; se abre uno nuevo (`version + 1`) que **copia los hallazgos vigentes no resueltos y los resultados** como punto de partida (registros nuevos, `recorded_at` del día), con tipo `final` si el plan terminó o `evolution` en otro caso.
- Historial: selector de versión/fecha que muestra el odontograma en solo lectura y la lista de cambios (altas, anulaciones con motivo, resoluciones).

**Casos de prueba (QA del odontograma, reaprovechados de la guía previa y adaptados):**
| ID | Caso | Esperado |
|---|---|---|
| QA-01 | Trazo rojo con lápiz sobre la 28 + hallazgo caries | hallazgo con `tooth = 28`, aparece en sugerencias con pieza 28 |
| QA-02 | Agregar procedimiento manual eligiendo 48 (también 18, 38, 55, 85) | la línea guarda exactamente esa pieza |
| QA-03 | Radiografía periapical cantidad 3 × S/ 15 | subtotal S/ 45.00; cantidad 2 → S/ 30.00 |
| QA-04 | Transposición tocando 36 y luego 37 | 1 hallazgo con `tooth=36, tooth_to=37`; persiste al recargar; 38→36 permitido con aviso |
| QA-05 | Aparato ortodóntico fijo tocando 13 y 23 | aparece al segundo toque, exactamente 1 hallazgo, sin doble clic |
| QA-06 | Remanente radicular en 46 | sigla RR roja + 5 caras rojas |
| QA-07 | Tratamiento de conductos en mal estado en 36 | línea de raíz y sigla en `#C0271F` |
| QA-08 | Caries 16-O → CE; agregar 16-M → CD; MB/CDP no cambian solos | siglas y sugerencias S/ 120 → S/ 160 |
| QA-09 | Extracción indicada en 18 | aspa y EX rojas + sugerencia de exodoncia |
| QA-10 | CD en 16, 26 y 36 | una línea "16, 26, 36", cantidad 3, S/ 480.00 |
| QA-11 | PDF con y sin "incluir odontograma" | con imagen / solo tabla |
| QA-12 | Catálogo | 38 numerales + extras marcados como propios |
| QA-13 | Color | ningún símbolo usa un color distinto de `#1C4FD1` o `#C0271F` (test que analiza el SVG) |
| QA-14 | Dentición | 32 / 20 / 52 piezas; cambiar no pierde hallazgos |
| QA-15 | Anular hallazgo guardado | requiere motivo; sigue en historial; desaparece de la vista vigente |
| QA-16 | Un solo odontograma activo | crear segundo `active` falla por índice único |

---

### M7. Plan de tratamiento y presupuesto

**Objetivo:** pasar de los hallazgos a un presupuesto claro en soles en minutos, con cantidades × precio correctos, versiones y aceptación registrada.

**Concepto:** el **plan** es la lista de trabajo clínico (editable mientras está en elaboración). El **presupuesto** es una **foto versionada** del plan con precios, descuento, validez y aceptación. Las líneas de un presupuesto **no se editan en el presupuesto**: se editan en el plan y se genera una nueva versión (evita inconsistencias).

**Pantallas:**
- **Editor del plan** (debajo o al lado del odontograma): bloque "Sugerencias (N)" desde hallazgos rojos sin resolver (agregar una / agregar todas); tabla de líneas: piezas · hallazgo/diagnóstico · servicio · cantidad · precio unitario · subtotal · fase · estado; botón **Agregar procedimiento** (buscador de servicio + **selector de piezas** con todas las piezas de la dentición activa en grilla FDI + opción "sin pieza / boca completa"); reordenar por arrastre o flechas; agrupar/desagrupar; total en vivo.
- **Presupuesto**: cabecera (número, versión, estado, validez), líneas, subtotal, descuento (tipo + valor), total, cobrado y saldo; notas para el paciente; casilla "Incluir odontograma en el PDF" (marcada por defecto); acciones según estado: Generar PDF · Entregar (registra `sent_at`; opcional WhatsApp con enlace) · Registrar aceptación · Registrar rechazo · Nueva versión · Cobrar.
- **Registrar aceptación**: nombre de quien acepta (precargado), documento, relación (paciente/apoderado/representante; si el paciente es menor, apoderado obligatorio), firma manuscrita opcional en pantalla táctil (canvas → PNG), casilla de conformidad. Genera PDF firmado y su SHA-256.
- **Lista de planes**: pestañas por situación (en elaboración, presentados sin respuesta, aceptados sin cita, en tratamiento, terminados, no aceptados/vencidos), búsqueda, días en el estado actual.

**Campos y validaciones:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `title` | requerido, 3–150 | "Ponle un nombre al plan (ej. Rehabilitación superior)." |
| `dentist_id` | requerido | "Elige el profesional responsable." |
| Línea `service_id` | requerido, activo | "Elige un servicio del catálogo." |
| Línea `teeth[]` | cada pieza FDI válida de la dentición; requerido si `charge_mode = per_tooth` | "Elige al menos una pieza." / "La pieza {n} no existe en la dentición actual." |
| Línea `quantity` | `per_unit`: 1–99 con hasta 2 decimales; `per_tooth`: = nº de piezas (bloqueado, editable con permiso); `per_service`: 1 | "La cantidad debe ser al menos 1." |
| Línea `unit_price` | ≥ 0, 2 decimales; distinto del catálogo solo con `prices.override` | "No tienes permiso para cambiar el precio." / "Ingresa un precio válido en soles." |
| Línea sin precio al generar presupuesto | `unit_price` no NULL (catálogo o precio fijado con `prices.override`) | "Falta definir el precio de {servicio}. Defínelo en el catálogo o fija un precio para esta línea." (bloquea generar, entregar y aceptar) |
| `discount_type`/`discount_value` | percent 0.01–100; amount 0.01–subtotal; asistente con tope `settings.max_assistant_discount_percent` | "El descuento no puede superar el subtotal (S/ {subtotal})." |
| `valid_until` | ≥ `valid_from` | "La validez debe terminar después de la fecha de inicio." |
| `accepted_by_name` | requerido 3–150 | "Escribe el nombre de quien acepta." |
| `accepted_relationship` | requerido; `guardian` obligatorio si paciente < 18 | "El paciente es menor: la aceptación la registra su apoderado." |

**Reglas de negocio:**
- **Agrupación**: sugerencias con el mismo servicio y mismo hallazgo/sigla se agrupan en una línea con varias piezas (`teeth = [16,26,36]`, cantidad 3). "Desagrupar" crea una línea por pieza.
- **Valor guardado = número FDI** elegido, nunca un índice de lista (corrige "quería 48 y salía 45").
- **Trazos de lápiz** ya tienen pieza (M6C) → entran a sugerencias como cualquier hallazgo; "solo dibujo" puede convertirse en línea manual con esa pieza.
- Precios sin definir: regla de M3 (línea "Sin precio" permitida en el plan; generación del presupuesto bloqueada hasta definirlo en catálogo o fijarlo en la línea con `prices.override`).
- Generar presupuesto: copia líneas `pending` del plan a `quote_items` con precio vigente; `valid_from = hoy Lima`; `valid_until = valid_from + quote_validity_days`; plan pasa a `proposed`. Si hay un presupuesto vigente (`draft/sent`), el nuevo lo marca `superseded`.
- Aceptar: presupuesto `accepted`, plan `accepted`, líneas del plan bloqueadas (cambiar precio/piezas exige nueva versión, que requiere anular la aceptación con permiso admin). Se puede agendar ítems del plan desde la cita (M5).
- Vencimiento: job diario a las 00:05 Lima marca `sent`/`draft` con `valid_until < hoy` como `expired`; el plan pasa a `expired` si no tiene otro presupuesto vigente.
- PDF: datos del consultorio (logo, RUC, dirección), paciente (HC, documento), número/versión, fechas (helper único, D1), tabla (# · descripción · piezas/caras · cant. · P. unit. · subtotal), descuento, total, notas, validez, odontograma opcional (SVG del renderer + especificaciones), firmas. Nombre: `presupuesto-PR-2026-0001-v1.pdf` (D8). Marca de agua "BORRADOR" mientras `draft`.
- Producción y avance del plan: `% avance = Σ subtotal de ítems done / Σ subtotal de ítems no cancelados`.

**Cálculos (servidor, `QuoteCalculator`):**
- `line_subtotal = round(quantity × unit_price, 2)`.
- `subtotal = Σ line_subtotal`.
- `discount_total = percent ? round(subtotal × value / 100, 2) : value`; prorrateo por línea (§4.2).
- `total = subtotal − discount_total` (≥ 0).
- `paid_total = Σ payment_allocations.amount` del presupuesto; `balance = total − paid_total`.
- Ejemplos de aceptación: CD en 16, 26, 36 con S/ 160 → S/ 480.00; Rx periapical 3 × S/ 15 → S/ 45.00; subtotal S/ 120 con 10 % → descuento S/ 12.00, total S/ 108.00.

**Estados:**
- Plan: `draft → proposed → accepted → in_progress (primer ítem realizado) → completed (todos done/cancelled)`; `proposed → rejected`; `proposed → expired`; cualquier no final → `cancelled` (admin, motivo).
- Presupuesto: `draft → sent → accepted | rejected | expired`; `draft|sent → superseded` (al generar nueva versión). `accepted` es inmutable.
- Ítem: `pending → scheduled (asociado a cita futura) → done`; `pending|scheduled → cancelled` (motivo).

**Casos de prueba:** QA-02, QA-03, QA-10, QA-11 de M6; agregar exodoncia sin precio al plan → línea "Sin precio" y total parcial; generar presupuesto → error con el nombre del servicio; definir precio en catálogo → se genera; fijar precio en la línea con `prices.override` → se genera y el catálogo sigue sin precio; descuento 10 % sobre S/ 120 = S/ 108; descuento absoluto mayor al subtotal rechazado; prorrateo con 3 líneas de S/ 33.33 y descuento S/ 10 suma exacta; cambiar precio de catálogo no altera presupuesto ya generado; nueva versión marca la anterior `superseded`; aceptar menor sin apoderado rechazado; job de vencimiento usa fecha Lima (a las 23:59 Lima del último día sigue vigente); PDF muestra misma fecha que pantalla; asistente no puede cambiar precio unitario.

---

### M8. Atención clínica: evolución y procedimientos realizados

**Objetivo:** documentar cada atención y cerrar el ciclo hallazgo → plan → realizado → recall.

**Pantalla "Atención"** (se abre al pasar una cita a `in_chair` o desde la ficha): alertas médicas arriba; ítems del plan previstos para la cita (marcar realizados, con piezas/caras y cantidad); agregar procedimiento no planificado; nota de evolución (plantillas de texto propias: control, resina, endodoncia sesión N, exodoncia, profilaxis); propuesta de hallazgos resultantes para el odontograma (aceptar/editar); próximo control sugerido; botón "Terminar atención" (cita → `completed`).

**Validaciones:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `body` (nota) | requerido al terminar, 5–10 000 | "Escribe la evolución de la atención." |
| procedimiento `service_id` | requerido | "Elige el procedimiento realizado." |
| `teeth` | requerido si `per_tooth` | "Indica en qué pieza(s) se realizó." |
| `performed_on` | ≤ hoy Lima; ≥ hoy − 7 días salvo admin | "Solo puedes registrar procedimientos de los últimos 7 días." |
| Anular procedimiento | motivo 5–255 | "Escribe el motivo de la anulación." |

**Reglas de negocio:**
- Realizar un ítem del plan: crea `performed_procedures`, ítem `done`, plan `in_progress`/`completed` según corresponda; si el servicio tiene `result_finding_code`, propone el hallazgo azul resultante y resuelve el rojo origen (M6D-8).
- Recall automático: si el servicio tiene `recall_months`, `RecallScheduler` crea/actualiza el recall del motivo correspondiente (M11). Si la atención termina y el paciente no tiene recall pendiente, se crea uno de `control` a `default_recall_months`.
- Notas: editables por su autor durante 24 h; luego (o al firmar) quedan bloqueadas y solo admiten **adenda** (`addendum_of_id`).
- Indicaciones post-atención: botón para abrir WhatsApp con plantilla `post_care`.
- La producción por profesional se mide con `performed_procedures` (precio del ítem del plan o del catálogo si no planificado).

**Casos de prueba:** realizar ítem actualiza estados de ítem y plan; procedimiento con `recall_months = 6` realizado el 31-ago crea recall `due_on = 2027-02-28`; procedimiento a las 22:30 Lima del 31-oct tiene `performed_on = 2026-10-31`; nota de otro autor no editable; nota de hace 25 h solo admite adenda; resina en 16-O propone R azul en 16-O y resuelve la caries.

---

### M9. Caja y cobros

**Objetivo:** saber quién debe cuánto, cobrar con cualquier medio local y cuadrar la caja diaria.

**Pantallas:** Caja (KPIs: por cobrar total, cobrado hoy/mes, pacientes con saldo; tabla de pacientes con saldo: aceptado, descuento, pagado, saldo, último pago) · Registrar cobro · Estado de cuenta del paciente (movimientos y PDF) · Apertura/cierre de caja · Lista de cobros (filtros por fecha, método, usuario).

**Registrar cobro — campos y validaciones:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `patient_id` | requerido | "Elige el paciente." |
| `amount` | > 0, 2 decimales, ≤ 99 999.99 | "Ingresa un monto mayor a S/ 0.00." |
| `method` | enum | "Elige el medio de pago." |
| `reference` | requerido para `transfer`, `yape`, `plin`, `card`; 4–40 | "Ingresa el número de operación." |
| `paid_at` | fecha ≤ hoy Lima; ≥ hoy − 3 días salvo admin | "Solo puedes registrar cobros de los últimos 3 días." |
| Asignaciones | Σ asignaciones ≤ `amount`; cada una ≤ saldo del destino | "Estás asignando S/ {x} y el cobro es de S/ {y}." / "El presupuesto {n} solo tiene un saldo de S/ {s}." |
| Caja abierta | requerida si `method = cash` | "Abre la caja del día antes de registrar cobros en efectivo." |

**Reglas de negocio:**
- Un cobro puede asignarse a uno o varios presupuestos aceptados y/o comprobantes emitidos; lo no asignado queda como **saldo a favor** (anticipo), aplicable después.
- Saldo del paciente = Σ totales de presupuestos aceptados (no cancelados) − Σ asignaciones. Saldo a favor = Σ pagos vigentes − Σ asignaciones (D5).
- Sugerencia automática de asignación: el saldo más antiguo primero.
- Anular cobro (admin, motivo): elimina sus asignaciones (en la misma transacción), recalcula saldos, queda en auditoría; si tiene comprobante emitido, primero se emite NC (M10).
- Recibo interno `RC-2026-000001` imprimible (no es comprobante tributario; lo dice en el pie).
- **Cierre de caja**: esperado en efectivo = apertura + Σ cobros cash de la sesión; contado ingresado; diferencia; totales por método (Yape, Plin, tarjeta, transferencia); quién cerró. Una sola caja abierta.
- WhatsApp de recordatorio de saldo con plantilla `payment_reminder` (por clic).

**Casos de prueba:** cobro de S/ 50 asignado a presupuesto de S/ 108 → saldo S/ 58, saldo a favor S/ 0 (D5); cobro de S/ 200 asignando S/ 108 → saldo a favor S/ 92; asignación mayor al saldo rechazada; Yape sin número de operación rechazado; efectivo sin caja abierta rechazado; anular cobro restaura saldos; cierre calcula diferencia; segunda caja abierta rechazada por índice único.

---

### M10. Comprobantes electrónicos SUNAT (diseño, sin integración real)

**Objetivo:** dejar el módulo listo para conectar un OSE/PSE más adelante, con series, correlativos, cálculo de IGV, estados y PDF, sin enviar nada a SUNAT todavía.

**Pantallas:** Comprobantes (lista con filtros por tipo, serie, estado, estado SUNAT, fechas; totales) · Nuevo comprobante (desde presupuesto/cobro o manual) · Detalle (vista tipo representación impresa, acciones) · Emitir nota de crédito.

**Tipos y series:** factura `01` (series `F###`, cliente con RUC), boleta `03` (series `B###`), nota de crédito `07` (serie `FC01` si afecta factura, `BC01` si afecta boleta). Correlativo de 1 a 99 999 999 por serie.

**Campos y validaciones:**
| Campo | Reglas | Mensaje |
|---|---|---|
| `document_type` | `01`/`03`/`07` | "Elige el tipo de comprobante." |
| `series` | serie activa del tipo | "Elige una serie válida para {tipo}." |
| Factura: `customer_document_type` | debe ser `ruc` | "La factura requiere el RUC del cliente." |
| Factura: `customer_document_number` | RUC válido | "El RUC no es válido. Verifica los 11 dígitos." |
| Factura: `customer_name`, `customer_address` | requeridos | "Escribe la razón social." / "Escribe la dirección fiscal del cliente." |
| Boleta con total > S/ 700.00 | documento del cliente obligatorio (DNI/CE/pasaporte) | "Para boletas mayores a S/ 700.00 debes identificar al cliente con su documento." |
| Boleta ≤ S/ 700.00 | documento opcional (`none` → "CLIENTES VARIOS") | — |
| Ítems | ≥ 1; `quantity` > 0; `unit_price` ≥ 0 | "Agrega al menos un ítem." |
| NC: `related_document_id` | comprobante emitido, mismo cliente, no anulado | "Elige el comprobante que se corrige." |
| NC: `credit_note_reason` + descripción | requeridos | "Indica el motivo de la nota de crédito." |
| NC: total | ≤ saldo no acreditado del comprobante afectado | "La nota de crédito no puede superar S/ {saldo}." |
| `issue_date` | = hoy Lima al emitir (no editable en v1) | — |

**Reglas de negocio:**
- **Borrador**: al crear se copian (snapshot) los datos de facturación del paciente: `customer_name` nunca vacío (D6). Si el paciente tiene `billing_document_type = ruc`, se sugiere factura; si no, boleta.
- **Emitir** (`IssueSalesDocument`, permiso `sales_documents.issue`): requiere RUC y régimen configurados (M2.T); con `nuevo_rus` solo boletas y NC de boleta. En una transacción: bloquear la fila de `document_series` (`lockForUpdate`), asignar `number = next_number`, incrementar, fijar `issue_date` (Lima) e `issued_at`, recalcular totales, generar `amount_in_words`, estado `issued`, `sunat_status = not_sent`, auditoría; luego encolar `SendToElectronicGatewayJob`. Un número asignado jamás se reutiliza ni se borra.
- **Inmutabilidad**: emitido no se edita. Corrección = nota de crédito (total o parcial). Anulación total = NC con motivo `01`; el original queda `voided` cuando la NC cubre el total.
- **Interfaz para el futuro OSE/PSE** (`App\Contracts\ElectronicInvoicingGateway`):
  - `send(SalesDocument $doc): GatewayResult` (estado, código, mensaje, hash, rutas XML/CDR, external_id).
  - `status(SalesDocument $doc): GatewayResult`.
  - `void(SalesDocument $doc, string $reason): GatewayResult` (comunicación de baja / resumen, según proveedor).
  - `credentialFields(): array` (campos de credenciales que pide el driver, con tipo y reglas) y `testConnection(IntegrationSetting $s): GatewayResult`.
  - El driver activo se elige **en la pantalla de configuración** (M10.P), no en código ni en `.env`: `EinvoicingGatewayFactory` lee la fila activa de `integration_settings` con `kind = einvoicing` y resuelve la clase desde el registro `config/einvoicing.php` (`'drivers' => ['fake' => FakeElectronicInvoicingGateway::class, …]`). Sin fila activa → `fake`.
  - Driver por defecto **`fake` (prueba)**: no envía nada; con `settings.simulate = none` deja `sunat_status = not_sent`; con `accepted`/`rejected`/`error` simula esa respuesta (para probar flujos) y el mensaje dice "Simulado por el driver de prueba". Registra cada llamada en `electronic_submissions` con `provider = 'fake'`.
  - Futuros: `NubefactGateway` (`nubefact`), `GenericUblOseGateway` (`generic_ubl_ose`, UBL 2.1, usuario SOL secundario, certificado). Agregar uno = nueva clase + registro en el arreglo, sin tocar servicios ni pantallas.
  - El job reintenta con backoff (1, 5, 15, 60 min) cuando el driver devuelva error transitorio.

#### M10.P Proveedor OSE/PSE (pantalla, permiso `integrations.manage`)
- Lista de proveedores configurados (`integration_settings` con `kind = einvoicing`): driver, ambiente (prueba/producción), resultado de la última prueba, activo.
- Formulario dinámico según `credentialFields()` del driver. Credenciales **cifradas** (cast `encrypted:array`); nunca se muestran de vuelta (se ve `••••1234`); dejar un campo en blanco al editar conserva el valor anterior; certificados `.pfx` se guardan cifrados en disco privado.
- Botón **Probar conexión** (`testConnection`) guarda `last_tested_at`, `last_test_ok`, `last_test_message`.
- **Activar**: uno solo activo por tipo (índice único `(kind, active_marker)`). Pasar a **producción** exige prueba exitosa en las últimas 24 h y confirmación escrita ("ACTIVAR PRODUCCIÓN").
- Auditoría de altas, cambios y activaciones **sin** valores de credenciales.

| Campo | Reglas | Mensaje |
|---|---|---|
| `driver` | registrado en `config/einvoicing.php` | "Elige un proveedor disponible." |
| credenciales | según `credentialFields()` (requeridas en alta) | "Ingresa {campo} para este proveedor." |
| `environment = production` | `last_test_ok` en las últimas 24 h | "Prueba la conexión con éxito antes de activar producción." |
| `settings.simulate` | solo driver `fake`: `none`/`accepted`/`rejected`/`error` | "Opción de simulación no válida." |

La misma pantalla (pestaña "WhatsApp para códigos") administra `kind = whatsapp_messaging` (drivers `assisted` por defecto, `whatsapp_cloud`, `fake`) usado por M12B.

**Casos de prueba de M10.P:** sin configuración se usa `fake`; activar un segundo proveedor desactiva el anterior en la misma transacción; las credenciales se guardan cifradas (la columna no contiene el texto plano) y no aparecen en auditoría, logs ni HTML; producción sin prueba exitosa rechazada; `fake` con `simulate = rejected` deja `sunat_status = rejected`; cambiar el proveedor activo no requiere cambios de código (test con un driver registrado solo en el test); `dentist`/`assistant` reciben 403.
- **PDF / representación impresa**: datos del emisor (RUC, razón social, dirección), tipo y número, fecha, cliente, ítems (cantidad, unidad, descripción, valor unitario, importe), op. gravadas/exoneradas/inafectas, IGV 18 %, total, importe en letras, forma de pago (contado/crédito), y una leyenda visible "Comprobante en modo de prueba – no enviado a SUNAT" cuando el comprobante se emitió con driver `fake` o en ambiente `test` (`sales_documents.einvoicing_driver` / `einvoicing_environment`). El QR y el hash se agregan cuando haya integración real.
- Cobros: un comprobante puede emitirse desde un cobro (por lo cobrado) o desde un presupuesto (por lo aceptado); recomendación del sistema: **emitir por lo cobrado** (evita comprobantes por montos no pagados).

**Cálculos:** §4.2 por línea; `taxable_amount = Σ line_value (10)`, `exempt_amount = Σ line_total (20)`, `unaffected_amount = Σ line_total (30)`, `igv_amount = Σ igv_amount`, `total = taxable + igv + exempt + unaffected`. Ejemplo: 1 resina S/ 120.00 gravada → valor S/ 101.69, IGV S/ 18.31, total S/ 120.00.

**Estados:**
- `status`: `draft → issued → voided` (por NC total). Borradores se pueden eliminar (no tienen número).
- `sunat_status`: `not_sent → pending → accepted | observed | rejected`; `error` reintentable. Con driver `fake` sin simulación queda en `not_sent`.

**Casos de prueba:** emitir dos boletas seguidas en `B001` → números 1 y 2 sin huecos; emisión concurrente → números distintos; error en la transacción no consume número; factura sin RUC rechazada; RUC con dígito errado rechazado; boleta de S/ 750 sin DNI rechazada y de S/ 650 aceptada como clientes varios; cálculo IGV 120 → 101.69 + 18.31; NC parcial de S/ 50 sobre boleta de S/ 120 deja saldo acreditable S/ 70; NC superior al saldo rechazada; borrador conserva nombre del cliente aunque luego se edite el paciente; driver `fake` registra `electronic_submissions`; con `nuevo_rus` no se puede emitir factura; el IGV de ítems emitidos no cambia si luego se modifica `igv_rate`; importe en letras correcto.

---

### M11. Recall y seguimiento por WhatsApp (wa.me)

**Objetivo:** que ningún paciente se olvide de su control y que el seguimiento sea medible, sin enviar mensajes automáticos.

**Pantallas:** Seguimiento con pestañas: **Controles por vencer/vencidos** · **Reactivar** (sin visita hace ≥ 6 meses y sin cita futura) · **Presupuestos sin respuesta** (entregados hace ≥ 7 días, no aceptados ni vencidos) · **Post-atención** (atendidos ayer con indicaciones) · **Confirmar citas de mañana** (filtrada con `Appointment::visibleTo()`, §3.3) · **Cumpleaños del día**. Panel de resultados del mes (contactados, agendaron, asistieron dentro de 60 días, sin respuesta) y exportación CSV.

**Filtros:** mes (por defecto **el mes actual en Lima**, D4), motivo, estado, prioridad, profesional, "incluir atrasados".

**Fila:** paciente, motivo, fecha objetivo, días de atraso (badge si vencido), último contacto, profesional; acciones: **WhatsApp** (abre wa.me con la plantilla del aviso que corresponde y registra `contact_logs`), **Llamé** (registra resultado: no contestó / agendó / volver a llamar / no desea / número equivocado), **Agendar** (abre diálogo de cita con el motivo), **Descartar** (motivo).

**Reglas de cálculo (corrige D4):**
- `RecallScheduler::dueDate(CarbonImmutable $baseLocalDate, int $months): CarbonImmutable` = `$base->startOfDay()->addMonthsNoOverflow($months)`. La base es una **fecha Lima** (`performed_on` o fecha Lima de la cita completada), nunca un instante UTC.
- `due_month` es columna generada (`DATE_FORMAT(due_on, '%Y-%m')`): el filtro mensual compara texto `YYYY-MM`, sin conversiones.
- Ejemplos: 31-ago-2026 + 6 = **28-feb-2027**; 31-ene-2028 + 1 = **29-feb-2028**; 29-feb-2028 + 12 = **28-feb-2029**; 15-oct-2026 + 6 = 15-abr-2027.
- Ritmo de avisos (adaptado de la guía previa): aviso 1 el día `due_on − 7` (configurable); si no agenda, aviso 2 a los **20 días** del aviso 1 (texto distinto); aviso 3 a los **65 días** del aviso 1 (breve); después pasa a `dormant` y aparece en Reactivar. `next_contact_on` se recalcula con cada contacto.
- Un recall se cumple (`completed`) cuando el paciente tiene una cita `completed` con fecha ≥ `due_on − 30 días` (o se vincula manualmente); pasa a `scheduled` al crear una cita futura.
- No aparecen: pacientes archivados, `do_not_contact`, con cita futura ya agendada (se muestran como "con cita").
- Un solo recall abierto por paciente y motivo; uno nuevo reemplaza la fecha si es posterior.

**Estados (`RecallStatus`):** `pending → contacted → scheduled → completed`; `contacted → contacted` (aviso 2 y 3, `attempts++`); `contacted → dormant` (tras aviso 3 sin respuesta + 15 días); `dormant → pending` (reactivación manual); cualquiera → `dismissed` (motivo).

**Métricas del mes (panel):** contactados = pacientes distintos con `contact_logs` en el mes; agendaron = de ellos, con cita creada ≤ 60 días después del contacto; asistieron = con cita `completed` ≤ 60 días; sin respuesta = contactados − agendaron; conversión = agendaron / contactados.

**Casos de prueba:** ejemplos de fechas anteriores (con `Carbon::setTestNow`); a las 23:30 Lima del 31-oct el filtro por defecto es octubre (no noviembre ni septiembre); aviso 2 aparece exactamente a los 20 días; tras aviso 3 + 15 días pasa a `dormant`; paciente con cita futura no aparece como pendiente; enlace wa.me con número `51987654321` y texto codificado; paciente `do_not_contact` sin botón; clic en WhatsApp registra `contact_logs` con la plantilla usada.

---

### M12. API pública de disponibilidad y reserva de citas

**Objetivo:** que la web informativa del consultorio muestre horarios libres y reciba solicitudes de cita sin exponer datos internos ni permitir abuso.

**Base:** `https://app.<dominio>/api/public/v1` · JSON UTF-8 · sin cookies ni sesión · versión en la ruta · fechas ISO 8601 con offset `-05:00` · errores en español.

**Endpoints:**
| Método y ruta | Uso | Parámetros | Respuesta 200/201 |
|---|---|---|---|
| `GET /services` | Servicios reservables | — | `{"data":[{"id":"svc_7Q2K","name":"Evaluación y diagnóstico","duration_min":30,"price":null}]}` (precio solo si `show_price_online`) |
| `GET /dentists` | Profesionales reservables | `service_id?` | `{"data":[{"id":"den_3F9A","name":"Dra. Ana Torres","specialty":"Odontopediatría"}]}` |
| `GET /availability` | Horarios libres | `service_id` (req), `dentist_id` (opcional = cualquiera), `from` `YYYY-MM-DD` (req), `to` (≤ from + 13 días) | `{"timezone":"America/Lima","slot_minutes":15,"data":[{"date":"2026-10-12","slots":[{"start":"2026-10-12T10:00:00-05:00","end":"2026-10-12T10:30:00-05:00","dentist_id":"den_3F9A"}]}]}` |
| `POST /bookings` | Solicitar cita | ver cuerpo; header `Idempotency-Key` (req) | `201 {"data":{"code":"K7M2Q9XA","status":"received","start":"…","end":"…","dentist":"Dra. Ana Torres","service":"Evaluación y diagnóstico","manage_token":"<40 chars, solo se entrega aquí>","whatsapp_url":"https://wa.me/519…?text=…","message":"Recibimos tu solicitud. Te confirmaremos por WhatsApp."}}` |
| `GET /bookings/{code}` | Consultar estado | header `X-Booking-Token` | `{"data":{"code":"K7M2Q9XA","status":"confirmed","start":"…","dentist":"…"}}` |
| `POST /bookings/{code}/cancel` | Cancelar | header `X-Booking-Token`, `reason?` | `{"data":{"code":"K7M2Q9XA","status":"cancelled"}}` |

Los ids públicos son opacos (`svc_`, `den_` + Sqids sobre el id, sin columna extra), nunca el id interno.

**Cuerpo de `POST /bookings`:**
```json
{
  "service_id": "svc_7Q2K",
  "dentist_id": "den_3F9A",
  "start": "2026-10-12T10:00:00-05:00",
  "patient": {
    "document_type": "dni",
    "document_number": "45678912",
    "first_names": "Lucía",
    "last_names": "Quispe Rojas",
    "phone": "987654321",
    "email": "lucia@example.com",
    "birth_date": "1990-05-14"
  },
  "comment": "Me duele una muela",
  "consent": true,
  "captcha_token": "<token de Cloudflare Turnstile>",
  "website": ""
}
```

**Validaciones (422 por campo):** `service_id` reservable; `dentist_id` reservable y que haga ese servicio; `start` futuro, ≥ ahora + `online_min_lead_minutes`, ≤ hoy + `online_max_days_ahead`, alineado a `slot_minutes`; documento según §4.3; nombres 2–80; celular §4.4; email opcional válido; `consent = true` ("Debes aceptar la política de privacidad para reservar."); `comment` ≤ 500; `website` (honeypot) vacío.

**Errores:**
| HTTP | `code` | Cuándo | Mensaje |
|---|---|---|---|
| 400 | `idempotency_key_missing` | falta header | "Falta el encabezado Idempotency-Key." |
| 403 | `origin_not_allowed` | Origin fuera de la lista | "Origen no permitido." |
| 403 | `captcha_failed` | Turnstile inválido | "No pudimos verificar que no eres un robot. Intenta de nuevo." |
| 404 | `not_found` | código inexistente o token incorrecto (misma respuesta para no filtrar) | "No encontramos esa reserva." |
| 409 | `slot_unavailable` | el horario se ocupó | "Ese horario acaba de ocuparse. Elige otro." + `alternatives` (3 horarios cercanos) |
| 409 | `too_many_active_bookings` | ya tiene 2 solicitudes futuras activas | "Ya tienes reservas pendientes. Escríbenos por WhatsApp si necesitas otra." |
| 409 | `cancel_window_closed` | faltan < `online_cancel_min_hours` | "Ya no es posible cancelar en línea. Escríbenos por WhatsApp." |
| 422 | `validation_failed` | datos inválidos | `{"message":"Revisa los datos enviados.","errors":{"patient.phone":["…"]}}` |
| 422 | `idempotency_key_reused` | misma clave con cuerpo distinto | "Esta solicitud ya se usó con otros datos." |
| 429 | `too_many_requests` | límite superado | "Demasiadas solicitudes. Intenta en unos minutos." + `Retry-After` |
| 503 | `online_booking_disabled` | `online_booking_enabled = false` | "La reserva en línea no está disponible por el momento." |

**Disponibilidad (`AvailabilityService::slots`)**: para cada día Lima del rango y cada profesional: intervalos = horario del profesional ∩ horario del consultorio − excepciones (feriados, vacaciones, bloqueos) − citas con estado bloqueante (incluye `requested`) − intervalos sin ningún sillón libre (si hay sillones activos, la cita web se asigna al sillón del horario del profesional o, si está ocupado, al primero libre); se generan inicios cada `slot_minutes` donde cabe `duration_min`; se excluyen inicios < ahora + lead. Las consultas a BD se hacen en UTC con el rango del día Lima convertido. Respuesta cacheada 60 s por combinación de parámetros e invalidada al crear/mover/cancelar citas.

**Reserva (`POST /bookings`)**, en este orden: (1) CORS/Origin y rate limit; (2) idempotencia: si existe `(scope, key)` con mismo `request_hash` → devuelve la respuesta guardada; si hash distinto → 422; (3) Turnstile + honeypot + tiempo mínimo de llenado (la web puede enviar `form_started_at`; si el formulario se completó en menos de 3 s se responde 422 genérico "Revisa los datos enviados.", sin revelar el motivo); (4) validación; (5) límites por documento/celular; (6) buscar paciente por documento → si no existe, crear `prospect`; (7) `AppointmentBookingService::create(status: requested, source: online)` con los mismos locks que el panel; (8) crear `online_booking_requests` con `manage_token_hash`; (9) guardar respuesta en `idempotency_keys` (24 h); (10) notificar al personal (badge + notificación en base de datos; email opcional si hay SMTP). Todo en una transacción salvo la notificación.

**Reutilización:** la lógica de reserva vive en `App\Services\OnlineBookingService` (validaciones de horario y límites, búsqueda/alta de paciente, llamada a `AppointmentBookingService`), usada por el controlador de la API y por el portal (M12B, `channel = portal`). **Bandeja del personal:** usa `Appointment::visibleTo()` (§3.3): un odontólogo con solo `view_own` ve y decide únicamente las solicitudes de su agenda; admin y asistente, todas (filtro por profesional y por canal web/portal).

**Confirmación:** la solicitud queda `received` y la cita `requested` (bloquea el horario). El personal confirma (cita `confirmed`, solicitud `confirmed`, paciente pasa a `active` cuando se completan datos) o rechaza con motivo; en ambos casos se ofrece el botón WhatsApp con la plantilla correspondiente. El paciente también recibe en la respuesta un `whatsapp_url` para escribir al consultorio con su código. Job cada 15 min: solicitudes `received` con más de `online_request_ttl_hours` → `expired` y cita `cancelled` ("Solicitud no confirmada a tiempo").

**Seguridad y límites:**
- **CORS**: `config/cors.php` con `paths => ['api/public/*']`, `allowed_origins` desde `PUBLIC_API_ALLOWED_ORIGINS` (ej. `https://www.consultorio.pe`), métodos `GET, POST, OPTIONS`, headers `Content-Type, Idempotency-Key, X-Booking-Token`, `supports_credentials = false`, `max_age = 3600`. Además, middleware que rechaza `POST` sin `Origin` permitido.
- **Rate limiting** (`RateLimiter::for`): `public-read` 60/min por IP; `public-booking` 5/min y 20/día por IP, 3/día por número de documento y 3/día por celular; `public-manage` 10/min por IP.
- **Anti-spam**: Turnstile obligatorio en `POST`, honeypot `website`, máximo 2 solicitudes futuras activas por documento, bloqueo de documentos/teléfonos marcados por el admin, registro de IP y user agent, alerta en panel si una IP supera 10 rechazos/hora.
- **Idempotencia**: `Idempotency-Key` UUID v4 obligatoria; `request_hash = sha256(json canónico del cuerpo)`; TTL 24 h; purga diaria.
- **Privacidad**: la API nunca devuelve datos del paciente salvo nombre del profesional, servicio, horario y estado; tokens guardados como hash; respuesta 404 idéntica para código inexistente y token incorrecto.
- Logs de acceso sin datos personales en texto claro (documento enmascarado `4567****`).

**Casos de prueba:** disponibilidad excluye feriados, citas existentes, horas pasadas y lead time; slot con offset `-05:00`; `to` > from+13 → 422; reserva válida → 201 + cita `requested` que bloquea el panel; misma `Idempotency-Key` y mismo cuerpo → misma respuesta y una sola cita; misma clave con otro cuerpo → 422; dos reservas concurrentes al mismo horario → una 201 y una 409 con alternativas; honeypot lleno → 422; sin consentimiento → 422 en `consent`; 6.ª petición/min → 429 con `Retry-After`; Origin no permitido → 403 y sin header CORS; token incorrecto → 404; cancelar con < 12 h → 409; expiración a las 24 h libera el horario; documento existente reutiliza paciente; documento nuevo crea `prospect`; la bandeja de un odontólogo con solo `view_own` no muestra solicitudes de otro profesional; el controlador y el portal llaman al mismo `OnlineBookingService` (test de que ambos producen el mismo error de solape).

---

### M12B. Portal de pacientes

**Objetivo:** que el paciente (o su apoderado, si es menor) vea y gestione desde el celular sus citas, presupuestos, pagos, comprobantes y datos de contacto, sin contraseña y sin exponer datos de otros pacientes. **No muestra datos clínicos** en v1 (odontograma, evoluciones, anamnesis).

**Dependencias:** M12 (`OnlineBookingService`, `AvailabilityService`, `AppointmentBookingService`), M7 (presupuestos), M9 (pagos), M10 (comprobantes PDF), M2 (parámetros del portal), `integration_settings` (canal de WhatsApp para códigos).

#### M12B.1 Autenticación (guard separado)
- Guard `patient` (driver `session`, provider propio `PatientUserProvider` sobre `patients`; sin contraseña). Cookie y prefijo de rutas propios (`/portal`); middleware `auth:patient`, `portal.enabled` (corta si `clinics.portal_enabled = false`, `patients.portal_enabled = false`, paciente archivado o `portal_locked_until` futuro) y `portal.idle` (cierra sesión tras `portal_session_idle_minutes` sin actividad). El guard `web` del personal y el guard `patient` nunca se mezclan: un usuario del personal no entra al portal con su sesión y viceversa.
- **Paso 1 — Identificación:** `document_type` (DNI / CE / pasaporte), `document_number`, `birth_date`. Si no coincide, o el paciente no tiene portal habilitado, o no tiene canal registrado → **mismo mensaje genérico** (no revela si el documento existe): "No pudimos verificar tus datos. Revisa tu documento y fecha de nacimiento, o comunícate con el consultorio."
- **Paso 2 — Canal:** se muestran solo canales disponibles y **enmascarados** (`+51 9•• ••• 123`, `ma•••@gmail.com`); para menores (< 18 años) se usan `guardian_phone_e164` / `guardian_email`. Métodos según `clinics.portal_channels` y `integration_settings`: código por WhatsApp, código por email, enlace mágico por email (o por WhatsApp con `whatsapp_cloud`).
- **Paso 3 — Verificación:** código numérico de 6 dígitos (TTL `portal_otp_ttl_minutes` = 10, máx. `portal_otp_max_attempts` = 5 intentos) o enlace mágico (token de 64 caracteres, TTL `portal_magic_link_ttl_minutes` = 15, un solo uso). Se guardan solo hashes (`code_hash` HMAC con `APP_KEY`, `token_hash` SHA-256) en `patient_login_challenges`.
- Al verificar: `session()->regenerate()`, `Auth::guard('patient')->login($patient)`, `portal_last_login_at`, `challenge.status = verified`, auditoría `portal.login` (`actor_type = patient`).

**Envío del código por WhatsApp (canal configurable, `integration_settings` kind `whatsapp_messaging`):**
- `assisted` (por defecto, sin costo): el desafío queda `delivery_status = assisted_pending` y aparece en la bandeja "Códigos por WhatsApp pendientes" del personal (permiso `portal_codes.deliver`, aviso sonoro opcional). Un clic abre `wa.me` **al número registrado del paciente** con el texto de la plantilla `portal_otp` ("Tu código para el portal de {clinica} es {codigo}. Vence en 10 minutos. No lo compartas."); se marca `assisted_sent` y `delivered_by`. El destino nunca es editable en esa bandeja. Riesgo documentado: el personal ve el código; por eso solo sirve en horario de atención y la pantalla de login lo advierte ("Te enviaremos el código por WhatsApp en horario de atención; si es urgente, elige email.").
- `whatsapp_cloud`: envío automático por la API de WhatsApp Business (plantilla de autenticación aprobada por Meta; credenciales cifradas). Requiere contratación (duda §8).
- `fake`: solo desarrollo/pruebas (escribe el código en el log); prohibido en ambiente `production`.
- Email: `Mail` de Laravel con plantilla propia en español (`portal_otp`, `portal_magic_link`).

**Límites y bloqueos:**
| Regla | Valor | Mensaje |
|---|---|---|
| Intentos de identificación por IP | 5 / 15 min (`RateLimiter` `portal-identify`) | "Demasiados intentos. Espera {minutos} minutos e inténtalo de nuevo." |
| Intentos por documento | 5 / hora | mismo mensaje |
| Desafíos por paciente | máx. 3 cada 15 min; reenvío solo tras 60 s; un desafío nuevo cancela el anterior (`cancelled`) | "Ya te enviamos un código. Podrás pedir otro en {segundos} s." |
| Código incorrecto | `attempts++`; al llegar a 5 → `locked` | "El código no es correcto. Te quedan {n} intentos." / "Superaste los intentos. Pide un código nuevo." |
| Código/enlace vencido | `expired` | "El código venció. Pide uno nuevo." / "Este enlace ya no es válido. Solicita otro." |
| Bloqueo de cuenta | 3 desafíos `locked` en 1 hora → `portal_locked_until = now + 30 min` | genérico del paso 1 |

**Estados de `patient_login_challenges.status`:** `pending → verified | expired | locked | cancelled` (terminales; un desafío no se reutiliza). `delivery_status`: `queued → sent | failed` (email / whatsapp_cloud) o `assisted_pending → assisted_sent` (asistido).

#### M12B.2 Funciones del portal
| Sección | Qué ve / hace | Reglas |
|---|---|---|
| Inicio | Próxima cita, saldo pendiente, avisos | Datos de `auth('patient')->id()` únicamente. |
| Mis citas | Próximas e historial (fecha Lima, profesional, servicio, estado en lenguaje del paciente). **Agendar**, **cancelar**, **reprogramar**. | Ver M12B.3. |
| Presupuestos | Presupuestos `delivered`/`accepted`/`expired` con ítems y totales; descargar PDF. | Los `draft` y `superseded` no se muestran. Aceptar en línea: fuera de alcance v1; se muestra un botón wa.me al WhatsApp del consultorio con el código del presupuesto. |
| Pagos | Cobros vigentes (fecha, método, monto, recibo `RC-…` PDF), saldo por presupuesto y saldo a favor. | Pagos anulados se muestran tachados con "Anulado". |
| Comprobantes | Boletas/facturas/NC `issued`/`voided` con PDF. | Los emitidos con driver `fake` o ambiente `test` llevan la leyenda de prueba. |
| Mis datos | Ver datos; editar contacto; pedir corrección de identidad. | Ver M12B.4. |

#### M12B.3 Citas desde el portal (reutiliza M12 y M5)
- **Agendar:** mismo flujo que la API pública pero con paciente ya identificado: `OnlineBookingService::bookForPatient($patient, $data)` → `AvailabilityService` (mismos servicios `is_bookable_online`, mismos profesionales, lead time, horizonte) → `AppointmentBookingService::create()` con bloqueo de solapes en servidor (lock + transacción, M5.4). `source = portal`; estado `requested` (pasa a la bandeja de M12 con `online_booking_requests.channel = portal`) salvo que `clinics.portal_booking_auto_confirm = true` (entonces `scheduled`). No hay captcha (sesión autenticada) pero sí `Idempotency-Key` de formulario y rate limit `portal-booking` (5/hora por paciente).
- Máx. **2 citas futuras activas** por paciente desde el portal (`requested`/`scheduled`/`confirmed`): "Ya tienes 2 citas pendientes. Cancela una o comunícate con el consultorio."
- **Cancelar:** solo citas propias en `requested`/`scheduled`/`confirmed` y con al menos `online_cancel_min_hours` de anticipación: "Faltan menos de {h} horas para tu cita. Para cancelarla, escríbenos por WhatsApp." (con botón wa.me al consultorio). Motivo opcional (≤ 200). Libera el horario; `cancelled_by = NULL`, `cancel_reason` = motivo escrito o "Cancelada por el paciente desde el portal".
- **Reprogramar:** cancelar + crear en **una sola transacción** (si el nuevo horario falla, la cita original se mantiene).
- Errores por campo (mismos de M12): `slot` "Ese horario ya no está disponible. Elige otro." (incluye el caso de cruce detectado con lock); `service_id` "Este servicio no se puede reservar en línea."; `dentist_id` "Elige un profesional disponible."

#### M12B.4 Mis datos (con auditoría)
| Campo | Cambio | Reglas | Mensaje |
|---|---|---|---|
| `phone_e164` | directo, **tras verificar** con código enviado al número nuevo | celular Perú | "Ingresa un celular válido de 9 dígitos que empiece con 9." / "El código no es correcto." |
| `email` | directo, tras verificar con código al email nuevo | email RFC, ≤ 150 | "Ingresa un correo válido." |
| `address`, `district` | directo | ≤ 200 / ≤ 80 | "La dirección es demasiado larga." |
| `first_names`, `paternal_surname`, `maternal_surname`, `document_type`, `document_number`, `birth_date`, `sex` | **solicitud** (`patient_update_requests`) revisada por el personal | mismas reglas de M4; una solicitud pendiente a la vez | "Ya tienes una solicitud de cambio en revisión." |
- Cada cambio directo crea `audit_logs` (`patient.portal_updated`, `actor_type = patient`, antes/después). Las solicitudes se revisan en la ficha del paciente (permiso `patient_update_requests.review`): aprobar aplica los cambios con las validaciones de M4 (p. ej. documento duplicado → no se puede aprobar y se explica) y audita; rechazar exige motivo (≥ 5), que el paciente ve en "Mis datos".
- Estados de `patient_update_requests.status`: `pending → approved | rejected`.

#### M12B.5 Lado del personal
- Ficha del paciente: interruptor "Acceso al portal" (`portal.manage`), últimos accesos, botón "Desbloquear acceso" (limpia `portal_locked_until`).
- Configuración (M2): activar portal, canales, TTL, intentos, inactividad, auto-confirmación.
- Bandejas: "Códigos por WhatsApp pendientes" y "Cambios de datos por revisar".

**Seguridad:** todas las consultas del portal parten de `auth('patient')->user()` (relaciones `$patient->appointments()`, etc.); IDs en URLs con Sqids y `PortalPolicy` que verifica pertenencia (403 genérico); PDFs por ruta autenticada (no URLs públicas); cabecera `Cache-Control: no-store`; el service worker no cachea `/portal`.

**Casos de prueba:**
- Login: documento + fecha correctos → desafío creado; fecha errada → mensaje genérico idéntico al de documento inexistente (misma respuesta y tiempo similar).
- OTP correcto → sesión `patient` iniciada y auditada; 5 códigos errados → `locked`; código vencido (11 min) → error; reutilizar código verificado → error; nuevo desafío cancela el anterior; reenvío antes de 60 s rechazado; 6 identificaciones desde la misma IP → 429 con mensaje en español.
- Enlace mágico: un solo uso; vencido a los 16 min.
- 3 desafíos `locked` en 1 h → `portal_locked_until`; desbloqueo por el personal.
- Driver `assisted`: el desafío aparece en la bandeja; el enlace wa.me usa el número registrado; un usuario sin `portal_codes.deliver` recibe 403. Driver `fake` en producción rechazado.
- Menor de edad: código va al celular del apoderado.
- IDOR: el paciente A pide el PDF del presupuesto, pago o comprobante del paciente B → 403; la cita de B no aparece ni se puede cancelar.
- Agendar desde el portal en horario ocupado → error en `slot`; dos pacientes reservan el mismo slot a la vez → solo uno gana; tercera cita activa rechazada; `source = portal`; aparece en la bandeja de M12 con canal `portal`.
- Cancelar con menos de `online_cancel_min_hours` → rechazado; reprogramar a slot ocupado deja intacta la cita original.
- Mis datos: cambio de dirección auditado con `actor_type = patient`; cambio de celular sin verificar no se guarda; solicitud de cambio de DNI → pendiente; aprobarla con DNI ya usado por otro paciente → error; segunda solicitud con una pendiente → rechazada.
- Portal desactivado en `clinics` → `/portal` muestra "El portal no está disponible por el momento."; sesión cerrada tras 30 min de inactividad.
- Un usuario del personal autenticado no accede a `/portal/*` y un paciente autenticado no accede al panel.

---

### M13. Tablero de inicio y reportes

**Tablero (por rol):**
- Saludo según hora Lima y fecha larga en español.
- Citas de hoy en línea de tiempo con marca de "ahora"; acciones rápidas de estado.
- Por confirmar mañana (con botón WhatsApp de confirmación).
- Solicitudes web y del portal pendientes (badge) y, para quien tenga los permisos, códigos de WhatsApp por enviar y cambios de datos por revisar.
- Seguimiento del día (recalls con aviso que toca hoy).
- Saldos pendientes más antiguos (admin/asistente).
- Tratamientos aceptados sin cita.
- Cumpleaños del día.
- Indicadores de los últimos 7 días vs 7 anteriores (citas, atendidas, cobrado), con "—" si el periodo anterior es 0.

**Reportes (filtro de periodo con fechas Lima, filtro por profesional; exportar CSV/XLSX):**
| Reporte | Definición |
|---|---|
| Cobrado | Σ `payments.amount` vigentes con `paid_at` en el periodo (por método, por día, por usuario). |
| Producción | Σ valor de `performed_procedures` vigentes con `performed_on` en el periodo (por profesional, por categoría). |
| Presupuestado / aceptado | Σ `quotes.total` entregados / aceptados en el periodo; tasa de aceptación = aceptados / entregados. |
| Por cobrar (antigüedad) | Saldos de presupuestos aceptados por tramo: 0–30, 31–60, 61–90, > 90 días desde `accepted_at`. |
| Saldo a favor | Σ pagos − asignaciones (anticipos). |
| Ticket promedio | Cobrado / nº de cobros. |
| Agenda | Citas por estado, tasa de inasistencia = no_show / (completed + no_show), ocupación = minutos agendados / minutos disponibles. |
| Pacientes nuevos | Altas activas en el periodo y % sobre pacientes atendidos. |
| Seguimiento | Métricas de M11. |
| Comprobantes | Totales por tipo/serie, IGV del periodo, estados SUNAT. |
**Alcance por permisos:** tablero y reportes de agenda/producción usan `Appointment::visibleTo()` y el mismo criterio para `performed_procedures` (`dentist_id`). Un odontólogo con solo `view_own` ve su agenda y su producción, y el filtro de profesional queda fijo en él; con `view_all` puede elegir a cualquiera. Los reportes financieros globales (Cobrado, Por cobrar, Comprobantes) requieren `reports.view_all` (admin).

**Casos de prueba:** cobrado del periodo coincide con suma manual; producción por profesional = suma del detalle; tasa de no-show con 0 citas → "—"; periodo 01–31 oct incluye un cobro de las 23:30 Lima del 31-oct (que en UTC es 1-nov); Dr. A con solo `view_own` no ve citas ni producción del Dr. B en tablero ni reportes, aunque fuerce `?dentist_id=B` (se ignora o 403); con `view_all` sí.

---

### M14. PWA, móvil, seguridad, rendimiento y QA final

**PWA:**
- `manifest.webmanifest` (nombre, nombre corto, `display: standalone`, colores `#0E7490`/`#EEF1F6`, íconos 192/512 maskable), service worker (Workbox) con: precache de assets versionados, página offline propia, caché "stale-while-revalidate" solo de assets e íconos. **No se cachean respuestas con datos de pacientes** (ni del panel ni de `/portal`) ni se permiten escrituras offline (decisión por integridad clínica y privacidad); al perder conexión se muestra un aviso y los formularios conservan lo escrito.
- Botón "Instalar aplicación" (beforeinstallprompt) e instrucciones para iOS.
- Móvil: barra inferior (Inicio, Agenda, Pacientes, Seguimiento, Más), diálogos como hojas inferiores, inputs ≥ 44 px, sin scroll horizontal a 360 px; odontograma con zoom/paneo y orientación horizontal recomendada en celular.

**Seguridad:** HTTPS obligatorio (HSTS), cabeceras CSP/X-Frame-Options/Referrer-Policy, cookies `secure`/`httponly`/`samesite=lax`, CSRF en panel, políticas en todas las acciones, archivos privados con URLs firmadas, cifrado de columnas sensibles opcional (`encrypted` cast para `allergies`, `current_medications` si se decide), backups diarios cifrados de BD y `storage` con retención 30 días y prueba de restauración mensual, `composer audit` en CI, registro de accesos a historias clínicas (`audit_logs` acción `patient.clinical_viewed`). Cumplimiento: Ley 29733 de protección de datos personales (consentimiento, finalidad, derechos ARCO por solicitud al admin) y conservación de historias clínicas según normativa MINSA vigente.

**Rendimiento:** índices de `modelo_datos.md`; listas paginadas (25) o virtualizadas; eager loading (Larastan + `Model::preventLazyLoading()` en local); agenda semanal < 300 ms con 2 000 citas; odontograma renderiza < 150 ms.

**QA final (checklist de aceptación del sistema):** suite Pest completa en verde (unit + feature + Livewire), e2e del odontograma (QA-01…QA-16) en escritorio y tablet 820×1180 táctil, pruebas de concurrencia de agenda y correlativos, auditoría Lighthouse PWA ≥ 90 y accesibilidad ≥ 95, revisión de textos (ningún texto en inglés, ningún código HTTP visible, ningún texto copiado del software de referencia), prueba de restauración de backup, recorrido completo con el odontólogo: paciente nuevo → odontograma → plan → presupuesto PDF → aceptación → cita → atención → cobro Yape → boleta (modo prueba, driver `fake`) → recall → el paciente entra al portal con código, ve su presupuesto, su pago y su boleta, y reprograma su control. Pruebas de autorización cruzada: guard `web` vs `patient`, IDOR del portal y visibilidad de agenda entre dos odontólogos.

---

## 7. Glosario (UI ↔ código)

| En pantalla | En código |
|---|---|
| Historia clínica (HC) | `patients.clinical_record_number` |
| Anamnesis | `medical_histories` |
| Apoderado | `guardian_*` |
| Sillón / consultorio | `rooms` |
| Hallazgo | `odontogram_findings` / catálogo `minsa_findings` |
| Recuadro de siglas | `abbreviation` |
| Especificaciones / Observaciones | `odontograms.specifications` / `observations` |
| Plan de tratamiento | `treatment_plans` |
| Presupuesto | `quotes` |
| Evolución | `clinical_notes` (kind `evolution`) |
| Procedimiento realizado | `performed_procedures` |
| Cobro / recibo de caja | `payments` (`RC-…`) |
| Saldo a favor (anticipo) | pagos − `payment_allocations` |
| Cierre de caja | `cash_sessions` |
| Comprobante (boleta/factura/NC) | `sales_documents` |
| Control / recall | `recalls` |
| Solicitud de cita web / del portal | `online_booking_requests` (`channel` `web`/`portal`) |
| Configuración tributaria | `clinics.taxpayer_type`, `tax_regime`, `igv_rate`… |
| Proveedor de facturación electrónica / canal de WhatsApp | `integration_settings` (`kind`, `driver`) |
| Modo prueba (facturación) | driver `fake` / ambiente `test` |
| Ve la agenda de todos | permiso `appointments.view_all` |
| Portal de pacientes | guard `patient`, rutas `/portal` |
| Código de acceso / enlace de acceso | `patient_login_challenges` (`otp` / `magic_link`) |
| Cambio de datos por revisar | `patient_update_requests` |
| Sin precio | `service_prices.price IS NULL` / `treatment_plan_items.unit_price IS NULL` |

---

## 8. Dudas: resueltas y abiertas

### 8.1 Resueltas en v1.1
| # v1.0 | Duda | Resolución |
|---|---|---|
| 1 | IGV, tipo de RUC, régimen | **Configurable desde el sistema** (M2.T): `taxpayer_type`, `tax_regime`, `igv_rate`, `prices_include_igv`, afectación por servicio y series, sin cambiar código. Los valores reales los define el contador (ver 8.2-1). |
| 2 | Proveedor OSE/PSE | **Driver intercambiable** (`ElectronicInvoicingGateway` + `integration_settings`), driver `fake` por defecto, credenciales cifradas, prueba de conexión (M10.P). La elección del proveedor concreto sigue abierta (8.2-2). |
| 3 | Precios pendientes | Solo 4 precios sembrados (S/ 120, 160, 550, 15). El resto **sin precio** y editable en catálogo; **no se puede generar presupuesto** con líneas sin precio salvo precio fijado en la línea con `prices.override` (M3, M7). |
| 5 | Forma de la corona | **Cuadrado** según la norma, confirmado por el odontólogo. |
| 8 | Portal del paciente | **Incluido en v1.1** como M12B (citas, presupuestos, pagos, comprobantes, datos). Aceptar presupuestos y pagar en línea quedan para después. |
| 9 (parte) | Agenda compartida o privada | Multi-odontólogo por permisos: cada odontólogo ve solo su agenda (`appointments.view_own`); admin y recepción ven todo (`appointments.view_all`); el admin puede dar `view_all` a un odontólogo (§3.3). |

### 8.2 Siguen abiertas
1. **Valores tributarios reales**: RUC, tipo (10/20), régimen y si los servicios odontológicos van gravados, exonerados o inafectos → los carga el contador en M2.T antes de emitir.
2. **Proveedor OSE/PSE concreto** (Nubefact, Efact, otro), costo, plazos vigentes de envío y comunicación de baja → define qué driver real se programa.
3. **Lista completa de precios** (exodoncias, coronas, profilaxis, ortodoncia, prótesis, etc.): se cargan en el catálogo; mientras tanto esos servicios no son presupuestables.
4. **Extracción indicada** y **corona completa en rojo para remanente radicular** son convenciones del odontólogo fuera de la NTS: confirmar que se aceptan como "propias" y aparecen diferenciadas en la guía de símbolos.
5. **Movilidad**: la norma no fija el número de grados (M1–M3 por defecto).
6. **Giroversión** (posición exacta de la flecha), **MB** (si se pinta la cara o solo sigla) y **DDE** (dibujo) no quedan claros en el escaneo de la norma: se implementa la interpretación de `minsa_hallazgos.md` y se valida con el odontólogo.
7. **Número de sillones** y si el segundo odontólogo (cuando llegue) debe ver la agenda de todos.
8. **Canal del código del portal**: ¿se contratará WhatsApp Business API (`whatsapp_cloud`, plantilla de autenticación aprobada por Meta) o se usa el envío asistido por recepción (`assisted`) + email? El asistido implica que el personal ve el código y solo funciona en horario de atención.
9. **Portal**: ¿confirmación automática de citas pedidas desde el portal (`portal_booking_auto_confirm`)? ¿Límite de 2 citas futuras adecuado? ¿Mostrar algo clínico (indicaciones post-atención) en una versión posterior?
10. **Conservación de historias clínicas** y consentimientos informados por procedimiento: confirmar formatos que exige el consultorio (plantillas PDF).
11. Matriz de permisos del software de referencia no fue observable (solo se vieron nombres de roles); la matriz de §3 es propuesta propia a validar.
12. Módulos no estudiados en la referencia (recetas, inventario, laboratorio, ortodoncia por casos, periodontograma): quedan fuera de v1.
