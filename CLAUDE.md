# Claude Code — Clínica dental (Perú)

## PROTEGER AVANCE (regla número 1, por encima de todo)

El código de esta carpeta es la **fuente de verdad**: incluye las mejoras de Cursor y Claude desde el 2026-11-10 (recalls, budget, etc.). Craft NO debe dañarlo. Tu trabajo es **replicar las funciones de DentalPin AÑADIENDO módulos nuevos**, nunca reemplazar ni retroceder lo que ya existe. Luego Brayan y Claude revisan e integran.

1. Solo AÑADE módulos y archivos nuevos (modelos, servicios, páginas, migraciones nuevas, tests nuevos).
2. Antes de editar cualquier archivo existente, guarda una copia en `docs/ia/backups-craft/<ruta-del-archivo>.bak-AAAAMMDD` y haz solo cambios mínimos y aditivos (una ruta, una entrada de menú, una línea en un service provider). Nunca reemplaces el contenido.
3. Nunca reescribas, refactorices, renombres, muevas ni borres archivos, migraciones o tests existentes. Nunca edites migraciones ya ejecutadas: crea migraciones nuevas.
4. Prohibido en la base de datos: `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `db:seed` sobre datos reales, `DROP`, `TRUNCATE` o cualquier comando destructivo. Solo `php artisan migrate` con migraciones nuevas. Para tests usa la base de pruebas configurada en `phpunit.xml`, nunca la base real.
5. No toques `.env`, `config/` (salvo registrar algo nuevo de forma aditiva), el odontograma MINSA NTS 188-2022, recalls, budget, layouts, vistas base, roles ni permisos existentes (solo AÑADIR permisos nuevos si el módulo los necesita).
6. Trabaja en la rama actual (`feat/port-budget`). No cambies de rama; no hagas commit, push, merge, stash, reset ni checkout.
7. Al terminar CADA módulo, en `docs/ia/CLAUDE-LOG.md` (solo append) lista: archivos NUEVOS y, aparte, archivos EXISTENTES tocados con qué línea o bloque añadiste, para que Brayan y Claude lo revisen.
8. Si algo exige cambiar o borrar trabajo existente, NO lo hagas: déjalo anotado en el log como propuesta.

Snapshot de seguridad previo a Craft: `D:\Backups\clinica-dental-snapshot-20261203-2338\` (código + .git).

## Retomar en Craft Anything (2026-12-03)

Sigue desde el estado actual, no desde cero.

- Rama: `feat/port-budget`.
- Mapa: `docs/MAPA-DENTALPIN.md`.
- Bitácora: `docs/ia/CLAUDE-LOG.md` (append al final). También `docs/ia/TAREAS.md`.
- Referencia (solo diseño, licencia BSL): zip `referencia/clinicareferencia.zip`, extraído en `referencia/clinicareferencia_extracted/dentalpin-main`. No copies su código ni sus textos. Para ver un módulo, mira solo `manifest` / `__init__.py` y nombres de archivos (`ls` / grep); nunca leas un archivo de referencia completo.

### Qué no rehacer

El 2026-11-10, después de que Craft se pausó, Cursor y Claude ya completaron **recalls** (estados, snooze, autoenlace a cita, estadísticas) y **budget** (versiones y firma en consultorio). No los rehagas.

### Objetivo

Replicar en este sistema Laravel las funciones del sistema de referencia que aún nos faltan, según el mapa. No inventes módulos ni pantallas que no estén en el mapa o en la referencia. No aplica en Perú (no portar): india_gst, razorpay, sdi_it, verifactu, nav_online, sistema_ts.

### Orden (un módulo a la vez)

1. **prescriptions** + **medication_catalog** (receta como entidad, catálogo dental y PDF).
2. **lab_orders** (órdenes de laboratorio por paciente).
3. **media** (galería de fotos/radiografías; ya hay adjuntos).
4. **notifications** (envío automático por eventos) + **recall_reminders**.
5. **reports** (completar facturación, presupuestos, agenda).
6. **patients_clinical** (alergias, medicación y contactos de emergencia normalizados).
7. **agenda**: exportar ICS y check-in por QR (el resto de agenda ya está).
8. **inventory** (+ **treatment_consumables**), luego **expenses**.
9. Resto de huecos del mapa, por prioridad (alta/media antes que baja): treasury, contacts, periodontogram, orthodontics, accounting_export, gdpr (Ley 29733 / ARCO), migration_import, catalogo de medicamentos ya cubierto arriba, etc.
10. PDF del odontograma MINSA: el mapa lo lista como extra ya presente en Laravel. Si falta conectarlo al flujo, conéctalo; no reescribas ni cambies el odontograma.

**billing** (SUNAT) no se prioriza hasta definir OSE/PSE.

Cada módulo: migraciones nuevas (nunca editar las ya ejecutadas) y tests Pest. Al terminar, anota en `docs/ia/CLAUDE-LOG.md` y una línea al final de `docs/ia/TAREAS.md`. Un paso a la vez y confirma al terminar cada uno.

### Prohibido

- No toques el odontograma según la norma MINSA NTS 188-2022 (rojo = mal estado o pendiente, azul = hecho, corona en un cuadrado, caries CE/CD), ni los colores, el diseño actual ni los roles (admin, odontólogo, recepción, asistente).
- No hagas commit, push ni merge; el humano lo revisa después.
- No borres funciones existentes ni rehagas el sistema.

### Cómo leer (evitar Autocompact)

- Usa grep / búsquedas y lee en trozos de **máximo 200 líneas**.
- Nunca leas enteros: `agent-session.jsonl`, `vendor/`, `node_modules/`, `public/build/`, el zip de referencia, ni dumps en `referencia/clinicareferencia_extracted/`.
- Respeta `.claudeignore`.

---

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
- Rama: `feat/claude-<modulo>`. En el retome actual la rama viva es `feat/port-budget`; no cambies de rama salvo que el módulo lo pida.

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

En sesiones de **Craft Anything** (retome 2026-12-03): no hagas `git add`, `git commit`, push ni merge.

En Claude Code / Cursor, cuando el humano lo pida:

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

## L�MITE DE CONTEXTO (obligatorio, 2026-12-03)
- Nunca leas archivos completos grandes. Usa Grep (rg) y Read con offset/limit de M�XIMO 200 l�neas.
- No leas: vendor, node_modules, storage/logs, storage/framework, public/build, graphify-out, referencia/ (zip y extra�do), docs/normativa (PDF), *.lock, craft.json, feed.json, build-activity.log, investigation.cany/evidence. Est�n bloqueados en .claude/settings.json.
- Este proyecto es el sistema dental Laravel. No toques ni listes el proyecto �clinica huancayo� (ni uses project_list/project_show de otros proyectos).
- Un m�dulo a la vez; al terminar cada m�dulo, corre solo los tests de ese m�dulo (`php artisan test --filter=...`) y anota 5 l�neas en docs/ia/CLAUDE-LOG.md.
- Si una salida de comando es larga, redir�gela a un archivo y lee solo el final (�ltimas 40 l�neas).

## Referencia DentalPin para replicar (2026-12-04)
El dueño pide replicar fielmente las funciones de DentalPin. SÍ puedes leer los archivos del módulo que toca en referencia/clinicareferencia_extracted/dentalpin-main/backend/app/modules/<modulo>/ (CLAUDE.md, models.py, service.py, router.py, schemas.py, frontend/pages/*.vue, i18n es.json) en trozos de máximo 200 líneas. Replica campos, reglas, filtros, totales, estados y pantallas; escribe código propio Laravel/Livewire (no pegues Python/Vue). Sigue prohibido leer el zip, node_modules o locks de la referencia. Esto prevalece sobre las líneas anteriores que bloqueaban referencia/.
