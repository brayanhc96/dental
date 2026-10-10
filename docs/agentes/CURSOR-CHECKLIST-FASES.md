# Cursor — Checklist por fase

> Al cerrar cada fila del kanban (`docs/coordinacion/TAREAS.md`).
> Automatizado **y** navegador. Sin marcar `revisión` si falla un ítem obligatorio.
> Claude (Opus) usa la misma barra al retomar: leer este archivo + última entrada de `docs/ia/CURSOR.md` antes de rehacer M0.

## Antes de tocar código

- [ ] Rama correcta. M0 vive en `feat/claude-base` hasta el merge humano a `main`.
- [ ] Una sola tarea `en curso`. No tocar el módulo del otro agente.
- [ ] Leer última entrada de `docs/ia/CLAUDE-LOG.md` y el handoff en `docs/ia/CURSOR.md`.

## Puerta técnica

```bash
vendor/bin/pint
php artisan test
vendor/bin/phpstan analyse   # cuando exista phpstan.neon
npm run build                 # si cambiaste resources/js o css
```

## Puerta navegador — F1-01 / M0

`php artisan serve` + `npm run dev` (o `npm run build`).

### Auth

- [ ] `/login` — «Ingresa a tu consultorio», botón «Ingresar», sin «Sign in».
- [ ] Login válido → `/inicio`. Login inválido → mensajes en español bajo el campo.
- [ ] «¿Olvidaste tu contraseña?» abre el flujo.
- [ ] Logout desde la barra → vuelve a invitado.

### Shell

- [ ] `/inicio` — rail 60 px desde 900 px; barra inferior por debajo; sin scroll horizontal a ~390 px.
- [ ] Ítems sin ruta = «próximamente», sin 404.
- [ ] Tema claro/oscuro en el rail.

### UI kit (solo `APP_ENV=local`)

- [ ] `/_componentes` — enviar vacío: resumen + error bajo cada campo.
- [ ] Foco al primer `[aria-invalid=true]` **después** de enviar (no en blur).
- [ ] Regla de negocio → error en el campo indicado.
- [ ] Aviso toast en español; sin modal HTML de Livewire.

## Al cerrar

- [ ] Kanban → `revisión` + cómo probar.
- [ ] Append en `docs/ia/CURSOR.md` (Cursor) o `docs/ia/CLAUDE-LOG.md` (Claude) + línea en `docs/ia/TAREAS.md`.
- [ ] Commit solo si el humano lo pidió.

## Qué no rehacer en M0 (ya en el commit de bootstrap)

Laravel 12 + Breeze Livewire, Pest, tokens Tailwind, `app/Support` (Clock/Money/AmountInWords), `DomainRuleException`, API JSON en español, componentes de formulario, layout rail, `/_componentes`, `resources/js/app.js` (toast + foco). Zip DentalPin fuera de git.

## Qué sigue

- Puerta navegador de este checklist (login, rail, `/_componentes`, foco). El workflow ya está en `.github/workflows/ci.yml`; se confirma verde al primer push.
- Paquetes del Prompt 0 aún no instalados: `spatie/laravel-permission`, `propaganistas/laravel-phone`, `spatie/laravel-pdf`. Sail no: el entorno local es Laragon (ADR).
- Migraciones de `MODELO-DATOS.md` y seeder `catalogo_minsa` — Claude el lunes (Cursor no abre esquema).
- Prompt 1 (roles, PIN, auditoría) después de cerrar F1-01.
