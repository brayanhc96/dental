Lee CLAUDE.md, SEGURIDAD-EDICION.md y TODO docs/referencia/ref-odontograma/ (nts188-simbolos.md, dentalpin/*.png, nts188/*.jpg). Abre cada imagen y mírala antes de diseñar. Usa /ux-pro-max o tu skill de UI/UX si existe.

CONTEXTO: odontólogo peruano en consulta, paciente en el sillón, poco tiempo, a veces con guantes en tablet. Quiere marcar en máximo 3 clics, ver el estado de la boca de un vistazo y salir con odontograma MINSA, presupuesto y evolución. El diseño visual actual (colores, tipografía, dientes SVG, panel "Registro") ESTÁ BIEN: NO lo rehagas, solo reacomoda y completa.

REGLAS DE REFERENCIA:
- DentalPin manda en la INTERACCIÓN (cómo se usa). Guíate de sus capturas en docs/referencia/ref-odontograma/dentalpin/.
- La NTS 188 manda en los SÍMBOLOS y COLORES. Guíate de docs/referencia/ref-odontograma/nts188/*.jpg y nts188-simbolos.md.
- El diseño visual actual del sistema se mantiene.
- Sala limpia: replica la forma de uso, NO copies código, textos, íconos ni SVG de DentalPin ni Recall. Todo desde cero.

==================================================
1. CABECERA (fija y compacta)
==================================================
Nombre, edad, HC, DNI; chips rojos de alertas (alergias, anticoagulantes, embarazo). A la derecha: selector de versión (Inicial / Evolución N con fecha), botones "Historia clínica", "Imprimir MINSA" y "Nueva evolución".
→ Guíate de: dentalpin/rc-01-recall-layout.png (cabecera limpia con nombre + edad y acciones a la derecha).

==================================================
2. PESTAÑAS DE LA PÁGINA
==================================================
Una sola fila: Odontograma · Presupuesto · Evolución · Historial. Odontograma abre por defecto.
→ Guíate de: dentalpin/dp-01-pestanas-diagnostico.png (estilo de pestañas segmentadas).

==================================================
3. PESTAÑA ODONTOGRAMA — 2 COLUMNAS (escritorio ≥1280px)
==================================================
Izquierda (65%): selector Permanente/Temporal/Mixta + gráfico actual + recuadros de siglas arriba/abajo + Especificaciones y Observaciones (textarea con autoguardado, como pide la NTS) debajo del gráfico.
→ Guíate de: dentalpin/rc-01-recall-layout.png (recuadros de siglas sobre/bajo cada diente y campos Especificaciones/Observaciones debajo) y nts188/nts-p07.jpg (recuadros oficiales).

Derecha (35%), panel contextual que cambia:
a) Sin diente elegido: "Resumen de la boca" (conteo de caries, ausentes, restauraciones, pendientes en rojo) + lista de hallazgos registrados agrupada por pieza, con editar/anular con motivo y botón "Crear presupuesto".
   → Guíate de: dentalpin/dp-07-lista-condiciones.png (lista de condiciones con pieza + hallazgo + caras y botón "Crear plan").
b) Con diente elegido: panel "Registro" actual (dibujo grande de la pieza con caras clicables) + hallazgos de esa pieza + selector de hallazgos (punto 4).
   → Guíate de: dentalpin/dp-05-modal-caras-vacio.png y dentalpin/dp-06-modal-caras-seleccion.png (vista oclusal con caras clicables, botones M/D/O/V/L, chips "Superficies seleccionadas"). En escritorio va DENTRO del panel Registro, sin modal.

==================================================
4. SELECTOR DE HALLAZGOS (dentro del panel derecho)
==================================================
Buscador arriba, "Recientes" (últimos 6 usados por el doctor) y pestañas por especialidad con tarjetas con ícono propio; un punto en la tarjeta indica que va por caras:
- Diagnóstico: caries, fractura, pieza ausente, giroversión, posición anormal, supernumeraria, erupción, extruida, intruida, desgaste, discromía, movilidad, remanente radicular.
- Restauración: restauración definitiva (AM/R/IV/IM/IE/C), restauración temporal, sellantes, corona, corona temporal, carilla.
- Endodoncia: tratamiento de conductos (TC/PC), pulpotomía (PP), espigo-muñón.
- Prótesis: fija, removible, completa, edéntulo total, implante (IMP).
- Ortodoncia: aparato fijo, aparato removible.
- Otros: fusión, geminación, transposición, diastema, clavija, macro/microdoncia.
Toggle Bueno (azul #1C4FD1) / Malo (rojo #C0271F) solo en los hallazgos A/R; los de color fijo se pintan solos.
→ Guíate de: dentalpin/dp-01-pestanas-diagnostico.png (pestañas + rejilla de tarjetas con ícono y punto) y dentalpin/dp-02-restauradora-diente-pintado.png (pestaña Restauradora con sus tarjetas).
→ Toggle Bueno/Malo: dentalpin/rc-01-recall-layout.png (botones Sano / Mal estado arriba del catálogo).

==================================================
5. FLUJO DE USO (máx. 3 clics)
==================================================
- Clic en diente → panel Registro. Clic en caras sobre el dibujo grande (multi-selección) → clic en tarjeta → guardado y pintado al instante, con toast "Caries MB en 16 · Deshacer".
  → Guíate de: dentalpin/dp-02-restauradora-diente-pintado.png (el diente 16 se pinta al aplicar) y dentalpin/dp-06-modal-caras-seleccion.png (cara elegida resaltada).
- Si el hallazgo requiere sigla (corona, ausente, conductos, restauración, caries): chips de siglas grandes en el mismo panel; no guarda hasta elegirla ("Elige la sigla para guardar").
  → Guíate de: dentalpin/dp-06-modal-caras-seleccion.png (estilo de botones grandes M/D/O/V/L, úsalo igual para siglas).
- Hallazgos de varias piezas (prótesis, fusión, diastema, transposición, aparatos): modo rango "Toca la pieza inicial y la final".
  → Símbolo: nts188/nts-p10.jpg (fusión) y nts188/nts-p16.jpg (prótesis).
- Modo pincel: elegir tarjeta primero y tocar varios dientes seguidos; Esc para salir.
- Hover o pulsación larga en diente: popover con nombre ("Primer molar superior derecho") y sus hallazgos.
  → Guíate de: dentalpin/dp-04-popover-diente.png.
- Atajos: flechas entre dientes, Ctrl+Z deshacer, / buscar.

==================================================
6. SÍMBOLOS NTS 188 (obligatorio)
==================================================
Dibuja cada símbolo exactamente como en la norma (38 hallazgos en nts188-simbolos.md). Correcciones clave:
- Corona (sigla CM/CF/CMC/CV/CLM) y corona temporal CT siempre roja → nts188/nts-p07.jpg
- Edéntulo total: una línea azul sobre las coronas → nts188/nts-p08.jpg
- Fractura: línea simple roja, NO zig-zag → nts188/nts-p09.jpg
- Fusión: 2 círculos cruzados en los números; geminación: 1 círculo en el número; giroversión: flecha curva → nts188/nts-p10.jpg
- Pieza ausente: X azul + sigla DNE/DEX/DAO; quitar "extracción indicada" del catálogo MINSA (pasa a Presupuesto) → nts188/nts-p13.jpg
- Pulpotomía PP: pulpa coronal pintada → nts188/nts-p15.jpg
- Prótesis fija (ápices + verticales en pilares), removible (doble línea en piezas reemplazadas), completa (doble línea en toda la arcada) → nts188/nts-p16.jpg
- Restauración temporal: solo contorno, siempre rojo, sin sigla → nts188/nts-p17.jpg
- Sellantes: líneas en fosas y fisuras + S; conductos: línea en la raíz + TC/PC → nts188/nts-p18.jpg
Leyenda agrupada por las mismas pestañas del selector, con dibujos propios.
→ Guíate de: dentalpin/dp-03-leyenda-completa.png (agrupación por categoría), pero con los símbolos de la NTS.

==================================================
7. PESTAÑA PRESUPUESTO (F1-18 / F1-19)
==================================================
Los hallazgos en rojo aparecen como "sugerencias" con su tratamiento y precio del catálogo (PriceResolver existente, sin reescribirlo). El doctor marca cuáles entran, agrupa en fases (Urgente / Fase 1 / Fase 2), aplica descuento y genera PDF. Estados borrador/aprobado/rechazado. Si F1-18 no existe aún, crea persistencia mínima con migración nueva.
→ Guíate de: dentalpin/dp-07-lista-condiciones.png (botón "Crear plan" que lleva de los hallazgos al presupuesto).

==================================================
8. PESTAÑA EVOLUCIÓN (F1-20)
==================================================
Nota de la atención del día con CIE-10, procedimientos hechos (al marcar un ítem del presupuesto como realizado, el hallazgo pasa a azul en una nueva versión de evolución) y firma del odontólogo.

==================================================
9. PESTAÑA HISTORIAL
==================================================
Línea de tiempo de versiones con comparación lado a lado (inicial vs actual).

==================================================
10. IMPRIMIR MINSA (F1-14)
==================================================
PDF A4 con DomPDF: datos del paciente, gráfico, recuadros de siglas, especificaciones, observaciones, firma y COP.
→ Guíate de: nts188/nts-p07.jpg a nts-p18.jpg (formato oficial del gráfico).

==================================================
11. TABLET Y CELULAR
==================================================
Tablet: el panel derecho pasa a hoja inferior deslizable; área táctil mínima 44px por diente y cara. Celular: gráfico con desplazamiento horizontal; selector de caras como modal u hoja inferior.
→ Guíate de: dentalpin/dp-05-modal-caras-vacio.png (en celular sí usa el modal de caras tal cual).

==================================================
12. CALIDAD
==================================================
Estados vacíos con guía ("Toca un diente para empezar"), carga y error en español. Permisos: asistente marca, no anula ni firma; recepción solo ve. Auditoría de cada cambio. Accesible: contraste, foco visible, aria-label por diente y cara.

==================================================
ENTREGA POR PARTES (un commit por parte, tests Pest y pint en verde)
==================================================
1. Cabecera + pestañas + layout 2 columnas (secciones 1–3).
2. Selector de hallazgos + flujo de 3 clics + siglas + popover (secciones 4–5).
3. Símbolos NTS 188 + leyenda (sección 6).
4. Presupuesto (sección 7).
5. Evolución + historial (secciones 8–9).
6. PDF MINSA + responsive final (secciones 10–11).
Al terminar cada parte: dime qué cambió, qué tomaste de cada captura (sin código copiado) y espera mi "sigue".
