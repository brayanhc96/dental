# BRIEF R1 - Revision de budget (Claude)
Rama feat/port-budget, commit 6928d0f (diff contra 19b6bc4). Revisa SOLO ese diff.
- Busca fallos: clinic_id/tenancy, permisos de QuotePolicy, versiones del presupuesto, firma/aceptacion del paciente, dinero en decimal, migracion, N+1, validaciones, tests.
- Corrige solo lo que este mal, con cambios minimos. No toques odontograma MINSA, colores/diseno ni roles.
- Corre solo tests/Feature de budget (budgetTest, budgettateTest) y pint en archivos tocados.
- Anota hallazgos y arreglos en docs/ia/CLAUDE-LOG.md.
- Commit "fix(budget): revision Claude" en feat/port-budget si cambiaste algo. Sin push ni merge.

