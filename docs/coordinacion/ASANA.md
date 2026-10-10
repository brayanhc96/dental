# Asana — tablero Clínica dental (Fase 1)

Espejo operativo del kanban [`TAREAS.md`](TAREAS.md). **Fuente de verdad del repo:** siempre `docs/coordinacion/TAREAS.md`; Asana se actualiza al cerrar tareas o cuando el humano pida sincronía.

---

## 1. Conectar Asana en Cursor (una vez, ~1 min)

El agente **no puede** completar el login de Asana por ti (OAuth en tu navegador). Sin esto el MCP `plugin-asana-asana` queda en error y no hay crear/mover tareas desde el chat.

1. Abre **Cursor** → **Settings** (Ctrl+,) → **MCP** o **Plugins**.
2. Busca **Asana** → **Connect** / **Sign in**.
3. Acepta permisos en la ventana del navegador.
4. Vuelve al chat y escribe: **«Asana listo»** — el agente probará listar proyectos y, si responde, mantendrá el tablero al día.

Si `mcp_auth` hace timeout: desactiva y reactiva el plugin Asana; prueba sin VPN; reinicia Cursor.

**Windows (PowerShell nativo, sin WSL):** el plugin también exige variables de usuario del sistema (no solo `.bashrc`):

1. [My Apps](https://app.asana.com/0/my-apps) → app tipo **MCP** → redirect `cursor://anysphere.cursor-mcp/oauth/callback`
2. **Configuración de Windows** → Variables de entorno → **Usuario** → `ASANA_CLIENT_ID` y `ASANA_CLIENT_SECRET`
3. Cierra Cursor por completo (salir de la app) y ábrelo de nuevo
4. **Settings → Tools & MCP**: Asana en verde; **Features**: third-party plugins activo

Si el chat no lista herramientas Asana, abre **chat nuevo** tras el reinicio.

---

## 2. Importar Fase 1 ya (sin MCP)

Archivo listo: [`asana/import-fase-1.csv`](asana/import-fase-1.csv) (23 tareas F1-00 … F1-21).

1. En [Asana](https://app.asana.com): **Create** → **Project** → **Blank project**.
2. Nombre sugerido: **Clínica dental — Fase 1**.
3. Vista **Board**.
4. Crea columnas (secciones) con estos nombres **exactos** (como en el CSV):
   - `Hecho`
   - `Revisión`
   - `En curso`
   - `Pendiente`
   - `Bloqueado`
   - **Orden en tablero (recomendado, izquierda → derecha):** `Pendiente` → `Revisión` → `En curso` → `Bloqueado` → `Hecho`. El CSV solo usa los nombres; el orden es visual en Asana (arrastra secciones).
5. Menú del proyecto **⋯** → **Import** → **CSV**.
6. Sube `import-fase-1.csv`.
7. Mapea columnas: **Task Name** → nombre, **Section** → columna del tablero, **Tags** → etiquetas, **Description** → descripción.
8. Confirma importación.

Tras importar, opcional: fija el proyecto en favoritos y comparte contigo mismo si usas varios espacios de trabajo.

**Subtareas del sprint actual (F1-03):** importa además [`asana/import-f1-03-cierre.csv`](asana/import-f1-03-cierre.csv) en el mismo proyecto (columna **Parent task** enlaza con la tarjeta F1-03). Actualiza la descripción de F1-03 en `import-fase-1.csv` si reimportas el CSV principal.

---

## 3. Ritual de sincronía (humano + IA)

| Evento | Repo | Asana |
|--------|------|--------|
| Cierra tarea / cambia estado | Editar fila en `TAREAS.md` | Mover tarjeta a la sección equivalente |
| Bitácora | `docs/ia/CURSOR.md` o `CLAUDE-LOG.md` | Comentario en la tarea `ID-F1-xx` |
| Nueva fila en kanban | Añadir fila en `TAREAS.md` | Crear tarea o regenerar CSV (pedir al agente) |

Estados repo → sección Asana:

| Estado en TAREAS.md | Sección Asana |
|---------------------|---------------|
| `hecho` | Hecho |
| `revisión` | Revisión |
| `en curso` | En curso |
| `pendiente` | Pendiente |
| `bloqueado` | Bloqueado |

Etiquetas en CSV: `ID-F1-xx`, `Agente-Cursor` / `Agente-Claude` / `Agente-Humano`, `Fase-1`, `Modulo-*`.

---

## 4. Cuando el MCP funcione

Pedir en chat, por ejemplo:

- «Crea en Asana la tarea F1-22 si la añadimos al kanban»
- «Mueve F1-03 a Hecho y comenta el resumen de CURSOR.md»
- «¿Qué queda en Pendiente en Asana?»

Hasta entonces usa el CSV + ritual manual de la tabla anterior.

---

*Generado 2026-10-10. CSV derivado de `TAREAS.md` en el mismo commit.*
