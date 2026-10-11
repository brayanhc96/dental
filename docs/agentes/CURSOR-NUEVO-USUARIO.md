# Cursor — nuevo usuario de Windows / nueva cuenta

Guía para cuando cambies de cuenta Cursor (límite de uso) o de perfil Windows, pero sigas en **este mismo repo** (Synology, git clone, etc.).

El agente debe leer este archivo si el humano dice «nuevo usuario», «nueva cuenta Cursor» o «reinstala el stack».

---

## Qué ya viaja con el repo (no reinstalar)

| Recurso | Ubicación |
|---------|-----------|
| Reglas del proyecto | [`.cursor/rules/`](../..) — caveman full, agent-skills, stack-liviano, colaboración, modelo routing, etc. |
| Índice y política | [`AGENTS.md`](../../AGENTS.md), [`CLAUDE.md`](../../CLAUDE.md) |
| Estado vivo y kanban | [`INICIO-SESION.md`](INICIO-SESION.md), [`docs/coordinacion/TAREAS.md`](../coordinacion/TAREAS.md) |
| Bitácoras | [`docs/ia/CURSOR.md`](../ia/CURSOR.md), [`docs/ia/CLAUDE-LOG.md`](../ia/CLAUDE-LOG.md) |
| Producto y datos | [`COMPARTIDO.md`](COMPARTIDO.md), matriz, `MODELO-DATOS.md`, `DECISIONES.md` |

Abrir la carpeta del proyecto en Cursor basta para que **las reglas de `.cursor/rules/`** se apliquen en este repo.

---

## Qué NO viaja (solo perfil Windows anterior)

Viven bajo `%USERPROFILE%` del usuario viejo. En cuenta/perfil nuevo hay que volver a crearlos:

| Pieza | Ruta habitual (Windows) |
|-------|-------------------------|
| Hooks Ponytail | `%USERPROFILE%\.cursor\hooks.json` |
| Ponytail (repo + hooks) | `%USERPROFILE%\.cursor\tools\ponytail\` |
| Agent Skills (workflows) | `%USERPROFILE%\.cursor\tools\agent-skills\` |
| Reglas globales (todos los proyectos) | `%USERPROFILE%\.cursor\rules\` |
| Skills UX / Caveman / Graphify | `%USERPROFILE%\.agents\skills\` y `%USERPROFILE%\.claude\skills\` |
| Agent Store (Cloud Agents) | `%LOCALAPPDATA%\Cursor\AgentStores\...\files\skills\` |

Sin hooks, Ponytail no se auto-inyecta al abrir chat; **las reglas del repo siguen valiendo** para Clínica dental.

---

## Checklist humano (orden sugerido)

1. Instalar **Cursor** e iniciar sesión con la **cuenta nueva**.
2. Abrir este repo (misma ruta Synology o `git clone`).
3. Tener **Node.js** en PATH (hooks Ponytail lo usan).
4. En un chat Agent, pegar el bloque **«Prompt para el agente»** más abajo y dejar que ejecute instalación.
5. Cerrar y abrir Cursor (o chat nuevo) y comprobar que Ponytail responde en hook (opcional: pedir `/ponytail-help`).
6. Seguir trabajo normal: leer [`INICIO-SESION.md`](INICIO-SESION.md) + fila `en curso` en `TAREAS.md`.

---

## Prompt para el agente (copiar en chat nuevo)

```text
ESTE CHAT SOLO: onboarding Cursor en perfil Windows nuevo para el repo Clínica dental.

