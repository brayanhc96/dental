# AGENTS.md — Sistema de Gestión para Clínicas Dentales (Perú)

> Archivo único de reglas para todos los agentes (Claude Code y Cursor).
> Claude Code lo lee vía `CLAUDE.md` (`@AGENTS.md`). Cursor lo lee de forma nativa
> y también vía `.cursor/rules/proyecto.mdc`.

---

## 1. Contexto del proyecto

Desarrollamos un sistema NUEVO, escrito desde cero, para clínicas y consultorios
odontológicos en Perú, alineado a la normativa del MINSA y orientado a venderse
como SaaS multi-clínica.

- Trabaja SOLO a partir de la especificación funcional en `/docs`.
- No hay código previo que reutilizar. No pidas, no busques ni uses código de
  otros sistemas. Diseña arquitectura, base de datos, nombres e interfaz desde
  cero, con criterio propio y buenas prácticas de Laravel.
- Si la especificación no cubre algo, pregunta. No inventes requisitos.

## 2. Objetivos no funcionales

- Ligero: debe funcionar con <= 1 GB de RAM en VPS u hosting con PHP.
- Sin procesos residentes pesados: colas con driver `database` y tareas
  programadas con Laravel Scheduler (un solo cron).
- Rendimiento: OPcache, `php artisan optimize` en producción, eager loading
  (sin consultas N+1), paginación en todos los listados e índices en FKs y búsquedas.
- Seguro: datos de salud tratados como sensibles (ver sección 6).
- Mantenible: código limpio, tests en las reglas críticas y decisiones documentadas.

## 3. Stack obligatorio

- PHP 8.3, Laravel 12, MySQL/MariaDB
- Blade + Livewire 3 + Alpine.js + Tailwind CSS (sin SPA pesada)
- `spatie/laravel-permission` — roles y permisos
- `barryvdh/laravel-dompdf` — PDF (recetas, consentimientos, presupuestos)
- `maatwebsite/excel` — importación/exportación (incluye migración de datos de
  clínicas desde Excel/CSV)
- FullCalendar — agenda
- Pest — tests
- Laravel Pint — estilo de código
- Entorno local: Laravel Herd (o Laragon / Sail)

## 4. Arquitectura y convenciones

- Multi-clínica (SaaS): todas las tablas de negocio llevan `clinic_id` + global
  scope por clínica. Multi-sede opcional por clínica (`branch_id`).
- Código en inglés (clases, tablas, columnas, métodos). Interfaz 100% en
  español de Perú.
- Zona horaria `America/Lima`, moneda PEN (S/), fechas `dd/mm/aaaa`.
- Controladores delgados; lógica en `app/Services`; validación en FormRequest;
  autorización con Policies; componentes Livewire en `app/Livewire/<Modulo>`.
- Enums PHP para estados (cita, pago, tratamiento, etc.).
- Auditoría: log inmutable de quién crea, edita o VE historias clínicas.
- Soft deletes en datos clínicos. Las historias clínicas nunca se eliminan.
- Campos sensibles cifrados (casts `encrypted`).
- Importación de datos externos solo vía Excel/CSV con validación y reporte de errores.

## 5. Módulos

1. Pacientes: ficha, tipo y n.º de documento (DNI, CE, pasaporte), ubigeo INEI,
   antecedentes, alergias, contacto de emergencia, documentos adjuntos.
2. Agenda/citas: por odontólogo, sillón y sede; estados; reprogramación;
   recordatorios (email/WhatsApp vía servicio desacoplado).
3. Historia clínica + odontograma MINSA: anamnesis, examen, diagnóstico
   CIE-10, evolución, odontograma inicial y de evolución.
4. Planes de tratamiento y presupuestos: por etapas, aprobación del paciente
   y seguimiento de avance.
5. Caja: pagos, cuotas, deudas, métodos de pago y cierre de caja.
6. Recetas y consentimientos informados en PDF (imprimibles y firmables).
7. Inventario de insumos: stock, mínimos y movimientos.
8. Usuarios y roles: admin, odontólogo, recepción, asistente (configurables).
9. Reportes y dashboard: ingresos, citas, producción por odontólogo,
   deudas y pacientes nuevos; exportación a Excel/PDF.
10. Configuración: clínica, sedes, logo, horarios, servicios y precios,
    profesionales (n.º COP).

