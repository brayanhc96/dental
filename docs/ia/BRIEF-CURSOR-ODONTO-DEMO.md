# Cursor: demo visible + odontograma igual DentalPin
La app que el usuario revisa corre desde ESTA carpeta en http://127.0.0.1:8001 (no la detengas).
1. Haz merge local de la rama feat/demo-seeder (commit 53686a9, 14 pacientes ficticios) en esta rama. Resuelve conflictos. Corre php artisan migrate:fresh --seed, npm run build y php artisan optimize:clear para que los 14 pacientes con odontogramas llenos se vean en 8001. Commit.
2. Completa el odontograma igual a DentalPin (diseno y funcion) con lo pendiente listado en docs/ia/CURSOR.md: vista dual oclusal+lateral en columna, undo, timeline interactivo, modal edicion, popup multi-pieza, strip globales, filtro catalogo 100% Alpine sin roundtrip, QA 1440/390. No cambies norma MINSA (NTS 188), colores ni roles.
3. Tests Pest Odontogram en verde, npm run build, optimize:clear, commit.
Reglas: sin push, sin borrar archivos ajenos. Al final resume en 10 lineas.
Brief original: D:\dev\clinica-odontograma\docs\ia\BRIEF-A-ODONTOGRAMA-UI.md
