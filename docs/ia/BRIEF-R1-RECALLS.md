# BRIEF R1 - Revision de recalls (Claude)
Rama feat/port-recalls, commit 5a001df (diff contra 60ef6f8). Revisa SOLO ese diff.
- Busca fallos: clinic_id/tenancy, permisos recalls.view/manage, transiciones de estado, snooze, autoenlace a cita, job recalls:open-due en cola database, N+1, validaciones, tests.
- Corrige solo lo que este mal, con cambios minimos. No toques odontograma MINSA, colores/diseno ni roles.
- Corre solo tests/Feature de recalls (RecallsTest, RecallStateTest) y pint en archivos tocados.
- Anota hallazgos y arreglos en docs/ia/CLAUDE-LOG.md.
- Commit "fix(recalls): revision Claude" en feat/port-recalls si cambiaste algo. Sin push ni merge.
