# Informe de funcionalidades — demo SaaS dental (auditoría UX)

> **Origen:** `referencia/informe_funcionalidades.pptx` (octubre 2026).  
> **Método:** 51 capturas, 14 secciones, escritorio y móvil (~900 px).  
> **Uso:** inspirar **pantallas, flujos y copy** en Laravel + Livewire (Perú). No es código ni marca a copiar.  
> **Combinación con otras fuentes:** ver `matriz-funcionalidades-unificada.md`.

---

## 1. Resumen ejecutivo

La demo es una **SPA** de gestión clínica con fuerte énfasis en:

- **Tablero diario** (acciones, semana, citas de hoy, tratamientos por continuar).
- **CRM clínico** (“Por contactar”, reactivación, presupuestos no aceptados, seguimiento post-atención).
- **Ficha paciente** como hub (odontograma, IHOS, presupuesto, WhatsApp).
- **Odontograma MINSA** (catálogo ~67 hallazgos, plan/presupuesto derivado).
- **Agenda** mes+día, cumpleaños, color por doctor.
- **Finanzas** (KPIs, caja, dashboard anual, módulos por plan).
- **Ajustes** ricos (precios, usuarios, 29 plantillas de mensaje, horarios, PWA).

Pendientes documentados en la propia auditoría: formulario de cita, registrar atención, pagos detallados, login/PIN, Gastos/Reportes/Seguros, IA y campanita.

---

## 2. Mapa de navegación

| Entrada principal | Subpantallas / flujos |
|-------------------|------------------------|
| **Inicio** | Buscador (voz), agendar, nuevo paciente, acciones del día, semana, citas hoy |
| **Por contactar** | Por contactar · Reactivar perdidos · Presupuestos no aceptados · ¿Cómo siguen? |
| **Base de datos** | Directorio A–Z, acciones llamar / WhatsApp / agendar |
| **Ficha paciente** | Historial, odontograma, IHOS, presupuestos, menú Más |
| **Agenda** | Mes + día, detalle cita, cumpleaños |
| **Finanzas** | Resumen, Caja, Dashboard; Staff médico y Cuadre (plan superior) |
| **Ajustes** | Clínica, servicios, usuarios, mensajes, horario, plan, novedades, mis pacientes |

**Escritorio:** barra lateral. **Móvil:** barra inferior 5 ítems (Inicio, Finanzas, Base, Agenda, Ajustes); Por contactar y tema vía Inicio/Ajustes.

**Pie de barra:** soporte WhatsApp, usuario (rol, cerrar sesión).

---

## 3. Módulos y comportamiento (por pantalla)

### 3.1 Inicio (dashboard diario)

- Cabecera: saludo + fecha, buscador pacientes (**búsqueda por voz**), botones Agendar cita y + Nuevo paciente.
- **Tarjeta acciones del día:** Por contactar (chips reactivar / sin aceptar), avisados hoy, Volvieron (agendaron vs esperando), Confirmar citas (WhatsApp).
- **Widgets:** Esta semana (7 días con nº citas); Citas de hoy (Atender, Editar, Cancelar, No vino); Tratamientos por continuar (WhatsApp, agendar, odontograma).
- **Comportamiento:** cada tarjeta es atajo (día → agenda, nombre → ficha, ícono verde → WhatsApp con plantilla).

### 3.2 Modo demo «Viendo como»

- Chip DEMO → popover «Viendo como» (por defecto «Yo»).
- **Solo cambia la vista, no los datos** — simular doctor/recepción, permisos, demos comerciales.

*Equivalente producto:* impersonación o vista previa de permisos (no sustituir auditoría real).

### 3.3 Nueva cita / Agenda

- Calendario mes (‹ ›, domingos gris, hoy teal, seleccionado navy).
- Chips cita: hora + nombre truncado, «+N más».
- Columna día: escala horaria, bloques hora · paciente · servicio.
- Tipos: cita de paciente o **evento propio** (reunión, vacaciones, bloqueo).
- **Comportamiento:** hora libre → nueva cita; bloque existente → detalle.
- Color de cita = color del doctor (config en Ajustes).
- Atajo **Cumpleaños** desde agenda.

### 3.4 Nuevo paciente

- Dos columnas: **Datos del paciente** + **Ficha clínica** en una pantalla.
- Adulto/Niño; nombre, apodo («Cómo llamarlo»), DNI, sexo, FN, teléfono +51, correo, dirección.
- Motivo, enfermedades, medicación; antecedentes en chips; alergias con alerta.
- Acciones: Guardar, Odontograma, Agendar (íconos). Foco en campo → borde teal.

