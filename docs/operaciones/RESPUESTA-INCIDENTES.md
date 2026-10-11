# Respuesta a incidentes de seguridad (borrador operativo)

Versión 1 — consultorio / SaaS dental Perú. Completar **contactos** y **proveedores** antes del primer paciente real en producción.

## Clasificación

| Nivel | Ejemplo | Objetivo de tiempo |
|-------|---------|-------------------|
| **P1** | Filtración de HC, acceso no autorizado a otra clínica, ransomware, BD caída sin backup reciente | Contención &lt; 1 h; aviso interno inmediato |
| **P2** | Cuenta staff comprometida, caída prolongada sin pérdida de datos, intento masivo de login | Contención &lt; 4 h |
| **P3** | Phishing a un usuario, alerta Cloudflare, dependencia con CVE medio | Resolver en días hábiles |

## Roles (rellenar)

| Rol | Nombre | Contacto |
|-----|--------|----------|
| Responsable técnico | _pendiente_ | |
| Responsable clínica / DPO | _pendiente_ | |
| Hosting (Verpex) | soporte ticket | |
| DNS / WAF (Cloudflare) | cuenta del proyecto | |

## Pasos P1 (orden)

1. **Contener:** modo mantenimiento si hace falta (`php artisan down`); bloquear IP en Cloudflare; no borrar logs.
2. **Cuentas:** revocar sesiones (`UserSessions` / cerrar sesión masivo admin); rotar contraseñas admin; revocar PCs de confianza (`TrustedDevices::revokeAllForClinic`).
3. **Datos:** identificar alcance (qué clínicas, qué tablas, rango de fechas en `audit_logs`).
4. **Preservar:** exportar `audit_logs` relevantes; snapshot BD si aún es seguro; copiar logs del servidor.
5. **Recuperar:** restore desde backup **probado** (ver `docs/hosting-verpex.md`); migraciones si aplica.
6. **Comunicar:** titular del tratamiento (clínica) según Ley 29733; pacientes si hubo acceso a datos personales/sensibles (criterio legal).
7. **Post-mortem:** causa raíz, acciones en `docs/coordinacion/TAREAS.md`, actualizar este doc.

## Pasos P2 (resumen)

- Forzar cambio de contraseña del usuario afectado; revisar `audit_logs` (`auth.login_failed`, `auth.login`).
- Revisar permisos Spatie del usuario; desactivar si hay duda (`is_active=false`).
- Parche o deploy de fix; `php artisan security:production-smoke` tras deploy.

## Evidencia útil en este proyecto

- Tabla `audit_logs` (`action`, `user_id`, `clinic_id`, `ip`, `created_at`).
- Logs Laravel (`storage/logs/`), nivel `warning`+ en prod.
- Cloudflare: tráfico, WAF, rate limit en `/login` y rutas API futuras.

## No hacer en caliente

- `git reset --hard` en producción sin backup.
- Borrar filas de auditoría para “limpiar”.
- Desactivar CSP o `APP_DEBUG=true` en prod para “ver qué pasa” (usar logs).

## Revisión

Revisar este documento **cada 6 meses** o tras un incidente P1/P2.