1. Lee docs/agentes/CURSOR-NUEVO-USUARIO.md y ejecútalo.
2. Instala si faltan: Ponytail, agent-skills (addyosmani), caveman full global, ui-ux-pro-max en .agents/.claude y Agent Store del usuario actual.
3. Crea o actualiza %USERPROFILE%\.cursor\hooks.json con los hooks de Ponytail (ver INSTALL.md del repo ponytail clonado en tools).
4. Copia las reglas globales desde .cursor/rules/ de ESTE proyecto a %USERPROFILE%\.cursor\rules\ si no existen o están viejas.
5. Pon defaultMode full en %APPDATA%\ponytail\config.json.
6. No toques código Laravel ni migraciones. Al cerrar, resume qué quedó instalado y qué comando usar para verificar hooks.
```

---

## Instalación técnica (referencia para el agente)

### 1. Ponytail

```powershell
$tools = "$env:USERPROFILE\.cursor\tools"
New-Item -ItemType Directory -Force -Path $tools | Out-Null
if (-not (Test-Path "$tools\ponytail\.git")) {
  git clone https://github.com/DietrichGebert/ponytail.git "$tools\ponytail"
} else {
  Set-Location "$tools\ponytail"; git pull --ff-only; Set-Location -
}
```

Registrar en `%USERPROFILE%\.cursor\hooks.json` (mínimo):

- `sessionStart`: `node "%USERPROFILE%\.cursor\tools\ponytail\hooks\ponytail-activate.js"`
- `beforeSubmitPrompt`: `node "%USERPROFILE%\.cursor\tools\ponytail\hooks\ponytail-mode-tracker.js"`

Rutas en JSON con barras `/` o escapadas; timeout ~5 s. Documentación: `ponytail/INSTALL.md` tras el clone.

Config modo por defecto:

```powershell
$configDir = "$env:APPDATA\ponytail"
New-Item -ItemType Directory -Force -Path $configDir | Out-Null
@{ defaultMode = "full" } | ConvertTo-Json | Set-Content "$configDir\config.json" -Encoding utf8
```

Verificación:

```powershell
node "$env:USERPROFILE\.cursor\tools\ponytail\hooks\ponytail-activate.js"
```

Debe imprimir `PONYTAIL MODE ACTIVE` y nivel `full`.

### 2. Agent Skills (workflows /spec /plan /build …)

```powershell
$skillsRoot = "$env:USERPROFILE\.cursor\tools\agent-skills"
if (-not (Test-Path "$skillsRoot\.git")) {
  git clone https://github.com/addyosmani/agent-skills.git $skillsRoot
} else {
  Set-Location $skillsRoot; git pull --ff-only; Set-Location -
}
```

Skills bajo `%USERPROFILE%\.cursor\tools\agent-skills\skills\`.

### 2b. RTK (ahorro tokens en salida bash)

```powershell
winget install rtk-ai.rtk --accept-package-agreements --accept-source-agreements
rtk init --global --agent cursor --auto-patch
```

Cierra y reabre Cursor si el hook no aparece en `%USERPROFILE%\.cursor\hooks.json` (`preToolUse` → `rtk hook cursor`, matcher `Shell`). Verificación: `rtk --version`, luego en Agent `git status` (salida compacta). Docs: [RTK README_es](https://github.com/rtk-ai/rtk/blob/develop/README_es.md).

### 2c. Graphify (grafo del repo)

CLI: `pip install graphifyy` o el `graphify.exe` ya en PATH del perfil. En la raíz del proyecto:

```powershell
graphify install --platform cursor
graphify update . --no-cluster
```

Regla del repo: `.cursor/rules/graphify.mdc` (`graphify-out/` en `.gitignore`). Skill: `%USERPROFILE%\.agents\skills\graphify\`.

### 3. Caveman full (todos los chats)

En **este repo** ya está [`.cursor/rules/caveman-full.mdc`](../../.cursor/rules/caveman-full.mdc).

Para **todos los proyectos** en el perfil nuevo, copiar el mismo archivo a:

`%USERPROFILE%\.cursor\rules\caveman-full.mdc`

(`alwaysApply: true` en el frontmatter.)

### 4. ui-ux-pro-max y reglas globales

- Skill: instalar o clonar donde el humano ya la tenga (p. ej. marketplace/skills de Cursor, o copiar carpeta `ui-ux-pro-max` con `SKILL.md` a `%USERPROFILE%\.agents\skills\` y `%USERPROFILE%\.claude\skills\`).
- Copiar desde **este repo** a `%USERPROFILE%\.cursor\rules\` (si faltan): `skills-global.mdc`, `stack-liviano.mdc`, `ui-ux-stack.mdc`, `agent-skills.mdc`, `model-routing.mdc`, `graphify.mdc`, `rtk.mdc`, `caveman-ultra.mdc` (o `caveman-full.mdc` legacy).
- Opcional Cloud Agents: copiar `ui-ux-pro-max` al Agent Store del usuario (`Sync Skills for Cloud Agents` en Cursor).

### 5. Arranque de trabajo en el repo

No sustituye la instalación anterior; es el ritual diario:

1. [`INICIO-SESION.md`](INICIO-SESION.md) — sección **Estado vivo**
2. [`docs/coordinacion/TAREAS.md`](../coordinacion/TAREAS.md) — fila `en curso`
3. Últimas entradas de [`docs/ia/CURSOR.md`](../ia/CURSOR.md)

Frase corta opcional al abrir chat:

```text
Lee docs/agentes/INICIO-SESION.md (Estado vivo) y la fila en curso en docs/coordinacion/TAREAS.md; luego continúa donde quedó el kanban.
```

---

## Apagados rápidos

| Quieres | Dices |
|---------|--------|
| Sin caveman en prosa | «stop caveman» / «modo normal» |
| Ponytail otro nivel | `/ponytail lite` \| `ultra` |
| Desactivar Ponytail auto | `defaultMode: "off"` en `%APPDATA%\ponytail\config.json` |

---

## Mantenimiento

- Actualizar Ponytail y agent-skills: `git pull --ff-only` en cada carpeta bajo `.cursor\tools\`.
- Si cambias reglas en `.cursor/rules/` del repo, vuelve a copiar a `%USERPROFILE%\.cursor\rules\` en el perfil que uses, o deja que el hook `bootstrap-new-project.js` sincronice al abrir proyectos (si lo tienes configurado en hooks).

*Última revisión del contenido: 2026-10-10 — stack Brayan: Ponytail full, Agent Skills, RTK, Graphify, Caveman ultra, ui-ux-pro-max.*