### 3.5 Por contactar (CRM)

**Panel fijo de resultados del mes:**

- % contactados que agendaron; contactaste / agendaron; vinieron (60 d) / esperando.

**Pestaña Por contactar:**

- Fila: paciente, doctor (punto color), motivo, hace N días; etiqueta «Contacto atrasado».
- Acciones: Lo llamé, WhatsApp, ordenar por fecha.
- **Secuencia de avisos:** día 0, día 20 (texto distinto), día 65 → pasa a Reactivar.

**Reactivar perdidos:** sin visita 6+ meses → Reactivar (WhatsApp).

**Presupuestos no aceptados:** banner ~3 meses; monto S/; «Momento de recontactar».

**¿Cómo siguen?:** atendidos con indicaciones; desde día siguiente; estado vacío explicado.

### 3.6 Base de datos (directorio)

- Contador contactos; búsqueda voz; + Nuevo paciente.
- Lista A–Z, filtro en vivo; fila: nombre, teléfono; estrella (significado no confirmado en demo).
- Por fila: Llamar, WhatsApp, Agendar.

### 3.7 Ficha del paciente

- Cabecera: avatar, DNI, edad, cumpleaños; + Registrar atención, Agendar, Historial clínico, Más ▾.
- Tarjetas: última visita, próximo control; ficha clínica; odontograma (editar, archivar y nuevo); presupuestos (deuda, dar de alta, + tratamiento por controles).
- **Archivar odontograma:** guarda en historial y abre lienzo en blanco.
- **Dar de alta:** cierra presupuesto.

**IHOS (higiene oral):** 6 piezas índice (16, 11, 26, 36, 31, 46), caras V/L; placa y cálculo ▲▼; índice automático.

**Presupuesto en ficha:** monto, en curso, líneas con barra «1 de 3 aceptados»; Ver, Aceptación y avance, Reenviar, Pagos, Borrar.

**Menú Más:** Editar datos, Documentos (consentimientos), Chat, Recordar (WhatsApp).

### 3.8 Historial clínico

- Drawer derecho desde ficha; entradas cronológicas (atenciones + odontogramas archivados).
- Imprimir (papel/PDF).

### 3.9 Odontograma

- Dentición: Adulto / Niño / Mixta (niño 51–85; mixta combina).
- Herramientas: por pieza, por zona, lápiz; borrar, deshacer, limpiar.
- Arcadas FDI, 5 caras, anotación por pieza; especificaciones y observaciones con **dictado**.
- Catálogo: sano (azul) / mal estado (rojo); buscador (/); **67 hallazgos MINSA A–Z**.
- Hallazgos en mal estado alimentan plan de tratamiento inferior.

### 3.10 Plan y presupuesto

- Tabla: Diente · Hallazgo · Procedimiento · Subtotal; por hacer vs hecho.
- + líneas (laboratorio, radiografía, otros); total S/; Guardar; PDF y WhatsApp si hay contenido.

### 3.11 Detalle de cita

- Popover: Atender (registro atención), Editar, Cancelar, No vino, eliminar cita.
- Estados alimentan Finanzas y cola de contacto.

### 3.12 Cumpleaños

- En agenda del día: franja rosa + Saludar (WhatsApp).
- Lista mensual con Saludar por fila.
- Plantilla «Cumpleaños» en Ajustes › Mensajes (`{paciente}`, `{clinica}`).

### 3.13 Finanzas

**Resumen mes:** Cobrado, por cobrar → Caja, no aceptados, descuentos; citas, tratamientos, pacientes recuperados por mensajes.

**Solo dueño (plan):** Staff médico, Cuadre de caja. Gastos, Reportes, Seguros = adicional/premium (no abiertos en demo).

### 3.14 Caja

- KPIs: por cobrar, cobrado mes, pacientes con saldo, cuadrar caja.
- Tabla solo presupuestos **aceptados** con saldo: aceptado, descuento, pagado, saldo (rojo).
- Por fila: estado de cuenta, registrar pago, WhatsApp recordatorio (sin envío masivo).

### 3.15 Dashboard

- Filtros: clínica o doctor; año o mes.
- KPIs anuales + gráfico barras por mes (tocar mes filtra) + dona por categoría de tratamiento.

### 3.16 Staff médico y cuadre (bloqueados)

