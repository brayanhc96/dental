# Rendimiento local y producción

Mediciones en worktree `clinica_seedperf`, PHP 8.4 (Laragon), MySQL, Pest con `DB::listen` (`tests/Feature/Performance/HttpQueryBudgetTest.php`).

## Antes (2026-11-10)

| Síntoma | Causa |
|---------|--------|
| `migrate:fresh --seed` fallaba (`patients.view` no existe) | `DatabaseSeeder` usaba `WithoutModelEvents`; Spatie dejaba el `PermissionRegistrar` con colección vacía tras `forgetCachedPermissions` + `findOrCreate` |
| Navegación lenta con rol admin | `RecallSequence::dueCount()` en cada request (hasta 300 pacientes + contact_logs); contador de solicitudes sin chequear permiso |
| `.env` con `SESSION_DRIVER=database` y `CACHE_STORE=database` | Dos tablas extra por request en local |
| Sin techo de consultas en rutas críticas | Sin tests de presupuesto SQL |

## Después (rama `feat/port-seeder-perf`)

| Cambio | Efecto |
|--------|--------|
| `RefreshesSpatiePermissionCache` + quitar `WithoutModelEvents` en `DatabaseSeeder` | Seed completo estable |
| Badge seguimiento: `Cache::remember` 45 s por `clinic_id` | Menos trabajo en layout en cada pantalla |
| Contador solicitudes solo si `appointments.view_*` | Evita query agenda en roles sin acceso |
| `RecallSequence::clinicMonths()` con `value()` | Una columna en lugar de modelo completo |
| `.env.example`: `SESSION_DRIVER=file`, `CACHE_STORE=file` en local | Menos round-trips MySQL |
| Tests presupuesto SQL | dashboard ≤ 35, pacientes ≤ 40, odontograma ≤ 55 (vacío, admin) |

No hay Laravel Debugbar ni Telescope en el proyecto; en local usar los tests de presupuesto y `LOG_LEVEL=warning` (ya en `.env.example`).

## Recomendaciones `php.ini` — Laragon (desarrollo)

```ini
opcache.enable=1
opcache.enable_cli=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1
opcache.revalidate_freq=2
realpath_cache_size=4096K
realpath_cache_ttl=600
```

`validate_timestamps=1` para ver cambios sin reiniciar Apache en cada edit.

## Recomendaciones `php.ini` — Verpex cPanel, PHP 8.4

(MultiPHP INI Editor o archivo de dominio según hosting.)

```ini
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
opcache.jit=tracing
opcache.jit_buffer_size=64M
```

Tras deploy: `php artisan config:cache`, `route:cache`, `view:cache`. En producción usar `CACHE_STORE=redis` o `database` y `SESSION_DRIVER=database` o `redis` si Redis está disponible (Cloudflare + MySQL en Verpex según `docs/hosting-verpex.md`).

MariaDB 10.6: revisar `slow_query_log` solo en diagnóstico; índices ya definidos en migraciones por `clinic_id`.

## Checklist humano local

1. Copiar recomendaciones session/cache de `.env.example` al `.env` personal.
2. `php artisan migrate:fresh --seed` contra `clinica_seedperf`.
3. `vendor\bin\pest tests/Feature/Performance/HttpQueryBudgetTest.php`
4. Si sigue lento: confirmar `APP_DEBUG=false` en local salvo depuración puntual.
