# Prompts v2 (texto extraído del pptx)

> **Proyecto real:** Laravel 12 + Livewire (`guia-construccion-dentiflow-v2.md`). Estos prompts describen *qué* construir; adapta stack (Supabase → Eloquent/MySQL, Next → Livewire, etc.).

> Fuente: `referencia/guia_prompts_cursor_claude_v2.pptx` · octubre 2026


---

## Diapositiva 5

Prompt 0 · Arranque del proyecto, design system y esquema de datos
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-00.md  ·  arranque del proyecto, design system y esquema de datos
Actúa como desarrollador senior full-stack. Crea el proyecto "DentiFlow" (gestión de clínica dental, español de Perú, moneda S/).
STACK: Next.js 15 App Router + TypeScript estricto, Tailwind CSS v4, shadcn/ui, lucide-react, next-themes, Supabase (Postgres,
Auth, Storage, RLS), TanStack Query, react-hook-form + zod, date-fns (locale es), Recharts, Vitest + Playwright. pnpm.
DESIGN TOKENS (CSS variables en globals.css, claro y [data-theme="oscuro"]):
--bg #EEF1F6 / #0B0E12   --card #FFFFFF / #161C23   --ink #0E1320 / #EAF0F2   --ink-2 #3C4658 / #AAB4C2
--mute #616A79 / #8E97A6  --line #E7EBF1 / #222A34   --line-campo #C2CCDA / #3A4553   --rail #0E1217
--accent #0E7490 / #4CC5DE  --accent-2 #0B5E74  --accent-50 #E4F1F5 / #0C2A33  --btn-bg #1E293B / #0E7490
--danger #C0271F (-50 #FBE7E5)  --warn #B45309 (-50 #FBEFD9)  --info #2F4C7E (-50 #E9EEF8)  --ok #16694E
Fuentes: Inter (UI), Plus Jakarta Sans (títulos), Space Grotesk (cifras, horas, KPIs). Radios: 8/10/12/16px, pastilla 999px.
Sombra tarjeta: 0 10px 24px -20px rgba(14,19,32,.22). Easing: cubic-bezier(.23,1,.32,1). Breakpoints: 560, 760, 900px.
Mapea los tokens en tailwind (bg-card, text-ink, border-line, bg-accent...). Nada de colores hardcodeados en componentes.
ESQUEMA (migración SQL en supabase/migrations, todas las tablas con clinica_id, created_at, updated_at y RLS por clinica_id):
clinica(id, nombre, plan, moneda='PEN', zona='America/Lima')
usuario(id, clinica_id, nombre, rol enum admin|doctor|recepcion, prefijo 'Dr.'|'Dra.'|null, color, pin_hash, acceso_clinico
bool)
paciente(id, tipo adulto|nino, nombre, apodo, dni, sexo, fecha_nac, telefono, email, direccion, doctor_id, lista_precio_id,
ultima_visita, proximo_control, destacado bool)
ficha_clinica(paciente_id PK, motivo, enfermedades, medicacion, antecedentes text[], alergias, ihos jsonb)
cita(id, paciente_id null, doctor_id, inicio timestamptz, fin, servicio_id, tipo paciente|evento, estado programada|atendida|
cancelada|no_vino, titulo_evento)
servicio(id, lista_precio_id, nombre, precio numeric, modo_cobro por_diente|por_servicio, costo, duracion_min, oculto)
lista_precio(id, nombre)  -- "Normal" + empresas/seguros
odontograma(id, paciente_id, denticion adulto|nino|mixta, estado activo|archivado, version, especificaciones, observaciones)
hallazgo(id, odontograma_id, codigo -> catalogo_minsa, pieza int FDI, pieza_hasta int null, caras text[] null,
estado bueno|malo, sigla text null, trazo jsonb null, origen pieza|zona|lapiz|entre_piezas|auto)
catalogo_minsa(id PK, numeral, nombre, sigla text[], tipo_marcado, color_regla, ubicacion, notas, pagina, propio bool)
-- seed desde minsa_hallazgos.json (38 hallazgos NTS 188-MINSA/DGIESP-2022) + extras propios de la clínica
presupuesto(id, paciente_id, estado borrador|enviado|en_curso|alta|rechazado, total, descuento, enviado_at)
tratamiento(id, presupuesto_id, paciente_id, piezas int[], servicio_id, hallazgo_ids uuid[], cantidad int default 1,
precio_unit, subtotal (= cantidad*precio_unit), estado por_hacer|aceptado|hecho, hecho_at, doctor_id)
pago(id, presupuesto_id, paciente_id, monto, metodo efectivo|yape|plin|transferencia|tarjeta|otro, nro_operacion, fecha,
usuario_id)
plantilla_mensaje(id, categoria, clave, texto, activo)   contacto_log(id, paciente_id, tipo, usuario_id, fecha, resultado)
ENTREGA: estructura de carpetas (app/(app)/..., components/ui, lib/db, lib/whatsapp), tipos de Supabase y README.
SEED: 70 pacientes ficticios, catalogo_minsa (38 hallazgos NTS + extras) y servicios con precios (Prompt 10).
ACEPTACIÓN: pnpm dev levanta sin errores; pnpm test pasa; RLS impide leer otra clínica.

---

## Diapositiva 8

