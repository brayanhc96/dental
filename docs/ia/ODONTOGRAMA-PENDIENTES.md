# Odontograma NTS 188 — pendientes para 100 % (rama `feat/odontograma-100`)

Fecha: 2026-11-10 · Brief: `docs/ia/BRIEF-O1-ODONTOGRAMA.md` · Referencia UX (sin copiar código BSL): `docs/referencia/analisis-dentalpin.md` §4.5 · Criterios: `docs/referencia/prompts-v2.md` (6A–6F).

## Estado de la rama (antes de O1)

| Área | En código | Gap |
|------|-----------|-----|
| Lienzo FDI, dentición, catálogo MINSA, marcado pieza/cara/arcada/entre piezas | `OdontogramCanvas`, Volt `pages.patients.odontogram` | QA 6F parcial (reglas lápiz, undo, agrupar presupuesto) |
| Colores rojo/azul + siglas | `FindingCondition`, pintura canvas | Completados → azul vía `TreatmentOdontogramSync` (servicio existía sin cablear a `setItemStatus`) |
| Pestañas Presupuesto borrador | `OdontogramBudgetPreview` | Enlace plan formal / presupuesto F1-18 en UI (tests `resumen-plan-formal`, `presupuesto-plan-formal`) |
| Historial / comparación | Componentes `mini-board`, `legend` | Pestaña Historial era stub “próximamente” (tests `odo-historial-*`) |
| Evolución clínica | `ClinicalNoteService` | Pestaña Evolución stub (test `odo-evolucion-notas`) |
| PDF MINSA | `OdontogramMinsaPdfController` + servicio | Ruta no registrada; botón “Imprimir MINSA” deshabilitado |
| Plan ↔ odontograma | `TreatmentOdontogramSync` | No invocado al marcar ítem **hecho** |
| Permisos | `OdontogramPolicy`, `PatientPolicy::viewOdontogram` | Cubierto en tests Feature (asistente solo lectura) |
| Tests | Suite ~10 Feature odontograma + Unit canvas | MySQL test `clinica_dental_test_odo` (phpunit.xml); entorno local debe tener MySQL activo |

## Inventario por dimensión (100 % MINSA + producto)

### 1. Símbolos y colores (NTS 5.12–5.13, 6B)

- [x] Catálogo seed 38 hallazgos + extras clínica (`CatalogoMinsaSeeder`)
- [x] Renderer SVG por tipo (`OdontogramCanvas`, componentes `tooth` / `span`)
- [ ] Snapshot/lint de los 38 símbolos en azul y rojo (criterio 6B/6F QA-12/13) en CI
- [ ] Algunas reglas 6D (CE↔CD automático, conflictos caries/ausente) — ver tests Unit/Feature faltantes vs `prompts-v2` 6D

### 2. Estados por cara/pieza

- [x] `FindingCondition` bueno/malo, caras M/V/L/D/O
- [x] Resumen lateral (caries, ausentes, restauraciones, rojos)
- [ ] Modo lápiz / trazo con pieza asociada (6C) — no verificado en esta rama
- [x] Ítem de plan **hecho** → resuelve hallazgo rojo y registra resultado azul en nueva evolución (tras cablear sync)

### 3. Historial y comparación

- [ ] Pestaña Historial: timeline de versiones, comparación inicial vs vigente, leyenda `odo-historial-leyenda`, mini-lienzos `odo-compare-canvas` (objetivo O1)
- [x] Selector de versión en cabecera + solo lectura versiones anteriores
- [ ] QA manual F1-11 en navegador 390/1440

### 4. Impresión / PDF

- [ ] Ruta GET `patients.odontogram.minsa-pdf` + enlace `data-testid="imprimir-minsa"` (objetivo O1)
- [ ] Checkbox “incluir odontograma” en PDF presupuesto (F1-18, fuera de MINSA puro)

### 5. Plan de tratamiento y presupuesto

- [x] Borrador desde hallazgos rojo (`OdontogramBudgetPreview`)
- [x] Plan formal en ficha paciente (`?tab=plan`)
- [ ] Enlaces desde resumen y pestaña Presupuesto del odontograma (objetivo O1)
- [ ] Agrupación líneas / “agregar todas” (6E), sync bidireccional plan↔hallazgos al crear ítem desde odontograma

### 6. Permisos por rol

- [x] `odontogram.view` asistente, `odontogram.edit` odontólogo, `viewOdontogram` en paciente
- [ ] Revisión recepción sin odontograma (policy existente)

### 7. Tests (objetivo verde en `tests/Feature/Odontogram/*` + `tests/Unit/Odontogram*`)

| Test / archivo | Motivo fallo conocido |
|----------------|------------------------|
| `OdontogramHistoryEvolutionTest` | UI historial/evolución/plan stub |
| `OdontogramMinsaPdfTest` | Sin ruta ni botón |
| `TreatmentItemOdontogramEvolutionTest` | `TreatmentOdontogramSync` no llamado |
| `OdontogramBudgetPreviewTest` (Unit) | Unit sin `RefreshDatabase` / MySQL |
| Resto suite (352) | MySQL apagado o BD test sin migrar — no alcance odontograma |
| Pest en Windows | Ruta `D:\dev\...` rompe el binding `TestCase::seed()` (namespace `D\dev\...`); workaround: `subst X: D:\dev\clinica-odontograma` y correr Pest desde `X:\`. Falta `CreatesApplication` en rama (añadido en O1). |

## Orden de trabajo O1 (este chat)

1. Documento este inventario ✓  
2. Arreglar tests odontograma (cable sync, ruta PDF, pestañas, Pest Unit DB)  
3. `vendor/bin/pint` en archivos PHP tocados  
4. `php artisan test tests/Feature/Odontogram tests/Unit/Odontogram*` cuando MySQL `clinica_dental_test_odo` esté disponible  
5. Bitácora `docs/ia/CURSOR.md` + commits pequeños en `feat/odontograma-100`

## Fuera de alcance O1 (sin rehacer norma/colores/roles)

- Periodontograma, ortodoncia, portal paciente con odontograma  
- Copiar módulo DentalPin (`referencia/` sin extracto `odontogram` en disco; solo análisis en docs)  
- Cambios a `phpunit.xml` (prohibido por brief)
