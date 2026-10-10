# Guía: chats con IA, handoff y cierre (humano)

> **Para ti (Brayan).** Cómo no perder trabajo entre chats de Cursor y Claude.  
> El estado del código vive en [`INICIO-SESION.md`](INICIO-SESION.md) (sección **Estado vivo**). Esta guía explica el **ritual** alrededor de ese archivo.

**Relacionado:** [`COLABORACION-IA.md`](../colaboracion/COLABORACION-IA.md) (bitácoras), [`TAREAS.md`](../coordinacion/TAREAS.md) (kanban), regla Cursor [`.cursor/rules/inicio-sesion.mdc`](../../.cursor/rules/inicio-sesion.mdc).

---

## Regla de oro

Al terminar un bloque de trabajo, el repo debe quedar en **uno** de estos tres estados — nunca “medio hecho sin decidir”:

| Estado | Cuándo | Comando / acción (el agente lo hace si lo pides) |
|--------|--------|---------------------------------------------------|
| **1. Commit** | Bloque listo o commiteable | `pint` + `php artisan test` (+ `phpstan` si tocó PHP serio) → commit en `feat/claude-base` → actualizar **Estado vivo** en `INICIO-SESION.md` → línea en `docs/ia/CURSOR.md` o `CLAUDE-LOG.md` |
| **2. Stash** | Pausa, no quieres commit aún | `git stash push -u -m "wip: …"` → anotar en **Estado vivo** que hay stash y qué contiene |
| **3. Descartar** | No quieres esos cambios | Solo si **tú** lo confirmas explícitamente en el chat |

Sin commit ni stash, el siguiente chat puede **duplicar o pisar** el mismo trabajo.

---

## Qué haces tú (mínimo)

No necesitas memorizar git. Solo **dos frases** copiables.

### 1) Al abrir un chat nuevo (modo Agent)

```text
Modo Agent. Lee docs/agentes/INICIO-SESION.md (Estado vivo) y obedece kanban.
Rama: feat/claude-base. ESTE CHAT SOLO: [una frase de qué quieres].
NO: [opcional — fuera de alcance].
```

Variante corta:

```text
Modo Agent. Lee docs/agentes/INICIO-SESION.md (Estado vivo).
ESTE CHAT SOLO: [una frase].
```

### 2) Al cerrar el chat o el bloque

**Opción recomendada (commit):**

```text
Cierra: pint, test, phpstan si aplica, actualiza Estado vivo en INICIO-SESION.md,
bitácora en docs/ia/CURSOR.md, commit en feat/claude-base (sin push).
```

**Si no quieres commit aún:**

```text
Cierra: git stash -u con mensaje wip, actualiza Estado vivo en INICIO-SESION.md.
```

**Push a remoto:** solo cuando tú lo pidas aparte (`push` no va en el cierre por defecto).

---

## Qué hace el agente “solo” (sin producto mágico)

Cursor **no** ejecuta nada al cerrar la ventana del chat. Lo automático es **comportamiento** vía reglas del repo:

| Momento | Comportamiento |
|---------|----------------|
| Arranque (tarea no trivial) | Lee `INICIO-SESION.md` (Estado vivo), fila `en curso` en kanban, últimas entradas de bitácora |
| Tú dices **“Cierra: …”** | Ejecuta lo que pediste: tests, docs, commit o stash |
| Commits | **Solo** si lo pides en el mensaje (regla del proyecto: no commit proactivo) |

Para que sea “casi automático”: **siempre** termina el chat con la frase de cierre. Una línea, cero git manual.

---

## Cursor vs Claude (quién hace qué)

| | **Cursor** (Composer / Grok) | **Claude** (Opus) |
|---|------------------------------|-------------------|
| Día a día | UI Livewire, bugs, terminal, tests | Odontograma, presupuesto, portal, migraciones difíciles |
| Rama habitual | `feat/cursor-<modulo>` o la acordada en kanban | `feat/claude-<modulo>` |
| Bitácora | `docs/ia/CURSOR.md` | `docs/ia/CLAUDE-LOG.md` |
| Una tarea | Solo una fila `en curso`; no tocar la del otro agente |

Detalle: [`REGLAS-COMPARTIDAS.md`](REGLAS-COMPARTIDAS.md).

---

## Archivos que importan (mapa rápido)

| Archivo | Para qué |
|---------|----------|
| [`INICIO-SESION.md`](INICIO-SESION.md) | **Estado vivo**: rama, último commit, qué no rehacer, siguiente bloque |
| [`GUIA-CHATS-Y-CIERRE.md`](GUIA-CHATS-Y-CIERRE.md) | Este ritual (abrir / cerrar chat) |
| [`docs/coordinacion/TAREAS.md`](../coordinacion/TAREAS.md) | Kanban: qué está `en curso` |
| [`docs/ia/CURSOR.md`](../ia/CURSOR.md) | Historial de sesiones Cursor |
| [`docs/ia/CLAUDE-LOG.md`](../ia/CLAUDE-LOG.md) | Historial Claude |
| [`CURSOR-CHECKLIST-FASES.md`](CURSOR-CHECKLIST-FASES.md) | Cierre de fase M0+: tests + navegador |

---

## Entorno local (recordatorio)

- Rama de trabajo habitual: **`feat/claude-base`**
- Tests MySQL: BD `clinica_dental_test` (`phpunit.xml`)
- Composer en Laragon: `C:\laragon\bin\composer\composer.bat` si `composer` no está en PATH
- Cierre PHP habitual: `vendor/bin/pint`, `php artisan test`, `vendor/bin/phpstan analyse`

### Git 2.31 en esta PC

Si `git commit` falla con `unknown option 'trailer'`, el agente puede usar `git write-tree` + `git commit-tree` + `git update-ref` (ver entradas recientes en `docs/ia/CURSOR.md`).

---

## Checklist mental (10 segundos)

1. ¿Abrí el chat con **INICIO-SESION** + **ESTE CHAT SOLO**?
2. ¿Al salir pedí **Cierra: …** con commit o stash?
3. ¿`git status` limpio o stash documentado en Estado vivo?

Si las tres son sí, el siguiente chat retoma sin sorpresas.

---

## Preguntas frecuentes

**¿Puedo olvidarme de la bitácora?**  
No conviene. Sin línea en `CURSOR.md` / `CLAUDE-LOG.md`, el contexto queda solo en el chat viejo.

**¿Commit en cada mensaje?**  
No. Un commit por **bloque** cerrado (módulo o sesión con sentido).

**¿WIP a medias?**  
Stash + nota en Estado vivo, o pide commit aunque sea `wip:` en el mensaje del commit.

**¿Dónde está la plantilla más actualizada?**  
También al final de la sección Estado vivo en [`INICIO-SESION.md`](INICIO-SESION.md); si divergen, prioriza actualizar **ambos** al cerrar un bloque.

---

*Creado: 2026-10-10. Solo adiciones; ampliar esta guía si cambia el flujo del equipo.*
