# BRIEF F1 - Pasada Fable del odontograma (hito)
Worktree D:\dev\clinica-odontograma, rama feat/odontograma-100. Revisa el diff contra 19b6bc4 (ya revisado por Opus; ver docs/ia/CLAUDE-LOG.md).
- Busca solo puntos CRITICOS: seguridad (clinic_id, autorizacion, IDOR, XSS en Blade/Livewire, PDF), integridad de datos (transacciones, decimales, concurrencia), cumplimiento NTS 188-2022 MINSA, rendimiento grave (N+1) y que la UI se vea prolija y consistente.
- Arregla lo critico con cambios minimos. NO cambies la norma MINSA, el diseno/colores actuales ni los roles. No hagas refactors esteticos de codigo.
- Para los 3 pendientes que Opus dejo en la bitacora, propone la solucion pero no la apliques.
- Anota hallazgos y arreglos en docs/ia/CLAUDE-LOG.md (seccion "Fable F1").
- No corras composer. No hagas commit, push ni merge: deja los comandos de pint, tests y commit al final.
