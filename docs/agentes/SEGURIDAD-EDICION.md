# Seguridad de edición (obligatorio para todos los agentes)

> Prioridad máxima. Si el usuario **no pidió** borrar, refactorizar “de limpieza” o “simplificar docs”, **no lo hagas**.

## Prohibido sin permiso explícito del humano

- Eliminar archivos o carpetas (incluido “duplicados”, backups, PDFs en `normativa/`) sin permiso explícito.
- Eliminar secciones enteras de markdown, comentarios largos, código “muerto” o tests.
- Reemplazar un documento por una versión más corta que **omita** requisitos, reglas o historial.
- “Consolidar” varios MD en uno si eso implica **perder** párrafos no repetidos en el destino.
- Ejecutar comandos destructivos en git (`reset --hard`, `clean -fd`, `push --force`, borrar ramas remotas).

## Rutas protegidas (solo añadir o editar con criterio; no borrar)

- `AGENTS.md`, `CLAUDE.md`, `docs/agentes/**`
- `.cursor/rules/**`
- `docs/coordinacion/**` (no borrar filas de `TAREAS.md`; cambiar estado sí)
- `docs/especificacion-funcional.md`, `mejoras.md`, `roles-permisos.md`, `reportes.md` (cuando existan)
- `docs/normativa/**` (PDFs y referencias legales)

## Cómo editar bien

1. **Cambios mínimos** al objetivo de la tarea; no tocar módulos ajenos.
2. **Docs y reglas:** preferir **añadir** (apéndice, nueva sección, ADR en `DECISIONES.md`) antes que recortar.
3. Si crees que algo sobra: anótalo en `TAREAS.md` o pregunta; **no elimines** hasta que el humano confirme.
4. Refactors de renombrado: mantener contenido equivalente; listar archivos afectados en la nota de tarea.
5. Código: no quitar validaciones, policies, auditoría ni cifrado “para simplificar”.

## Al cerrar sesión

- Resumir qué archivos se **tocaron**; confirmar que **no** hubo borrados no solicitados.
- Si hubo que deprecar algo, dejar comentario o ADR; no borrar la referencia normativa.
