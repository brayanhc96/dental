# Inicio de sesión (handoff vivo)

> **Cartel en la puerta** para cada chat nuevo (Cursor y Claude).  
> Mantén corto: solo estado actual. El detalle va en `docs/ia/CURSOR.md` / `docs/ia/CLAUDE-LOG.md`.

**Quién actualiza:** quien cierre un commit o un bloque commiteable debe refrescar la sección **Estado vivo** (y la fecha). No borres secciones fijas de este archivo.

---

## Lectura obligatoria al arrancar (tarea no trivial)

1. Esta sección **Estado vivo**
2. Fila `en curso` en [`docs/coordinacion/TAREAS.md`](../coordinacion/TAREAS.md)
3. Últimas **2–3** entradas de [`docs/ia/CURSOR.md`](../ia/CURSOR.md) (Cursor) o, si eres Claude, también esas entradas + tu [`docs/ia/CLAUDE-LOG.md`](../ia/CLAUDE-LOG.md)
4. Si tocas permisos o datos: [`docs/coordinacion/DECISIONES.md`](../coordinacion/DECISIONES.md)

Checklist de cierre de fase M0: [`CURSOR-CHECKLIST-FASES.md`](CURSOR-CHECKLIST-FASES.md).

Ritual abrir/cerrar chat (frases copiables, commit vs stash): [`GUIA-CHATS-Y-CIERRE.md`](GUIA-CHATS-Y-CIERRE.md).

Nueva cuenta Cursor o perfil Windows (reinstalar hooks/skills): [`CURSOR-NUEVO-USUARIO.md`](CURSOR-NUEVO-USUARIO.md).

---

## Estado vivo

| Campo | Valor |
|-------|--------|
| **Actualizado** | 2026-10-10 (America/Lima) |
| **Rama de trabajo** | `feat/claude-base` |
| **Último commit** | ver `git log -1` — feat(appointments): backend citas, solapes y estados |
| **Kanban en curso** | ninguna |
| **Kanban en revisión** | F1-01…F1-07 |

### Ya hecho (no rehacer)

- Laravel 12 + Breeze Livewire, login español, tokens UI, rail 60px, `/_componentes` (local)
- PHPStan 6, páginas error 403–500, CI en `.github/workflows/ci.yml` (sin push a remoto)
- `spatie/laravel-permission`: 4 roles, 36 permisos, `RolesAndPermissionsSeeder`, `Gate::before` admin
- Admin demo: `admin@consultorio.test` / `password`
- Columnas de `users` (perfil, PIN nullable, soft delete) y `audit_logs` con listeners `auth.login` / `auth.login_failed` / `auth.logout`. Sin `can_view_clinical` ni `clinic_id`. Hora en UTC.
- M1 usable: Equipo, auditoría (hora Lima), throttle 5/10 min, cambio obligatorio de contraseña, PIN solo en `trusted_devices`. 2FA no se hizo (el prompt lo deja opcional).
- F1-02: `clinics` (id 1) y `clinic_id` en usuarios, auditoría y PCs habilitadas. Scope por clínica del usuario logueado. Sin sedes.
- Catálogo odontograma: `minsa_findings` + `CatalogoMinsaSeeder` desde `database/data/minsa_hallazgos.json` (38 NTS + `extraccion_indicada`).
- F1-04 backend: rooms, clinic_hours, professional_schedules, schedule_exceptions, catálogo servicios/precios + seeders. COP en `users` (Equipo). Sin sedes. Sin pantallas Settings Livewire.
- F1-05 backend: `sequences`+`SequenceService`, `patients`/`medical_histories`/`patient_files`, Create/Archive/Unarchive, `PatientPolicy`. Sin MergePatients ni seed ubigeo.
- F1-06 UI: `/pacientes` listado, alta/edición y ficha. Búsqueda sin tilde y por celular. Anamnesis solo con `clinical.view`.
- F1-07 backend: `appointments` + `appointment_plan_items` (sin FK de plan), estados, solape servidor, horario/feriado Lima, `public_code`. Sin FullCalendar.
- Zip DentalPin fuera de git; no `laravel new` otra vez

### Siguiente bloque recomendado

1. **F1-08:** UI agenda FullCalendar + reprogramación y filtros
2. Revisión humana F1-01…07 antes de merge a `main`

### Entorno local

- MySQL Laragon; tests: BD `clinica_dental_test` (`phpunit.xml`)
- Composer: `C:\laragon\bin\composer\composer.bat` si `composer` no está en PATH
- Cierre PHP: `vendor/bin/pint`, `php artisan test`, `vendor/bin/phpstan analyse`
- Git 2.31 en esta PC: si `git commit` falla por `--trailer`, usar `commit-tree` + `update-ref` (ver bitácora Cursor)

### Plantilla para un chat nuevo (copiar y ajustar)

```text
Modo Agent. Lee docs/agentes/INICIO-SESION.md (Estado vivo) y obedece kanban.
Rama: feat/claude-base. ESTE CHAT SOLO: [una frase]. NO: [fuera de alcance].
Cierre: pint, test, phpstan, actualizar Estado vivo en INICIO-SESION.md, bitácora, commit (sin push).
```

---

## Reglas fijas (resumen)

- Una tarea `en curso` en kanban; no tocar la del otro agente sin acuerdo en `TAREAS.md`
- UI español Perú; código e identificadores en inglés
- No copiar código de `referencia/clinicareferencia.zip` (BSL)
- Historia clínica en recepción: permiso directo `clinical.view` (no columna `can_view_clinical`)
- Bitácoras: Cursor → `docs/ia/CURSOR.md`; Claude → `docs/ia/CLAUDE-LOG.md`; log corto → `docs/ia/TAREAS.md`
