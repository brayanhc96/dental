# Base de datos local — no tocar sin leer esto

**Síntoma habitual:** no puedes iniciar sesión; el mensaje es «credenciales incorrectas» aunque uses `admin@consultorio.test` / `password`.

**Causa real (no es que «cambió la contraseña» sola):** las migraciones crean la clínica demo (`clinics` id 1) pero **no crean usuarios**. Si solo corriste `php artisan migrate` (o `composer setup` sin el paso de admin), la tabla `users` queda **vacía** y ningún login funciona.

Histórico: el seeder del admin pasaba `clinic_id` por `firstOrCreate` pero ese campo no es `fillable` en `User`, así que el insert fallaba en silencio si nadie revisaba la consola y `users` seguía en 0. Corregido en `RolesAndPermissionsSeeder` con `forceFill`.

---

## Qué hace el proyecto automáticamente (solo `APP_ENV=local`)

Tras **cualquier** `php artisan migrate` o `migrate:fresh`, si `users` está vacía, se ejecuta de forma idempotente `RolesAndPermissionsSeeder` (roles, permisos y admin demo). **No** borra usuarios existentes.

En **testing**, **staging** o **producción** esto **no** corre. Ahí el admin se crea con el proceso de despliegue o seed explícito del equipo.

---

## Recuperación en 1 comando (local)

```bash
php artisan clinic:ensure-demo-admin
```

Credenciales demo: `admin@consultorio.test` / `password` (solo desarrollo).

Comprobar:

```bash
php artisan tinker --execute="echo App\Models\User::withoutGlobalScopes()->count();"
```

Debe ser ≥ 1.

---

## Comandos peligrosos — usar solo si sabes qué pierdes

| Comando | Riesgo |
|---------|--------|
| `php artisan migrate:fresh` | **Borra todas las tablas y datos.** En local, al terminar se vuelve a crear el admin demo si `users` quedó vacía. Datos de pacientes/citas/etc. se pierden. |
| `php artisan migrate:fresh --seed` | Igual borrado + `DatabaseSeeder` (admin, permisos, MINSA, CIE-10, horarios, servicios). |
| `php artisan db:wipe` | Borra tablas sin recrearlas hasta el siguiente `migrate`. |
| Importar un `.sql` viejo sin filas en `users` | Mismo síntoma que migrate sin seed: clínica puede existir, usuarios no. |

**No ejecutes** `migrate:fresh` ni `db:wipe` en una base con datos reales del consultorio sin backup (`docs/hosting-verpex.md`, `scripts/backup-mysql.example.sh`).

---

## Bases distintas: desarrollo vs tests

| Uso | `DB_DATABASE` típico |
|-----|----------------------|
| App local (`php artisan serve`) | `clinica_dental` (tu `.env`) |
| `php artisan test` | `clinica_dental_test` (fijado en `phpunit.xml`) |

Si en `.env` pones la misma base que los tests, o al revés, verás datos que «desaparecen» o logins que no cuadran. **No cambies `DB_DATABASE` en `phpunit.xml`.**

---

## Seeders de demo (opcional, después del admin)

Orden recomendado: ver tabla en `README.md` § «Clínica dental: arranque local y seeders de demo».

El admin **no** se restaura al re-ejecutar el seeder si el email ya existe (`firstOrCreate` no cambia la contraseña). Para resetear la clave del admin demo hay que hacerlo desde Equipo o con `clinic:ensure-demo-admin` solo si borraste el usuario.

---

## Para agentes (Cursor / Claude)

- **No** quitar el listener `MigrationsEnded` → `EnsureDemoAdmin::runIfNeeded()` sin ADR y aviso al humano.
- **No** meter el admin demo en migraciones SQL de producción.
- Si el humano reporta login roto: primero `users` count en la BD del `.env`, luego `clinic:ensure-demo-admin` en local.

Última revisión: 2026-10-12 — incidente recurrente «migrate sin seed».
