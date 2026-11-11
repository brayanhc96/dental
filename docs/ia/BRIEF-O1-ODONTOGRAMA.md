# BRIEF O1 - Odontograma al 100 %
Estas en el worktree D:\dev\clinica-odontograma, rama feat/odontograma-100. Hay otro agente trabajando en otra carpeta: no la toques.
Lee docs/MAPA-DENTALPIN.md, docs/ia/COLABORACION-IA.md y la bitacora del odontograma en docs/.
1) Haz un inventario de lo que falta para que el odontograma (NTS 188-2022 MINSA) quede al 100 %: simbolos y colores (rojo/azul; los completados pasan a azul), estados por cara/pieza, historial y comparacion, impresion/PDF, enlace con el plan de tratamiento y el presupuesto, permisos por rol, y tests que fallan (por ejemplo resumen-plan-formal). Guardalo en docs/ia/ODONTOGRAMA-PENDIENTES.md.
2) Arregla primero los tests que fallan y luego completa lo pendiente. Toma como referencia, si sirve, referencia/clinicareferencia_extracted/dentalpin-main/backend/app/modules/odontogram (lee solo ese modulo).
3) NO cambies la norma MINSA, el diseno/colores actuales ni los roles: completa y mejora, no rehagas.
4) Base de datos de tests: clinica_dental_test_odo (ya configurada en phpunit.xml; creala en MySQL local si no existe). No subas phpunit.xml.
5) Pest para lo que toques y pint en archivos tocados. Registra lo hecho en docs/ia/CURSOR.md.
6) Haz commits pequenos en feat/odontograma-100. Nada de push ni merge. No arranques servidores largos.
