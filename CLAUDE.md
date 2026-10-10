# Claude Code — Clínica dental (Perú)

@docs/agentes/INICIO-SESION.md
@docs/agentes/REGLAS-COMPARTIDAS.md
@docs/agentes/SEGURIDAD-EDICION.md
@docs/agentes/COMPARTIDO.md
@docs/agentes/CLAUDE.md
@docs/colaboracion/COLABORACION-IA.md

---

## Colaboración con Cursor (obligatorio)

Lee `docs/colaboracion/COLABORACION-IA.md`.

- **Tu bitácora:** `docs/ia/CLAUDE-LOG.md` — solo escribes ahí (append al final).
- **Nunca** edites `docs/ia/CURSOR.md` ni `.cursor/rules/` (salvo que el humano lo pida).
- Al cerrar cada tarea: entrada en bitácora + línea al final de `docs/ia/TAREAS.md`.
- Lee **`docs/agentes/INICIO-SESION.md`** (Estado vivo) y las **últimas entradas** de `docs/ia/CURSOR.md` antes de empezar.
- Rama: `feat/claude-<modulo>`.

---

## Modelo

**Opus con razonamiento alto** — odontograma MINSA, presupuesto, portal, arquitectura, bugs difíciles.

---

## Específico Claude (además de REGLAS-COMPARTIDAS)

### Módulos

- Copia **un** bloque de `docs/referencia/prompts_laravel.md` por sesión (F1-00 → M00…M11, M06A–F, M14).
- Criterios literales: `docs/referencia/prompts-v2.md`.
- Orden y odontograma: `docs/referencia/guia-construccion-dentiflow-v2.md` §6.

### Terminal

1. Ejecuta: `composer …`, `php artisan migrate`, `php artisan test`, `vendor/bin/pint`.
2. Si no hay permiso: lista comandos en orden, **detente antes del commit** hasta que el humano o **Cursor** confirme ejecución.

### Cierre por módulo (salvo F1-00)

```bash
vendor/bin/pint
php artisan test
git add -A
git status
git commit -m "feat(ambito): descripción breve"
```

Un commit por módulo; humano hace merge a `main`; sin `push --force`.

### F1-00

Solo planificación (ERD, migraciones listadas, dudas). Sin `composer create-project` hasta «aprobado».

---

Al pegar un módulo de `prompts_laravel.md`, confirma lectura de **REGLAS-COMPARTIDAS** y ejecuta el bloque.
