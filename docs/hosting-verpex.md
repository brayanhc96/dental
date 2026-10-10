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

## Backups MySQL (obligatorio con datos reales)

- **Frecuencia:** dump diario (cron en servidor o backup automático de cPanel si Verpex lo ofrece).
- **Retención:** mínimo 30 días; copia off-site (otro disco, S3, NAS) semanal.
- **Restore:** probar restauración en BD vacía **al menos una vez al mes** (documentar minutos y pasos).
- **Script de referencia:** [`scripts/backup-mysql.example.sh`](../scripts/backup-mysql.example.sh) (ajustar usuario, ruta, nunca commitear contraseñas).
- **Qué incluir:** solo BD de la app; `storage/` por separado si hay adjuntos de pacientes (`patient_files`).

### Carril de backup (F1-SEC-03)

| Qué | Script | Salida | Retención |
|-----|--------|--------|-----------|
| BD MySQL | `scripts/backup-mysql.example.sh` | `clinica_dental-<fecha>.sql.gz` (`--single-transaction`, `--routines`, `--triggers`, `--no-tablespaces`) | 30 días |
| Adjuntos `storage/app/private` | `scripts/backup-files.example.sh` | `files-private-<fecha>.tar.gz` | 30 días |

- Destino por defecto fuera del webroot y del repo: `$HOME/backups/dentiflow/{db,files}`; cambiar con `BACKUP_DIR`.
- **Credenciales:** nunca en el repo ni en el script. Usar `MYSQL_DEFAULTS_FILE` (`.cnf` con `[client] user=` / `password=`, permisos 600) o `MYSQL_PWD` solo en el entorno del cron.
- Cron cPanel sugerido (02:30 diario): `30 2 * * * /home/USER/bin/backup-mysql.sh >> /home/USER/logs/backup-mysql.log 2>&1` y la misma línea para `backup-files.sh`.
- Copia **off-site** semanal (NAS, S3 u otro disco): pendiente humano.

### Restore paso a paso

1. **Crear BD vacía** (cPanel o consola): `CREATE DATABASE clinica_dental_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`. En producción, restaurar primero en una BD nueva y solo después cambiar `DB_DATABASE`.
2. **Importar el dump:** `gunzip -c clinica_dental-<fecha>.sql.gz | mysql -h <host> -u <usuario> -p clinica_dental_restore`.
3. **Adjuntos:** desde la raíz de la app, `tar -xzf files-private-<fecha>.tar.gz -C storage/app` (recrea `storage/app/private`). Verificar permisos de lectura para el usuario PHP.
4. **Migraciones:** si el backup es anterior al último deploy, `php artisan migrate --force` (no ejecutar si el dump ya está al día; revisar `php artisan migrate:status`).
5. **Apuntar la app:** `DB_DATABASE=clinica_dental_restore` en `.env` (o la BD que corresponda), luego `php artisan config:clear`.
6. **Verificación mínima (obligatoria):**
   - Conteos de `users`, `patients`, `appointments` iguales al origen (o al momento del backup).
   - Login con un usuario real (la contraseña del admin demo no aplica en producción).
   - Abrir la ficha de un paciente y comprobar que el adjunto existe en `storage/app/private`.
   - Anotar tiempo total y resultado en `docs/ia/CURSOR.md` o bitácora de operaciones.

Si un paso falla: no marcar el restore como hecho, registrar el error y el siguiente paso en `docs/operaciones/RESPUESTA-INCIDENTES.md`.

### Evidencia de prueba local (2026-10-10)

- Backup real de la BD de desarrollo `clinica_dental` con `scripts/backup-mysql.example.sh` (Git Bash, `MYSQLDUMP_BIN` apuntando a `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe`) → 20 KB. Adjuntos con `backup-files.example.sh` → 1 KB (solo `.gitignore`, sin archivos de pacientes todavía).
- Restore en BD `clinica_dental_restore_test`: 42 tablas en ambas; `users` 3=3, `patients` 1=1, `appointments` 1=1; conteos de filas de todas las tablas iguales; 481 columnas con mismo tipo, nulabilidad y collation.
- La app arranca contra esa BD (`DB_DATABASE` sobrescrito) y responde 200 en `/login` y `/up`; el usuario admin demo existe y su contraseña verifica.
- Límite de la prueba: no es un restore en Verpex; falta repetirlo en servidor real y con copia off-site.

## Monitoreo mínimo

| Señal | Cómo |
|-------|------|
| App viva | HTTP GET `https://tu-dominio/up` cada 1–5 min (UptimeRobot, Better Stack, Cloudflare Health Checks) |
| Errores 5xx | Logs Laravel + alerta si > N en 15 min |
| Disco / BD | Alertas cPanel o script; MySQL no al 95% |
| Cola atascada | Si usas `QUEUE_CONNECTION=database`, revisar `jobs` / `failed_jobs` |

No hace falta APM caro en MVP; sí hace falta **saber cuando cae** antes que el consultorio.

## Deploy seguro (resumen)

Ver checklist completo en [`docs/coordinacion/SEGURIDAD-SAAS-ROADMAP.md`](coordinacion/SEGURIDAD-SAAS-ROADMAP.md).

```bash
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan security:production-smoke
```

Incidentes: [`docs/operaciones/RESPUESTA-INCIDENTES.md`](operaciones/RESPUESTA-INCIDENTES.md).
