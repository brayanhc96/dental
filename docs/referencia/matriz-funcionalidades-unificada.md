# Matriz unificada de funcionalidades

Define el producto como **unión** de tres fuentes, con prioridad cuando chocan:

1. **`docs/agentes/COMPARTIDO.md`** — obligatorio (Perú, MINSA, stack, fases).
2. **`informe-funcionalidades-saas-demo.md`** — UX y flujos de la demo auditada (oct 2026).
3. **`guia-construccion-dentiflow-v2.md`** + **`prompts-v2.md`** — mismo sistema: datos, tokens, criterios de aceptación y odontograma NTS 188.
4. **`analisis-dentalpin.md`** — profundidad de dominio y entidades (reimplementación Laravel).

**Regla:** si COMPARTIDO no lo menciona y las referencias sí, entra como **mejora** (`mejoras.md` o tarea en `TAREAS.md`), no como MVP salvo decisión humana.

---

## Leyenda de columnas

| Columna | Significado |
|---------|-------------|
| **Base** | En COMPARTIDO §5 o fases §7 |
| **Demo UX** | Visible en pptx / informe SaaS |
| **DentalPin** | Módulo o flujo documentado en análisis DentalPin |
| **Fase** | 1 MVP · 2 · 3 · — (fuera de alcance inicial) |
| **Notas** | Criterio de diseño |

---

## Núcleo clínico y paciente

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Multi-clínica / sedes | ✓ | parcial | ✓ | 1 | `clinic_id`, `branch_id` |
| Paciente: identidad, ubigeo INEI | ✓ | DNI, +51 | ✓ | 1 | Demo: apodo para mensajes → incluir |
| Adulto / niño en alta | — | ✓ | ✓ | 1 | Afecta odontograma decidua |
| Antecedentes, alergias, motivo | ✓ | chips | ✓ | 1 | |
| Directorio pacientes A–Z | ✓ | ✓ | ✓ | 1 | Paginación + búsqueda (no solo A–Z en BD grande) |
| Búsqueda por voz | — | ✓ | — | 3 | Opcional; API navegador |
| Ficha paciente hub | ✓ | ✓ | timeline | 1–2 | Timeline unificado estilo DentalPin en F2 |
| Documentos / consentimientos PDF | ✓ | ✓ | documents | 1 | Firma móvil: F2–3 (demo novedades) |
| IHOS / índices higiene | — | ✓ | — | 2 | Opcional clínico Perú |

---

## Agenda y citas

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Agenda por odontólogo, sillón, sede | ✓ | color doctor | agenda | 1 | FullCalendar |
| Vista mes + día | — | ✓ | ✓ | 1 | UX referencia principal para Cursor |
| Estados: atender, cancelar, no vino | ✓ | ✓ | ✓ | 1 | Alimenta finanzas y CRM |
| Eventos no clínicos (bloqueo, vacaciones) | — | ✓ | ✓ | 2 | |
| Cumpleaños en agenda + WhatsApp | — | ✓ | recalls | 2 | |
| Recordatorios email/WhatsApp | ✓ | plantillas | notifications | 2 | Servicio desacoplado |
| Autoagenda por enlace | — | changelog | nav_online | 3 | |

---

## Historia clínica y odontograma

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| HC: anamnesis, evolución, CIE-10 | ✓ | historial drawer | clinical_notes | 1 | Auditoría accesos |
| Odontograma MINSA NTS 188-MINSA/DGIESP-2022 (reemplaza RM 272-2019) | ✓ | catálogo UI | odontogram | 1 | Colores/símbolos oficiales |
| Catálogo NTS 188 (38 + extras) | — | — | — | 1 | Ver `guia-construccion-dentiflow-v2.md` §6; seed `minsa_hallazgos.json` |
| Reglas CE/CD, RR, lápiz→presupuesto | — | — | — | 1–2 | QA-01…14 en guía v2 |
| Dentición adulto/niño/mixta | ✓ | ✓ | ✓ | 1 | |
| Archivar odontograma → historial | — | ✓ | historial | 1–2 | Evolución MINSA |
| Dictado en observaciones | — | ✓ | — | 3 | |
| Periodontograma | — | — | periodontogram | 3 | Solo si spec lo pide |

---