Prompt 1 · Layout, barra lateral y tema claro/oscuro
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-01.md  ·  layout, barra lateral y tema claro/oscuro
Construye el layout autenticado de DentiFlow en app/(app)/layout.tsx.
ESCRITORIO (>=900px): barra lateral fija de 60px, fondo var(--rail), íconos lucide 20px centrados, tooltip a la derecha al hover.
Arriba: isotipo propio de la app (placeholder SVG). Navegación: Inicio (Home), Seguimiento (MessageSquare, badge numérico
teal con pendientes), Pacientes (UserCheck), Agenda (Calendar), Finanzas (ícono "S/"). Abajo: Tema (Contrast), Ajustes
(Settings), Soporte (Headphones, abre wa.me configurable), Avatar con inicial del usuario (tooltip "nombre · rol · toca para
salir"; click = cerrar sesión de usuario y volver al selector de PIN).
Ítem activo: fondo rgba(14,116,144,.18), ícono blanco, radio 12px. Hover: fondo #161D25.
CONTENIDO: fondo var(--bg), max-width 1280px, padding 24px 28px. Cabecera de página reutilizable <PageHeader title subtitle
back actions/>: "← Atrás" opcional (12px, mute), título 32px Plus Jakarta Sans 800, subtítulo 13px mute, acciones a la derecha.
COMPONENTES BASE: Card (radio 16px, borde 1px var(--line), sombra token), SectionTitle con barra vertical teal de 3px,
Button variantes primary (navy --btn-bg), accent (teal), outline, ghost, whatsapp (borde verde #16A34A, ícono), icon.
Badge/Chip (pastilla), KpiNumber (Space Grotesk 600), EmptyState, Skeleton, Toast (sonner).
TEMA: next-themes con attribute="data-theme", valores "claro" | "oscuro" | "sistema"; el botón Tema alterna claro/oscuro y
guarda la preferencia. En oscuro: acento #4CC5DE y botón primario teal. Sin parpadeo al cargar (suppressHydrationWarning).
MÓVIL (<900px): oculta la barra lateral y muestra barra inferior fija de 64px (Inicio, Finanzas, Pacientes, Agenda, Ajustes),
ícono + etiqueta 11px, activo en teal; padding-bottom al contenido para no taparlo; safe-area-inset-bottom.
ACCESIBILIDAD: foco visible (outline 2px accent-glow #1AA6C0), aria-label en íconos, contraste AA en ambos temas,
prefers-reduced-motion desactiva animaciones.
ACEPTACIÓN: navegar entre las 5 secciones sin recargar; el badge muestra el conteo real de la vista "pendientes_contacto";
cambiar tema persiste tras recargar; en 390px de ancho solo se ve la barra inferior; Lighthouse accesibilidad >= 95.

---

## Diapositiva 10

Prompt 2 · Autenticación: usuario + PIN por clínica
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-02.md  ·  autenticación: usuario + pin por clínica
Implementa el acceso de DentiFlow en dos niveles.
NIVEL 1 · DISPOSITIVO: la clínica inicia sesión una vez con email + contraseña (Supabase Auth) en /ingresar. La sesión de
Supabase identifica la clínica (claim clinica_id). Pantalla centrada, Card 420px, logo propio, campos Email y Contraseña,
botón primario "Entrar", enlace "Olvidé mi contraseña" (reset por email).
NIVEL 2 · USUARIO: /quien-eres muestra los usuarios activos de la clínica como tarjetas (avatar con inicial sobre su color,
nombre, rol). Al elegir uno aparece un teclado numérico de PIN (4 a 6 dígitos, puntos que se rellenan, botones 0-9, borrar).
Server Action verificarPin(usuarioId, pin): compara con pin_hash (bcrypt), crea cookie httpOnly firmada (jose, 12 h) con
usuario_id y rol; 5 intentos fallidos bloquean ese usuario 5 minutos (tabla pin_intentos). Mensajes de error en español.
ROLES Y PERMISOS (middleware + helper can(rol, accion)):
admin: todo, incluido Finanzas completo, Ajustes y "Viendo como".  doctor: sus pacientes/citas según Ajustes > Calendario
(compartido|privado); Finanzas solo de lo suyo. recepcion: agenda, pacientes y caja; sin historial clínico salvo permiso
"ve historiales" (usuario.acceso_clinico).
"VIENDO COMO" (solo admin): chip DEMO junto a la fecha del Inicio abre popover con select de usuarios; guarda en contexto
React un usuario_vista que solo cambia filtros de UI, nunca escribe datos. Texto: "Solo cambia lo que ves".
CAMBIAR PIN: en Ajustes > Datos, botón "Cambiar mi clave" abre diálogo PIN actual + nuevo + confirmar.
SEGURIDAD: PIN nunca viaja ni se guarda en texto plano; RLS usa clinica_id del JWT; rate-limit por IP en la acción.
ACEPTACIÓN: sin cookie de usuario cualquier ruta (app) redirige a /quien-eres; recepción no ve la pestaña Historial;
el avatar de la barra lateral cierra la sesión de usuario sin cerrar la de la clínica; tests de can() con Vitest.

---

## Diapositiva 12

Prompt 3 · Inicio: tablero del día
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-03.md  ·  inicio: tablero del día
Construye app/(app)/page.tsx (Inicio) de DentiFlow con datos reales de Supabase (TanStack Query, revalidar cada 60 s).
CABECERA: "Hola, {nombre}" (Plus Jakarta 800, 32px), fecha larga en español ("Miércoles, 7 de octubre"), chip DEMO (solo
admin, abre "Viendo como"), sello "• Actualizado hace N min" (11px, mayúsculas, mute). Derecha: buscador "Buscar paciente…"
(combobox con resultados al escribir y botón de dictado por voz con Web Speech API, es-PE), botón outline "Agendar cita",
botón primario "+ Nuevo paciente".
GRID: 3 columnas (360px | 1fr | 1fr), gap 16px.
COL 1 · Card "Acciones del día" con cabecera teal oscuro (--accent-2) y secciones con franja gris:
- Por contactar: número grande (Space Grotesk 32px teal), "Pacientes esperan tu recordatorio", chips "N por reactivar" y
"N sin aceptar" (enlazan a pestañas de Seguimiento); línea "X de Y avisados hoy en toda la clínica · quedan Z".
- Volvieron: dos KPIs "Agendaron este mes" | "Esperando" separados por línea vertical.
- Confirmar citas (de mañana): fila paciente en mayúsculas + "17:30 · servicio" + botón WhatsApp con plantilla
"confirmacion"; contador "N por avisar".
COL 2-3 arriba (span 2) · "Esta semana · N citas": 7 tarjetas D a S con letra y número; badge circular con nº de citas; hoy en
fondo teal y texto blanco; click navega a /agenda?dia=; enlace "Ver agenda →".
COL 2 · "Citas de hoy · N por atender": tarjeta por cita con borde izquierdo teal, hora inicio/fin (Space Grotesk), paciente,
servicio · doctor y acciones Atender › | Editar | Cancelar | No vino | ×. Cambian cita.estado con confirmación y toast.
COL 3 · "Tratamientos por continuar · N pacientes": pacientes con tratamientos aceptados pendientes; fila nombre, "Aceptó N
tratamiento(s) · no viene hace X", botones WhatsApp, Agendar y Odontograma (icon buttons 32px).
ESTADOS: skeleton por tarjeta, vacíos con texto guía, error con reintentar. Hover de Card: borde teal 1px.
ACEPTACIÓN: los conteos coinciden con las consultas SQL; Atender cambia estado a atendida y abre registrar atención en la
ficha; WhatsApp abre https://wa.me/51XXXXXXXXX?text= con la plantilla rellenada; responsive a 1 columna < 900px.

---

## Diapositiva 14

Prompt 4 · Pacientes: directorio y alta de paciente
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-04.md  ·  pacientes: directorio y alta de paciente
Construye /pacientes y /pacientes/nuevo en DentiFlow.
/pacientes · DIRECTORIO: PageHeader "Pacientes" + subtítulo "N contactos"; acciones: botón "Buscar por voz" (dictado que
rellena el buscador) y primario "+ Nuevo paciente". Input de búsqueda a lo ancho "Buscar por nombre…" (filtra sin acentos,
por nombre, apodo, DNI o teléfono; debounce 150 ms). Card con lista agrupada por inicial: encabezado de letra teal 15px +
línea; 2 columnas en escritorio, 1 en móvil. Fila 56px: NOMBRE en mayúsculas (13px, 700) + teléfono (12px mute); estrella
si destacado; a la derecha 3 icon buttons: Llamar (tel:), WhatsApp (borde verde), Agendar (abre /agenda/nueva?paciente=).
Hover de fila: fondo var(--accent-50). Click en el nombre: /pacientes/[id]. Virtualiza la lista si hay > 300.
/pacientes/nuevo · ALTA: PageHeader "Nuevo paciente" (← Atrás); acciones fijas: primario "✓ Guardar", icon button teal
Odontograma y outline Agendar (ambos guardan primero y luego navegan). Dos Cards en columnas:
DATOS DEL PACIENTE: Tipo (segmented Adulto | Niño), Nombre completo*, Cómo llamarlo (apodo usado en mensajes), DNI (8
dígitos, único por clínica), Sexo (select —/F/M/Otro), Fecha de nacimiento (date), Teléfono* con selector de país
(bandera, +51 por defecto, 9 dígitos), Correo (opcional), Dirección.
FICHA CLÍNICA: Motivo de consulta, Enfermedades actuales, Medicación actual, Antecedentes patológicos (chips toggle:
Hipertensión, Anemia, Diabetes, Cardiovascular, Respiratoria, Hepatitis, Otros → "Otros" abre input), Alergias a
medicamentos (ícono de alerta; placeholder "Ej. Penicilina · o vacío si ninguna").
Inputs: alto 44px, radio 10px, borde --line-campo; foco: fondo --accent-50 y borde accent. Validación zod en español.
DATOS: insert en paciente + ficha_clinica en una transacción (RPC crear_paciente). Si el DNI o teléfono ya existe, avisa con
enlace a la ficha existente.
ACEPTACIÓN: crear un paciente lo muestra al instante en el directorio bajo su letra; los chips guardan antecedentes text[];
Guardar deshabilitado mientras envía; navegación con teclado completa; test e2e de alta con Playwright.

---

## Diapositiva 16

Prompt 5 · Ficha del paciente e historial clínico
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-05.md  ·  ficha del paciente e historial clínico
Construye /pacientes/[id] (Ficha) en DentiFlow.
CABECERA sticky: avatar cuadrado 56px con iniciales (fondo --accent-50, texto teal), rótulo "FICHA DEL PACIENTE" (11px teal),
NOMBRE (28px 800), línea "DNI · N años · 🎂 23 dic". Acciones: primario "+ Registrar atención", outline "Agendar cita",
outline "Historial clínico", menú "Más ▾" (Editar datos, Documentos, Chat, Recordar por WhatsApp).
FILA DE FECHAS: dos pills "ÚLTIMA VISITA 6 set." y "PRÓXIMO CONTROL 1 oct." (esta con borde y fondo teal suave).
GRID 2 columnas:
- Ficha clínica: DNI, Dirección, Motivo de consulta, antecedentes como chips, alergias en rojo si existen.
- Odontograma: estado actual en miniatura o "Sin odontograma registrado"; botón "Editar odontograma"; bloque "¿Terminaste
una etapa? Archívala y empieza uno nuevo" que cambia el actual a archivado y crea uno vacío.
- IHOS · higiene oral: tabla de 6 piezas índice 16(V) 11(V) 26(V) 36(L) 31(V) 46(L); filas Placa y Cálculo con stepper
▲ ▼ por celda (vacío = "–", 0..3). Calcula IHOS = promedio placa + promedio cálculo (solo celdas con valor) y muestra
interpretación (bueno/regular/malo). Fecha "HOY · dd/mm/aaaa" e icon button guardar en ficha_clinica.ihos.
- Presupuestos: chip "Debe S/ 470" (warn), botón "Dar de alta" con subtexto "faltan N tratamientos", botón
"+ Tratamiento por controles". Tarjeta por presupuesto: monto, estado, fecha, líneas "Servicio (S/precio)", barra de
progreso "N de M aceptados · hechos", acciones Ver | Aceptación y avance | Reenviar (WhatsApp) | Pagos | Borrar.
REGISTRAR ATENCIÓN (Dialog): fecha, doctor, tratamientos hechos (multi-select de tratamientos aceptados + pieza), notas,
próximo control (sugerido +6 meses); al guardar marca tratamientos hechos, actualiza ultima_visita y crea entrada de historial.
HISTORIAL CLÍNICO (Sheet lateral derecho 420px): rótulo, nombre, botón "Imprimir" (vista print CSS) y cerrar ×; lista
cronológica: tratamiento, fecha a la derecha, "Se hizo: Pieza 16", notas; incluye odontogramas archivados como entradas.
ACEPTACIÓN: recepción sin acceso_clinico no ve Ficha clínica, IHOS ni Historial; el IHOS se recalcula al tocar las flechas;
Dar de alta cambia el presupuesto a alta; imprimir muestra solo el historial en A4.

---

## Diapositiva 19

Prompt 6A · Odontograma base, numeración FDI y dentición
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-6A.md  ·  odontograma base, numeración fdi y dentición
Construye /pacientes/[id]/odontograma (base visual) en DentiFlow según la NTS N° 188-MINSA/DGIESP-2022 (Anexo, pág. 22).
CABECERA: "‹ Ficha", rótulo "Odontograma", nombre + edad; botones "Manual" (Sheet con la leyenda del catálogo) y
"Agendar atención". LAYOUT 3 columnas: herramientas 200px | lienzo 1fr | catálogo 360px (< 900px: apilado).
NUMERACIÓN FDI "Dígito Dos" (NTS 5.4) en lib/odonto/piezas.ts:
permanente sup 18→11 | 21→28, inf 48→41 | 31→38 (32 piezas); decidua sup 55→51 | 61→65, inf 85→81 | 71→75 (20).
Helpers: tipoPieza(n) incisivo|canino|premolar|molar, arcada(n), cuadrante(n), esDecidua(n), vecinas(n, mismo cuadrante).
DENTICIÓN (segmented vertical): Adulto | Niño | Mixta. Mixta sigue el Anexo: recuadros + 18–28; recuadros + 55–65;
85–75 + recuadros; 48–38 + recuadros. Cambiar de dentición NO borra hallazgos: solo cambia qué piezas se ven.
Default por edad (< 6 años Niño, 6–12 Mixta, > 12 Adulto), editable y guardado en odontograma.denticion.
LIENZO SVG <Odontograma/> (viewBox fijo, escala al ancho; gráfico en negro como pide la NTS 5.17). Cada <Pieza n> tiene:
RECUADRO de siglas (arriba en superiores, abajo en inferiores; NTS 5.12 y 5.16; admite varias siglas), NÚMERO,
RAÍZ según el Anexo (1 en anteriores; 2 en 14/24 y molares inferiores; 3 en molares superiores) y CORONA en vista
oclusal con 5 zonas clicables: V, L/P, M, D y O (posteriores) o I (anteriores). M siempre hacia la línea media
(se invierte por cuadrante). Línea media vertical y rótulos SUPERIOR / INFERIOR.
Capas: base → caras → símbolos de pieza → símbolos entre piezas → trazos de lápiz → selección (hit-test por capa).
Hit-areas ≥ 32px en touch; hover y foco con --accent; aria-label "Pieza 16, cara oclusal".
PIE: Especificaciones (NTS 5.14) y Observaciones (5.15) con "Dictar" (Web Speech API, es-PE) y fecha del odontograma.
VERSIONES: "Archivar y empezar uno nuevo" (NTS 5.6 y 5.11): el archivado queda solo lectura y va al historial.
FUERA DE ALCANCE: catálogo, modos y reglas (Prompts 6B–6D). Deja la interfaz marcar(hallazgoId, destino, estado) vacía.
ACEPTACIÓN: 32 piezas en Adulto, 20 en Niño y 52 en Mixta, en el orden del Anexo; clic en 16-O selecciona esa cara;
la cara M de la 11 mira a la 21 y la de la 21 a la 11; Adulto→Niño→Adulto conserva todo; usable en tablet y celular.

---

## Diapositiva 21

Prompt 6B · Catálogo MINSA completo como datos
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-6B.md  ·  catálogo minsa completo como datos
Implementa el catálogo de hallazgos MINSA como DATOS. Fuente única: minsa_hallazgos.json (adjúntalo al chat).
SEED: supabase/seed/catalogo_minsa.sql generado desde el JSON: 38 hallazgos (6.1.1–6.1.38) con numeral y página de la NTS.
Campos: id, numeral, nombre, sigla[], tipo_marcado, color_regla, ubicacion, dibujo, notas, pagina. Test: count = 38.
TIPOS (lib/odonto/catalogo.ts): tipo_marcado = recuadro_sigla | pieza_grafico | cara | numero_pieza | entre_piezas |
rango_piezas | arcada (sufijo +recuadro si además lleva sigla). color_regla = siempre_azul | siempre_rojo |
azul_bueno_rojo_malo.
REGLA DE COLOR (NTS 5.12 y 5.13, pág. 5): solo dos colores. AZUL #1C4FD1 = buen estado o no patológico; ROJO #C0271F =
mal estado, temporal o patológico. colorDe(h, estado) aplica color_regla; el toggle "Buen estado / Mal estado" del panel
solo se habilita si color_regla = azul_bueno_rojo_malo. Siglas del recuadro con el mismo color que el símbolo.
DIBUJO: un renderer por hallazgo en components/odonto/simbolos/*.tsx, registrado en un mapa id → componente:
aparato fijo: cuadrado con cruz en piezas extremas + línea recta en ápices · removible: zig-zag en ápices
corona: cuadrado que bordea la corona + CM|CF|CMC|CV|CLM · corona temporal: cuadrado rojo + CT · diastema: ")("
edéntulo: línea horizontal sobre las coronas · espigo-muñón: línea en raíz + cuadrado en corona · fractura: línea
fusión: 2 círculos que se cortan sobre 2 números · geminación: círculo en el número · giroversión: flecha curva
ausente: aspa + DNE|DEX|DAO · clavija: triángulo junto a la raíz · erupción: flecha zig-zag hacia oclusal
extruida / intruida: flecha vertical fuera de la pieza (sale / entra) · supernumeraria: círculo con S entre ápices
pulpotomía: pulpa coronal pintada + PP · prótesis fija: línea + verticales en pilares · completa: 2 líneas en arcada
removible: 2 líneas en piezas reemplazadas · TC: línea en raíz + TC|PC · sellante: trazo por fisuras + S
desgaste: trazo + DES · caries y restauración: caras pintadas + sigla · transposición: 2 flechas curvas cruzadas.
Solo sigla: DDE (O, PE), FFP, I, IMP, MAC, MIC, M1–M3, E, M/D/V/P/L, RR.
PANEL CATÁLOGO: buscador (atajo "/", sin acentos, por nombre y sigla), RECIENTES (8), LO MÁS USADO (top 8 de la clínica),
lista A–Z con índice lateral; variantes en submenú (Corona › tipo, Ausente › DNE/DEX/DAO, Movilidad › grado,
Restauración › material). Cada fila: mini-ícono del símbolo + sigla. "Manual" se genera desde el mismo catálogo.
EXTRAS DE LA CLÍNICA (propio = true, fuera de la NTS): extraccion_indicada (rojo); otros solo si el odontólogo los pide.
ACEPTACIÓN: snapshot SVG de los 38 símbolos en azul y en rojo; ningún símbolo usa otro color; buscar "cd" encuentra
Caries de dentina; el Manual lista 38 numerales con su página + extras marcados "propio".

---

## Diapositiva 23

Prompt 6C · Modos de marcado: por pieza, por zona, lápiz y entre piezas
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-6C.md  ·  modos de marcado: por pieza, por zona, lápiz y entre piezas
Implementa los MODOS DE MARCADO del odontograma de DentiFlow (panel "CÓMO MARCAS").
MODELO: marcar(hallazgoId, destino, estado) crea 1 fila en hallazgo. El destino depende de tipo_marcado (Prompt 6B):
{pieza} | {pieza, caras[]} | {pieza, pieza_hasta} (entre_piezas, rango_piezas) | {arcada sup|inf} | {trazo, pieza}.
POR PIEZA (default): elegir hallazgo + estado y tocar la pieza: se crea con UN clic (pointerup), sin doble clic ni paso
de confirmación. Debounce de 300 ms solo para no duplicar por doble toque.
POR ZONA: tocar una o varias caras (V, L/P, M, D, O/I) de la misma pieza; "Listo" o tocar otra pieza confirma; Esc
cancela. Para caries, restauraciones y sellantes.
ENTRE PIEZAS / RANGO (sin drag & drop): tocar pieza A y luego pieza B:
transposición: 2 flechas cruzadas sobre los números de A y B (36↔37). La NTS habla de piezas adyacentes del mismo
cuadrante; permitir no adyacentes de la misma arcada con aviso (caso 38→36 de la reunión).
diastema: ")(" en el espacio entre A y B contiguas (incluye 11|21 a través de la línea media).
aparato ortodóntico fijo: A y B son las piezas extremas; se crea con ESOS dos toques, nunca pide un tercero.
prótesis parcial fija: tramo A–B con verticales en los pilares (editables) · removible: piezas elegidas.
fusión: 2 piezas vecinas · supernumeraria: entre A y B.
ARCADA: aparato removible, prótesis completa y edéntulo total solo piden Superior / Inferior.
LÁPIZ: trazo libre rojo o azul (Pointer Events, presión, palm rejection; dedo y stylus en tablet y celular). Al soltar,
el trazo se ASOCIA a la pieza que más toca; si es ambiguo, popover "¿A qué pieza?" con candidatas + selector de
cualquier pieza. Luego pide el hallazgo (o "solo dibujo"). Un trazo nunca queda sin pieza.
CORREGIR: Borrar marcas (tocar un símbolo lo quita), Deshacer / Rehacer (Ctrl+Z, Ctrl+Shift+Z, pila de 50), Limpiar
todo con confirmación. Cada acción es un comando reversible; se persiste en lote al Guardar.
ESTADO: store Zustand odontoStore {modo, hallazgoActivo, estado, seleccion, comandos}; atajos P / Z / L / E (entre piezas).
ACEPTACIÓN (Playwright, mouse y touch): transposición 36-37 con 2 toques; aparato fijo 13-23 aparece con 2 toques y crea
exactamente 1 hallazgo; trazo de lápiz sobre la 28 queda con pieza = 28; deshacer revierte cada caso.

---

## Diapositiva 25

Prompt 6D · Reglas automáticas de hallazgos
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-6D.md  ·  reglas automáticas de hallazgos
Implementa las REGLAS AUTOMÁTICAS del odontograma en lib/odonto/reglas.ts (funciones puras, tests con Vitest).
CARIES POR CARAS (pedido del odontólogo; la NTS 6.1.16 define MB/CE/CD/CDP por profundidad):
al marcar Caries por zona: 1 cara → CE (caries de esmalte); 2 o más caras de la misma pieza → CD (caries de dentina).
Recalcular al agregar o quitar caras (CE ↔ CD). MB (mancha blanca) y CDP (compromiso pulpar) son MANUALES y la regla
nunca los sobrescribe. Caries siempre en ROJO: caras pintadas + sigla roja en el recuadro.
COLOR (NTS 5.12 y 5.13): todo hallazgo en mal estado se dibuja y rotula en ROJO; en buen estado, AZUL (según color_regla).
Tratamiento de conductos / endodoncia (TC, PC): línea en la raíz azul en buen estado; ROJA en mal estado o indicada.
Hoy sale azul: corrígelo y cúbrelo con test.
EXTRACCIÓN: agrega "Extracción indicada" (hallazgo propio de la clínica; la NTS no lo tiene) → aspa ROJA sobre la pieza
+ sigla roja. Al marcarla hecha pasa a Pieza ausente DEX (aspa azul, NTS 6.1.20).
REMANENTE RADICULAR: sigla "RR" roja en el recuadro (NTS 6.1.32) Y además marca en rojo TODA la corona (pedido del
odontólogo): las 5 caras, también en dentición decidua.
OTRAS: corona temporal y restauración temporal siempre rojo; movilidad pide grado (M1, M2, M3); pieza ausente desactiva
sus caras; edéntulo total aplica a toda la arcada; varias siglas por pieza se concatenan (NTS 5.16).
CONFLICTOS: no permite caries sobre pieza ausente; corona + caries en la misma pieza pide confirmación.
SUGERENCIA: cada regla devuelve también {servicioSugerido, piezas, cantidad} para el presupuesto (Prompt 6E):
CE → Caries de esmalte (resina simple) · CD → Caries de dentina (resina compuesta) · CDP o TC indicado → Endodoncia ·
Extracción indicada → Exodoncia (precio pendiente) · RR → Exodoncia de remanente (precio pendiente).
ACEPTACIÓN (Vitest): 16 con O → CE; 16 con O+M → CD; quitar M → CE; MB nunca cambia sola; endodoncia en mal estado =
#C0271F; RR en 46 pinta 5 caras + "RR"; extracción indicada en 18 sale roja; cobertura 100% en reglas.ts.

---

## Diapositiva 27

Prompt 6E · Presupuesto automático desde el odontograma
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-6E.md  ·  presupuesto automático desde el odontograma
Implementa el PRESUPUESTO AUTOMÁTICO bajo el odontograma (secciones "Plan de tratamiento" y "Presupuesto").
SUGERENCIAS: desde los hallazgos en mal estado (reglas de 6D) arma "N sugerencias" (chip con contador). Cada una:
piezas, hallazgo, servicio sugerido y precio de la lista del paciente; "Agregar" por fila y "Agregar todas".
Lo marcado con LÁPIZ entra igual, porque el trazo ya tiene pieza (Prompt 6C).
AGRUPAR: caries iguales con el mismo servicio van en UNA línea con varias piezas ("Caries de dentina · 16, 26, 36");
cantidad = nº de piezas. "Desagrupar" con un clic.
LÍNEA: piezas[] | servicio | cantidad (stepper, entero ≥ 1) | precio unitario (editable) | subtotal = cantidad × precio
unitario, siempre calculado. Ej.: Radiografía periapical, cantidad 3, S/ 15 → S/ 45.
Modo de cobro: por_diente → cantidad por defecto = nº de piezas; por_servicio → 1; por_unidad → editable.
TOTALES: suma de subtotales, descuento (S/ o %), TOTAL en Space Grotesk 32px; numeric con 2 decimales.
AGREGAR PROCEDIMIENTO (botón verde): buscador de servicio + SELECTOR DE PIEZA con TODAS las piezas de la dentición
activa (grilla FDI 18–28 / 48–38 y 55–85, multiselección) + "sin pieza" (radiografía, limpieza). El valor guardado es
el número FDI, no un índice de lista: elegir 48 guarda 48.
PRECIOS SEMILLA (lista Normal, S/): Caries de esmalte / simple (resina simple) 120 · Caries de dentina (resina compuesta)
160 · Endodoncia / compromiso pulpar (CDP) 550 · Radiografía periapical 15 c/u. Resto en Ajustes › Servicios.
ESTADO POR LÍNEA: por hacer (cotiza) | aceptado | hecho; "Ordenar tratamientos" con drag & drop.
PDF (@react-pdf/renderer): clínica, paciente, fecha, tabla, descuento y total. Checkbox "Incluir odontograma" (activo
por defecto): agrega el odontograma (SVG → PNG) y Especificaciones. "Enviar por WhatsApp" con el enlace del PDF.
GUARDAR: presupuesto + tratamientos en una transacción (RPC guardar_presupuesto) que recalcula subtotales en el servidor.
ACEPTACIÓN: CD en 16, 26 y 36 → 1 línea, cantidad 3, S/ 480; Rx periapical × 3 = S/ 45; descuento 10% aplica al total;
agregar procedimiento en 48 guarda 48; trazo de lápiz en 28 llega a sugerencias; PDF con y sin odontograma.

---

## Diapositiva 29

Prompt 6F · QA: pruebas de aceptación con los bugs de la reunión
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-6F.md  ·  qa: pruebas de aceptación con los bugs de la reunión
Escribe la suite de aceptación del odontograma: e2e/odontograma.spec.ts (Playwright; escritorio y tablet 820×1180 con
touch) + tests de reglas. Cada caso reproduce un bug de la reunión del 7 oct 2026 y DEBE fallar antes del arreglo.
FIXTURE: "Paciente QA", adulto, lista Normal con precios semilla (120 / 160 / 550 / 15). Helpers: marcar(), marcarZona(),
trazarLapiz(), entrePiezas(), abrirPresupuesto(), lineas(). data-testid: "pieza-28", "cara-16-O", "linea-presupuesto".
QA-01 Lápiz → presupuesto: trazo rojo sobre la 28 + "Caries" → hallazgo con pieza = 28 y sugerencia con pieza 28.
QA-02 Elegir pieza: Agregar procedimiento → 48 → la línea dice 48 (no 45). Repetir con 18, 38, 55 y 85.
QA-03 Cantidad × precio: Radiografía periapical, cantidad 3 × S/ 15 → subtotal y total S/ 45; cantidad 2 → S/ 30.
QA-04 Transposición 36-37: entre piezas, tocar 36 y 37 → 2 flechas cruzadas sobre los números; persiste al recargar.
Caso 38→36: se permite con aviso.
QA-05 Aparato fijo en un clic: elegir Aparato ortodóntico fijo, tocar 13 y 23 → aparece al instante, sin tercer toque ni
doble clic; existe exactamente 1 hallazgo.
QA-06 RR corona completa: Remanente radicular en 46 → sigla "RR" roja + las 5 caras de la corona en rojo.
QA-07 Endodoncia roja: Tratamiento de conductos en mal estado en 36 → línea de raíz y sigla en #C0271F.
QA-08 Caries automática: 16-O → CE (S/ 120); agregar 16-M → CD (S/ 160); MB y CDP no cambian solos.
QA-09 Extracción: Extracción indicada en 18 → aspa y sigla rojas + sugerencia de exodoncia.
QA-10 Agrupar: CD en 16, 26 y 36 → una línea "16, 26, 36", cantidad 3, S/ 480.
QA-11 PDF: con "Incluir odontograma" el PDF trae la imagen; sin marcar, solo la tabla.
QA-12 Catálogo: el panel lista los 38 numerales de minsa_hallazgos.json; snapshot de cada símbolo en azul y rojo.
QA-13 Color: ningún símbolo usa un color distinto de #1C4FD1 o #C0271F (lint del SVG en test).
QA-14 Dentición: Adulto 32, Niño 20, Mixta 52 piezas; cambiar de dentición no pierde marcas.
SALIDA: docs/qa-odontograma.md con ID, pasos, esperado, estado (pasa / falla) y captura; CI corre la suite en cada PR.
ACEPTACIÓN: los 14 casos en verde en escritorio y tablet; el odontólogo repite QA-01 a QA-07 a mano y firma el checklist.

---

## Diapositiva 31

Prompt 7 · Agenda, nueva cita, detalle y cumpleaños
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-07.md  ·  agenda, nueva cita, detalle y cumpleaños
Construye /agenda en DentiFlow. PageHeader "Agenda", subtítulo "Toca una hora libre para agendar, o una cita para verla.",
botón outline "Cumpleaños" (→ /agenda/cumpleanos).
LAYOUT 2 columnas (1.4fr | 1fr):
MES (Card): título "Octubre de 2026" con flechas ‹ ›; cabecera D L M M J V S; celdas 64px radio 10px con número y hasta 2
chips de cita (fondo --accent-2, texto blanco 10px, "HH:MM NOMBRE…" truncado) y "+N más". Días no laborables (según
horario) en gris. Hoy: número en círculo teal; día seleccionado: círculo navy y borde. Días con citas: fondo --accent-50.
DÍA (Card): rótulo "CITAS DEL DÍA", "Miércoles 7 de octubre" (7 en 28px), flechas ‹ ›. Línea de tiempo con scroll entre la
hora de apertura y cierre (filas de 30 min, etiqueta cada hora en Space Grotesk). Citas como bloques absolutos según
inicio/fin, borde izquierdo con el color del doctor, texto "11:30 PACIENTE · servicio". Línea roja de hora actual.
Si hay cumpleaños ese día: franja rosa arriba "NOMBRE · cumple N años" + botón WhatsApp "Saludar".
NUEVA CITA: click en hora libre (o /agenda/nueva) abre Dialog: tipo (Cita de paciente | Evento: reunión, vacaciones, bloqueo),
paciente (combobox con crear rápido), doctor, servicio (duración por defecto del servicio), fecha, hora inicio, fin
calculado y editable, notas. Valida choques con otras citas del doctor y horario de atención; muestra advertencia.
DETALLE (Popover anclado al bloque): "Cita", rango "11:30 – 12:10" teal, paciente, servicio · doctor; acciones Atender ›,
Editar, Cancelar, No vino, × eliminar. Respeta Ajustes > Calendario: en modo privado cada doctor ve solo sus citas.
CUMPLEAÑOS: lista del mes actual ordenada por día: avatar iniciales, NOMBRE, "🎂 día N", botón WhatsApp "Saludar" con plantilla
"cumpleanos". Selector de mes.
DATOS: realtime de Supabase en la tabla cita para refrescar la vista; arrastrar un bloque para mover la cita (opcional).
ACEPTACIÓN: crear una cita la pinta en el mes y en el día sin recargar; no permite dos citas del mismo doctor solapadas;
"+N más" abre el día; las flechas del día cruzan de mes; navegación por teclado en el mes.

---

## Diapositiva 33

Prompt 8 · Seguimiento: recordatorios, reactivación y presupuestos
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-08.md  ·  seguimiento: recordatorios, reactivación y presupuestos
Construye /seguimiento en DentiFlow (equivale a "pacientes por contactar").
PANEL DE RESULTADOS (Card con cabecera navy #1E293B): rótulo "TU TRABAJO DE SEGUIMIENTO", mes a la derecha, frase "N% de los
que contactaste agendó su cita". 4 KPIs en fila separados por líneas: CONTACTASTE (a cuántos escribiste este mes),
AGENDARON, VINIERON (dentro de 60 días del mensaje), ESPERANDO (sin respuesta). Acordeón "¿Cómo decide la app a quién
mostrar?" con pasos numerados: Día 0 primer aviso · Día 20 segundo aviso (texto distinto) · Día 65 último aviso · Después
descansa (pasa a Reactivar marcado sin respuesta).
PESTAÑAS (botones outline, activa con fondo --accent-50 y borde teal) + select "Ordenar: por fecha | por doctor | por nombre":
1. Recordatorios: pacientes con proximo_control vencido o por vencer. Fila: NOMBRE, punto color doctor + "Dr. X · Control ·
hace N días", badge rojo "CONTACTO ATRASADO" si pasó la fecha, botones "Lo llamé" (registra contacto_log tipo llamada)
y WhatsApp (abre plantilla del aviso que toca y registra contacto_log).
2. Reactivar perdidos: sin visita hace 6+ meses. Fila con "no viene hace N meses" y botón WhatsApp "Reactivar".
3. Presupuestos no aceptados: banner informativo (fondo --accent-50); fila "Dejó sin hacer: tratamientos · S/ monto", "última
visita hace N meses · sin alta registrada", badge "MOMENTO DE RECONTACTAR" cuando pasan ~3 meses; botón "Recontactar".
4. Post-atención: atendidos ayer o antes con indicaciones; botón "Preguntar cómo sigue". Vacío: "Nadie por ahora…".
LÓGICA (SQL view o función en Postgres): calcula para cada paciente qué aviso toca (0/20/65 días desde proximo_control y
último contacto) y excluye a quien ya tiene cita futura. El badge de la barra lateral usa el conteo de la pestaña 1.
MENSAJES: lib/whatsapp.ts render(plantilla, vars) con {paciente} {clinica} {cuando} {servicio} {doctor} {enlace}; normaliza
teléfono a 51XXXXXXXXX; abre wa.me en pestaña nueva.
ACEPTACIÓN: tras pulsar WhatsApp el paciente sale de "pendientes de hoy" y suma en CONTACTASTE; si agenda dentro de 60 días
cuenta en AGENDARON; no se repite el mismo texto en el 2º aviso; tests unitarios de la regla 0/20/65.

---

## Diapositiva 35

Prompt 9 · Finanzas: resumen, caja, dashboard y módulos por plan
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-09.md  ·  finanzas: resumen, caja, dashboard y módulos por plan
Construye /finanzas, /finanzas/caja y /finanzas/dashboard en DentiFlow. Solo admin ve toda la clínica; doctor ve lo suyo.
/finanzas: PageHeader "Finanzas", subtítulo "{Mes} · lo que está pasando en la clínica".
Sección "EL DINERO DE {MES} · lo que factura la clínica": 4 KPI cards (Space Grotesk 28px): COBRADO (card resaltada fondo
--accent-50, delta ▲/▼ % vs mes anterior en chip), POR COBRAR ("Ver en Caja →"), PRESUPUESTOS NO ACEPTADOS ("Ver los N →"
a Seguimiento), DESCUENTOS.
Sección "EL TRABAJO DE {MES}": CITAS (delta + "% asistió"), TRATAMIENTOS (hechos), card "RECUPERADOS" (cabecera teal):
pacientes que volvieron tras un mensaje (contacto_log → cita atendida en 60 días) y S/ cobrado de ellos.
"ENTRA A VER EL DETALLE": cards enlace Caja y Dashboard. "SOLO EL DUEÑO": Staff médico, Cuadre de caja, Gastos, Reportes,
Seguros con badge de plan (PRO/ADICIONAL/PREMIUM). Si el plan no lo incluye, la página muestra tarjeta con candado.
/finanzas/caja: 4 KPIs (Por cobrar, Cobrado en el mes, Pacientes con saldo, card teal "Cuadrar caja"). Tabla "Por cobrar":
Paciente (+ tratamientos y "último pago hace N días") | Aceptado | Descuento | Pagado | Saldo (rojo) | acciones "Estado de
cuenta" (Sheet con movimientos y PDF), primario "Registrar pago" (Dialog: monto <= saldo, método efectivo/Yape/Plin/
transferencia/tarjeta/otro con su color, nº de operación, fecha) y WhatsApp de recordatorio de pago.
/finanzas/dashboard: filtros "Ver" (toda la clínica | doctor) y "Periodo" (todo el año | mes). Mismos KPIs anuales con delta vs
año pasado. Gráfico de barras Recharts "Cómo viene el año" (select Plata cobrada | Citas | Tratamientos; etiqueta encima
"S/ 15k"; click en un mes filtra todo el dashboard; pie "Total del año · mejor mes"). Dona "Tratamientos del año" por
categoría (colores #0891B2 #EB6834 #2A78D6 #EDA100 #8B5CF6 #94A3B8) con leyenda "N · %".
CUADRE DE CAJA (si plan lo incluye): cierre diario por método de pago, efectivo contado vs esperado, quién cerró, cuadró sí/no.
DATOS: vistas SQL v_finanzas_mes, v_saldos, v_tratamientos_categoria; montos numeric y formato "S/ 2,330" (Intl es-PE).
ACEPTACIÓN: registrar un pago actualiza saldo, Por cobrar y Cobrado al instante; los deltas calculan bien con mes previo en
cero (muestra "—"); el dashboard filtrado por doctor suma igual que la tabla; tests de las vistas con datos semilla.

---

## Diapositiva 37

Prompt 10 · Ajustes: clínica, precios, usuarios, plantillas y horario
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-10.md  ·  ajustes: clínica, precios, usuarios, plantillas y horario
Construye /ajustes en DentiFlow con subpáginas (/ajustes/[seccion]) y enlace "‹ Volver a Ajustes" en cada una.
DATOS DE LA CLÍNICA (Card): Tu nombre, Nombre de la clínica, botón "Guardar"; "Cambiar mi clave" (PIN); "Tu color en la
agenda": 8 círculos (#0E7490 #1E293B #7C4DCC #C04B7D #AEB7C4 #2563EB #A21CAF #64748B); los usados por otros se ven
apagados y deshabilitados; texto de ayuda.
ACCESOS (grid 2 columnas de cards con ícono en cuadro --accent-50, título, subtítulo con conteo y chevron):
Servicios y precios (N servicios) · Usuarios y permisos (N de M doctores · N en recepción) · Plantillas de mensajes (N) ·
Calendario/Horario (Privado|Compartido) · Mi plan (vence en N días) · Instalar la app · Novedades · Mis pacientes · Soporte.
Botón "Cerrar sesión" centrado al final.
SERVICIOS Y PRECIOS: explicación "por diente" (multiplica por pieza) vs "por servicio" (precio único). Selector de LISTA DE
PRECIOS (pastillas: Normal + "+ Agregar empresa o seguro"). Tabla editable inline con cabecera teal oscuro: Servicio |
Precio (S/) | Cómo se cobra (por diente | por servicio | por unidad) | Me cuesta (S/) | Duración | Ocultar.
Autosave con debounce y toast.
SEED lista Normal (S/): Caries de esmalte / simple (resina simple) 120 · Caries de dentina (resina compuesta) 160 ·
Endodoncia / compromiso pulpar (CDP) 550 · Radiografía periapical 15 c/u (por unidad). Resto: pendiente, editable.
USUARIOS Y PERMISOS: banner "N de M doctores · plan" y "Recepción: gratis". Fila por usuario: punto de color, nombre · rol,
select prefijo (Dr./Dra./—), paleta de 8 colores, a la derecha "acceso clínico" o checkbox "ve historiales" (recepción).
Botón "+ Nuevo usuario" (nombre, rol, PIN inicial). Límite de doctores según plan.
PLANTILLAS DE MENSAJES: pestañas por categoría con contador (Contactar, Agenda y citas, Después de atender, Encuesta,
Presupuesto, Cumpleaños, Consentimientos). Por plantilla: título, textarea, chips de variables insertables ({paciente}
{clinica} {cuando} {servicio} {doctor} {enlace}), "Guardar" y "Restaurar" (vuelve al texto semilla). Vista previa.
CALENDARIO/HORARIO: "Quién ve qué": segmented Compartido | Privado para citas. "Cuándo atiendes": fila por día con switch
y dos time pickers (inicio, fin); se usa al agendar y en la agenda.
MIS PACIENTES: segmented "Solo mis pacientes" | "Toda la clínica" (solo afecta tu vista) con contador; "Quién te cubre":
colega + fecha hasta. MI PLAN: estado, vencimiento y métodos de pago configurables por variables de entorno (sin datos
personales en el código). NOVEDADES: modal con changelog en MDX y botón "Entendido".
ACEPTACIÓN: seed trae los 4 precios; cambiar precio se refleja en el presupuesto del odontograma; un color no puede repetirse
entre usuarios; desactivar un día
bloquea esas horas en Agenda; restaurar plantilla recupera el texto original; solo admin entra a Usuarios.

---

## Diapositiva 39

Prompt 11 · Móvil y PWA
Copia y pega en Cursor (Agent) o Claude. El mismo texto está en prompts_v2.md.
prompt-11.md  ·  móvil y pwa
Adapta DentiFlow a móvil (390-760px) y conviértela en PWA instalable. No crees vistas separadas: usa los mismos componentes.
NAVEGACIÓN: barra inferior fija (Inicio, Finanzas, Pacientes, Agenda, Ajustes), 64px + safe area, fondo var(--rail),
ícono 22px + etiqueta 11px, activo en blanco con ícono teal. Seguimiento se abre desde la card de Inicio y el badge.
Cabecera de marca compacta (logo propio a la izquierda, 56px) solo en Inicio, Pacientes y Finanzas.
INICIO: título y fecha a la izquierda; buscador a lo ancho con botón de voz; fila con "Agendar cita" (outline) y
"+ Nuevo paciente" (primario) al 50%; chip DEMO; cards en una columna en el orden: Acciones del día, Citas de hoy,
Esta semana (scroll horizontal), Tratamientos por continuar.
AGENDA: cabecera "Agenda" + botón "Cumpleaños" + icon button cambiar vista (mes/semana) + FAB "+" teal. Card con
"Octubre de 2026 ⌄" (abre mes completo), botón "Hoy", flechas, tira de 7 días con punto bajo los días con citas y hoy en
círculo teal ("HOY"). Debajo la línea de tiempo del día a ancho completo. Tocar hora libre abre la cita como bottom sheet.
PACIENTES: botón cuadrado de voz + "+ Nuevo paciente" a lo ancho; buscador; lista de 1 columna con las 3 acciones.
FINANZAS: KPIs apilados a ancho completo; tablas de Caja como lista de tarjetas (paciente, saldo en rojo, botones).
FORMULARIOS: inputs 48px, botón Guardar a ancho completo bajo los campos; Dialogs pasan a bottom sheets (vaul).
PWA: manifest (nombre, colores #0E7490 / #EEF1F6, íconos 192/512 maskable), service worker con Serwist: cache de assets y
shell, página offline, prompt "Instalar la app" en Ajustes (beforeinstallprompt; instrucciones para iOS).
RENDIMIENTO: imágenes next/image, listas virtualizadas, carga diferida de Recharts y del odontograma.
ACEPTACIÓN: en iPhone 12 (390x844) y Pixel 7 no hay scroll horizontal; ningún botón tapado por la barra inferior; la app se
instala y abre en modo standalone; Lighthouse PWA y móvil >= 90; tests Playwright con viewport móvil para las 5 pestañas.
