# BRIEF R3 - Revision Opus del odontograma
Worktree D:\dev\clinica-odontograma, rama feat/odontograma-100 (commits 97703fd y 945a837 sobre 19b6bc4). No toques la otra carpeta del proyecto.
1) Revisa el diff contra 19b6bc4 (docs/ia/ODONTOGRAMA-PENDIENTES.md tiene el inventario). Busca fallos: simbolos y colores NTS 188 (completados en azul), estados por cara/pieza, historial, PDF, sync con plan/presupuesto, clinic_id, permisos, N+1, tests.
2) Corre vendor/bin/pest tests/Feature/Odontogram (hay 1 fallando): arreglalo. Corrige y mejora lo necesario para que quede completo y se vea prolijo, sin cambiar la norma MINSA, el diseno/colores actuales ni los roles.
3) composer.json ya fue revertido (estaba cargando tests/Pest.php en autoload y rompia artisan): incluyelo en el commit. NO corras composer. No subas phpunit.xml.
4) Pint en archivos tocados; anota hallazgos en docs/ia/CLAUDE-LOG.md.
5) Con todo en verde: git add de app/, resources/, tests/, database/, routes/, composer.json y docs/, y commit "fix(odontograma): revision Opus". Sin push ni merge.