- Staff: rendimiento doctor, honorarios del mes.
- Cuadre: cierre diario vs efectivo contado.
- UI: **candado + upsell** (feature flags por plan, no ocultar función).

### 3.17 Tema claro / oscuro

- Ícono ◐ en barra; `data-theme` + CSS variables; preferencia en navegador.
- Oscuro: fondo `#0B0E12`, tarjetas `#161C23`; acento teal en oscuro.

### 3.18 Ajustes

**Clínica:** nombre, clínica, clave, color en agenda (8 colores, sin duplicar).

**Subpáginas:**

| Sección | Contenido clave |
|---------|-----------------|
| Servicios y precios | Lista normal + seguros/empresas; precio, cobro por diente/servicio, costo, duración, ocultar |
| Usuarios y permisos | Cupo plan; rol, Dr./Dra., color, acceso clínico vs «ve historiales» |
| Mensajes | 7 grupos (~29 plantillas), variables, restaurar |
| Horario | Compartido/privado; switch por día + inicio/fin |
| Paga tu plan | Yape, transferencia, tarjeta, QR |
| Qué hay de nuevo | Changelog modal (autoagenda, consentimientos móvil, etc.) |
| Mis pacientes | Solo mis pacientes vs toda la clínica; **cobertura** por colega hasta fecha |

**Sin abrir en auditoría:** PWA instalar, soporte WhatsApp, banner IA.

### 3.19 Móvil

- Mismas pantallas apiladas; KPIs en columna; FAB en agenda; Por contactar vía Inicio.

---

## 4. Integraciones y mensajería

- **WhatsApp** como canal principal: confirmación, contacto, reactivación, cumpleaños, cobranza, recordatorios — siempre con **plantillas editables** y variables.
- **Voz:** búsqueda paciente (Inicio y Base).
- **Dictado** en odontograma (observaciones).
- Login mencionado: elección usuario + **PIN** (no capturado).

---

## 5. Lo no capturado (segunda ronda)

| Tipo | Ítems |
|------|--------|
| Módulos ocultos en demo | Avisos (campanita), asistente IA, chat interno |
| Flujos solo como botón | Form cita, registrar atención, registrar pago, estado de cuenta, editar datos, documentos, chat paciente, aceptación/avance presupuesto |
| Pantallas sin abrir | Gastos, reportes, seguros, instalar app, soporte, banner IA, login/PIN |

---

## 6. Lectura para implementación (Laravel Perú)

| Idea de la demo | Cómo llevarlo al proyecto |
|-----------------|---------------------------|
| SPA única | Livewire + navegación parcial; evitar SPA pesada (stack COMPARTIDO) |
| CRM Por contactar | Fase 2: recalls + reglas de días (0/20/65) + métricas |
| Odontograma → presupuesto | Fase 1 odontograma; Fase 2 budget alineado a catálogo servicios |
| IHOS | Evaluar Fase 2 (no está en COMPARTIDO §5; opcional clínico) |
| Finanzas + dashboard | Fase 2 reportes; caja básica Fase 1 |
| Plantillas WhatsApp | Servicio desacoplado + tablas plantillas (Fase 2) |
| Plan / candados | SaaS: `feature` por plan clínica (Fase 3 o monetización) |
| Viendo como | Vista previa permisos o policy debug (admin) |
| SUNAT / seguros Perú | No asumir modelo «seguro empresa» de la demo; adaptar a IPRESS/RUC |

---

## 7. Índice de diapositivas (pptx)

| Slide | Tema |
|-------|------|
| 1 | Portada |
| 2 | Mapa del sitio |
| 3–4 | Inicio y «Viendo como» |
| 5–6 | Nueva cita, Nuevo paciente |
| 7–8 | Por contactar (4 pestañas) |
| 9–12 | Base, ficha, historial |
| 13–14 | Odontograma, plan/presupuesto |
| 15–17 | Agenda, cumpleaños, detalle cita |
| 18–21 | Finanzas, caja, dashboard, staff/cuadre |
| 22–26 | Tema, ajustes, mis pacientes, móvil |
| 28 | Pendientes de captura |

Archivo binario con capturas: `referencia/informe_funcionalidades.pptx`.

**Documentación complementaria del mismo sistema:** guía de construcción con prompts y modelo de datos en `guia-construccion-dentiflow-v2.md` y `prompts-v2.md` (pptx `referencia/guia_prompts_cursor_claude_v2.pptx`).
