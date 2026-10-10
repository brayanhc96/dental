# Hosting Verpex — rendimiento (MySQL, Redis, Cloudflare)

Guía operativa para producción. El código debe asumir **MySQL** como BD principal (ya en stack).

## ¿Cabe en 2 GB?

Sí, para un MVP multi-clínica con tráfico moderado, si:

- MySQL y PHP no compiten por la misma RAM sin límites (ajustar PHP-FPM `pm.max_children`).
- No se activan Octane, Horizon ni múltiples workers sin medir memoria.
- Listados van paginados; reportes pesados en cola o exportación asíncrona (Fase 2+).

## Redis vs Memcached

| Uso en Laravel | Recomendación |
|----------------|---------------|
| `CACHE_DRIVER` | **Redis** |
| `SESSION_DRIVER` | **Redis** (o `database` si Redis falla; más carga en MySQL) |
| `QUEUE_CONNECTION` | `database` por defecto; **redis** solo con worker estable |
| Memcached | **No duplicar** el mismo rol que Redis; confunde operación |

Un solo cliente de caché en producción: **Redis**.

## MySQL

- Motor InnoDB; `utf8mb4_unicode_ci`.
- Índices en `clinic_id`, FKs y columnas de filtro (documento, fecha cita, estado).
- Evitar `SELECT *` en exports; streams/chunks para Excel grandes (Fase 3).
- Conexiones: `DB_PERSISTENT=false` salvo que Verpex documente lo contrario.

## Laravel en deploy

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache   # si aplica
composer install --no-dev --optimize-autoloader
```

- `APP_DEBUG=false`, `LOG_LEVEL=warning` o `error` en prod.
- Livewire: sin cachear HTML de respuestas dinámicas en CDN.

## Cloudflare

- Proxy naranja (SSL) hacia Verpex.
- **Cache agresivo** solo en estáticos: `/build/*`, imágenes, fuentes, favicon.
- **Bypass cache** para rutas autenticadas (`/login`, `/livewire/*`, cookies de sesión).
- Brotli y HTTP/2/3 activos; no cachear HTML personalizado por clínica/usuario.
- Rate limiting / WAF en login y APIs públicas (si las hay).

## PHP

- OPcache habilitado con `opcache.validate_timestamps=0` en prod tras deploy controlado.
- Límites razonables: `memory_limit` 256M por request suele bastar; subir solo si PDF grandes.
- `max_execution_time` acorde a exports en cola, no en request web.

## Lo que no priorizar en MVP

- Octane (más RAM y complejidad).
- Replicación MySQL.
- Cachear fragmentos de historia clínica en Redis (datos sensibles; invalidación difícil).

## Checklist al cerrar F1-01 (bootstrap)

- `.env.example` con drivers documentados (`mysql`, `redis`).
- README con comandos de optimize y nota Cloudflare.
- Health check ligero (`/up` Laravel 11+) sin exponer datos.