Más las mejoras descritas en `/docs/mejoras.md`.

## 6. Normativa Perú / MINSA

Verifica la vigencia de cada norma en gob.pe antes de implementar. Si algo es
ambiguo, pregunta; no inventes requisitos legales.

- Odontograma: Norma Técnica de Salud del MINSA para el uso del odontograma
  (RM N.° 272-2019/MINSA): nomenclatura, símbolos y colores oficiales
  (rojo/azul); dentición permanente, decidua y mixta; inicial y de evolución.
- Historia clínica: Norma Técnica de Gestión de la Historia Clínica (MINSA).
  Estructura preparada para la HCE a futuro (Ley 30024, RENHICE).
- Diagnósticos: CIE-10 (catálogo importable).
- Datos personales y de salud: Ley 29733 y su reglamento (datos sensibles,
  consentimiento, acceso por rol, cifrado y auditoría de accesos).
- Clínica: código IPRESS (RENIPRESS/SUSALUD) y RUC. Profesionales con n.º COP.
- Facturación electrónica SUNAT: solo una interfaz/servicio desacoplado
  (`InvoicingService`) para integrar un OSE/PSE después. No implementarlo aún.
- Normas oficiales en PDF: `/docs/normativa/`.

## 7. Fases

- Fase 1 (MVP): auth + roles, clínicas/sedes, pacientes, agenda, historia
  clínica con odontograma MINSA, caja básica, PDF de receta y consentimiento.
- Fase 2: planes de tratamiento/presupuestos, cuotas y deudas, reportes y
  dashboard, recordatorios.
- Fase 3: inventario, importación desde Excel, mejoras de `/docs/mejoras.md`,
  integración de facturación electrónica y preparación para la HCE.

## 8. Coordinación entre agentes (Claude Code + Cursor)

### Roles
- Claude Code: arquitectura, modelo de datos, migraciones, modelos,
  servicios, policies, tests y módulos completos de backend.
- Cursor: vistas Blade/Livewire/Tailwind, UX, bugs puntuales, refactors
  pequeños y revisión de diffs.
- Ninguno cambia lo del otro sin anotarlo en `TAREAS.md`.

### Fuente de verdad
- `/docs/` — especificación funcional, mejoras, roles, reportes y normativa.
- `/docs/coordinacion/TAREAS.md` — tablero de tareas.
- `/docs/coordinacion/DECISIONES.md` — decisiones técnicas (ADR cortos:
  fecha, decisión, motivo, alternativas descartadas).
- `/docs/coordinacion/MODELO-DATOS.md` — ERD Mermaid vigente; se actualiza en
  cada migración.

### Reglas
1. Antes de empezar: leer `AGENTS.md`, `TAREAS.md` y `DECISIONES.md`, y hacer `git pull`.
2. Tomar UNA tarea, marcarla `en curso [agente]` y crear la rama
   `feat/<modulo>-<tarea>` o `fix/<tarea>`.
3. No editar archivos de una tarea `en curso` de otro agente.
4. Las migraciones solo las crea Claude Code. Cursor pide los cambios de
   esquema como tarea.
5. Nunca editar una migración ya ejecutada: crear una nueva.
6. Al terminar: `php artisan test` en verde, `vendor/bin/pint`, commit con
   mensaje claro (un commit por funcionalidad), `TAREAS.md` a `revisión` con un
   resumen y, si hubo una decisión técnica, anotarla en `DECISIONES.md`.
7. El merge a `main` lo hace solo el humano tras revisar.
8. Si algo es ambiguo: marcar `bloqueado: <pregunta>` en `TAREAS.md` y no suponer.

### Formato de TAREAS.md
| ID | Fase | Módulo | Tarea | Agente | Estado | Rama | Notas |
|----|------|--------|-------|--------|--------|------|-------|

Estados: `pendiente` · `en curso` · `revisión` · `hecho` · `bloqueado`

## 9. Forma de trabajo

1. Primera sesión: leer todo `/docs` y entregar dudas y vacíos de la
   especificación, el ERD en Mermaid, la lista de migraciones y el plan por fases.
2. Esperar la aprobación humana del modelo de datos antes de programar.
3. Implementar por fases, un módulo a la vez: migraciones, seeders, modelos,
   policies, servicios, vistas y tests.
4. Al cerrar cada tarea o fase: qué se hizo, cómo probarlo y qué sigue.