## Tratamiento, presupuesto y caja

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Plan desde hallazgos odontograma | ✓ | ✓ | treatment_plan | 2 | MVP F1 puede ser HC sin presupuesto completo |
| Presupuesto por etapas, aprobación | ✓ | barras aceptación | budget | 2 | |
| Líneas extra (lab, rx) | — | ✓ | budget | 2 | |
| Caja: pagos, métodos, cierre | ✓ | ✓ | payments | 1 básico | Cuotas F2 |
| Caja: solo aceptados con saldo | — | ✓ | payments | 2 | |
| Estado de cuenta + WhatsApp cobro | — | ✓ | payments | 2 | |
| Descuentos en presupuesto | — | ✓ | budget | 2 | |
| Seguros / empresas en tarifario | — | ✓ | — | 3 | Adaptar a Perú (no copiar modelo ES) |

---

## CRM, retención y tablero

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Dashboard ingresos / citas | ✓ | Finanzas + Dashboard | reports | 2 | |
| Inicio: acciones del día | — | ✓ | — | 2 | Livewire dashboard |
| Por contactar + métricas mes | — | ✓ | recalls | 2 | Secuencia 0/20/65 días |
| Reactivar perdidos (6+ meses) | — | ✓ | recalls | 2 | |
| Presupuestos no aceptados | — | ✓ | budget | 2 | |
| Seguimiento post-atención | — | ✓ | — | 2 | |
| Tratamientos por continuar | — | ✓ | treatment_plan | 2 | |
| Pacientes recuperados (KPI) | — | ✓ | — | 2 | |

---

## Finanzas avanzadas y dueño

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Gastos | — | bloqueado | expenses | 3 | |
| Reportes exportables | ✓ | bloqueado | reports | 2–3 | Excel/PDF COMPARTIDO |
| Staff médico / honorarios | — | plan | payroll | 3 | |
| Cuadre de caja diario | parcial | plan | treasury | 2–3 | Cierre básico F1 |
| Gráficos categoría tratamiento | — | ✓ | reports | 2 | |

---

## Usuarios, permisos y SaaS

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Roles admin, odontólogo, recepción, asistente | ✓ | ✓ | RBAC | 1 | Spatie |
| «Ve historiales» vs acceso clínico | — | ✓ | permissions | 1–2 | Policy + permiso explícito |
| Viendo como / vista rol | — | ✓ | — | 2 | No confundir con impersonación sin auditoría |
| Mis pacientes vs toda la clínica | — | ✓ | — | 2 | Filtro por odontólogo asignado |
| Cobertura por colega (vacaciones) | — | ✓ | schedules | 2 | |
| Cupo usuarios por plan | — | ✓ | — | 3 | Monetización SaaS |
| Feature flags (candado UI) | — | ✓ | — | 3 | Mostrar upsell, no ocultar |
| Tema claro/oscuro | — | ✓ | — | 2 | Tailwind `dark` |
| Login PIN | — | mencionado | — | — | Evaluar vs password + MFA |

---

## Inventario, integraciones e IA

| Capacidad | Base | Demo UX | DentalPin | Fase | Notas |
|-----------|:----:|:-------:|:-----------:|:----:|-------|
| Inventario insumos | ✓ | — | inventory | 3 | COMPARTIDO §5 |
| Import Excel/CSV | ✓ | — | migration_import | 3 | |
| Facturación SUNAT (stub) | ✓ | — | billing hooks | 3 | InvoicingService |
| WhatsApp integrado | ✓ | ✓ | whatsapp_* | 2 | Plantillas en BD |
| Copiloto / IA clínica | — | oculto | copilot | — | No MVP |
| Chat interno | — | oculto | — | — | No planificado |

---

## Cómo usar esta matriz en tareas

1. **Cursor (UI):** tomar filas con **Demo UX ✓** y fase ≤ tarea actual como referencia de layout y copy.
2. **Claude (backend):** tomar **Base ✓** + **DentalPin ✓** para entidades y servicios.
3. **Conflicto UX vs norma:** gana MINSA / COMPARTIDO (ej. odontograma, auditoría HC).
4. Al cerrar un módulo, anotar en `DECISIONES.md` si se eligió variante demo vs DentalPin.

---

## Archivos relacionados

- `referencia/informe_funcionalidades.pptx`
- `referencia/guia_prompts_cursor_claude_v2.pptx`
- `docs/referencia/prompts-v2.md`
- `referencia/clinicareferencia.zip` (DentalPin)
- `docs/agentes/COMPARTIDO.md`
- `docs/coordinacion/TAREAS.md`
