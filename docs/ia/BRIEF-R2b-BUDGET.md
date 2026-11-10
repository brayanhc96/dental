# BRIEF R2b - Dejar budget en verde
Rama feat/port-budget. Tu revision anterior (cambios sin commitear en QuotePolicy, QuoteService y QuoteServiceTest) dejo 6 tests fallando en tests/Feature/Budget (BudgetPageTest "enviar, nueva version y firma" MethodNotFoundException; QuoteServiceTest: nueva version copia items, firma guarda hash y accepted_via, aprobado no se versiona (accepted_via null), solo la ultima version, enviado caducado).
1) Corre vendor/bin/pest tests/Feature/Budget, encuentra la causa y arreglala con cambios minimos. Mantén las correcciones validas de tu revision.
2) No toques MINSA, odontograma, colores/diseno ni roles.
3) Cuando todo pase en verde: pint en los archivos tocados, git add solo app/, tests/, database/ y docs/ia/CLAUDE-LOG.md y docs/ia/TAREAS.md, y commit "fix(budget): revision Claude". Sin push ni merge.
4) Anota en docs/ia/CLAUDE-LOG.md la causa y el arreglo.
