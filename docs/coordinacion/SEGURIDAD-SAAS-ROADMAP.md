# Seguridad y compliance — SaaS multi-clínica (roadmap vivo)

> **No esperar al producto “100%”.** Plataforma y datos clínicos desde el **primer deploy con pacientes reales**; madurez comercial antes de escalar clientes.
>
> Hardening de aplicación (rama `feat/cursor-seguridad`): registro cerrado, tenant fail-closed, auth/PIN/cobros/HC, CSP base, colas con `clinic_id`. Este documento cubre **operaciones + fases siguientes**.

## Fase A — Plataforma (desde el primer deploy real)

| ID | Acción | Estado | Dónde / cómo |
|----|--------|--------|----------------|
| A1 | HTTPS + Cloudflare proxy; `APP_URL` con `https://` | Pendiente humano (prod) | `docs/hosting-verpex.md` § Cloudflare |
| A2 | `.env` producción: `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` | Plantilla en `.env.example`; validar en deploy | `php artisan security:production-smoke` |
| A3 | **Backups MySQL** diarios + retención 30 días; **restore probado** al menos mensual | Pendiente humano | `scripts/backup-mysql.example.sh`, `docs/hosting-verpex.md` § Backups |
| A4 | Cron `* * * * * php …/artisan schedule:run` | Pendiente humano (F1-00b) | cPanel Verpex |
| A5 | Monitoreo: uptime `/up`, alertas 5xx, disco y BD | Pendiente humano | `docs/hosting-verpex.md` § Monitoreo |
| A6 | **Respuesta a incidentes** (1 página, roles, contactos) | Documentado | `docs/operaciones/RESPUESTA-INCIDENTES.md` |
| A7 | `composer audit` en CI | Hecho | `.github/workflows/ci.yml` |
| A8 | Desplegar rama con hardening (`feat/cursor-seguridad` → merge cuando apruebes) | Pendiente humano | `docs/agentes/INICIO-SESION.md` |

### Checklist deploy (copiar)

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan security:production-smoke
# curl -f https://tu-dominio/up
```

## Fase B — Por módulo (al cerrar cada bloque funcional)

| ID | Cuándo | Qué revisar |
|----|--------|-------------|
| B1 | Cierre **portal paciente** (M12B) | Auth paciente, rate limit, tokens, scope `clinic_id`, sin datos de otra clínica, auditoría |
| B2 | Cierre **API pública** (M12) | OAuth/API keys por clínica, throttle, JSON sin stack traces, policies |
| B3 | Cierre **caja / pagos** | Ya reforzado en F1; revalidar al añadir SUNAT o enlaces externos |
| B4 | Cierre **HC / odontograma** | Permisos firmar/borrar, cifrado en reposo, auditoría `clinical_record.viewed` |
| B5 | Cualquier **job en cola** nuevo | Propiedad pública `clinicId` + middleware `ApplyClinicContext` (ver `CountClinicPatients`) |

## Fase C — Madurez comercial (antes de muchos clientes en internet)

| ID | Acción | Objetivo |
|----|--------|----------|
| C1 | CSP más estricta (reducir `unsafe-eval`, nonces Livewire/Vite) | Reducir XSS |
| C2 | **2FA** obligatorio para rol `admin` (y opcional odontólogos) | Cuentas privilegiadas |
| C3 | Pentest ligero o bug bounty acotado | Pre-GA comercial |
| C4 | Políticas Ley 29733: aviso, consentimiento, retención, subencargados, DSR | Contratos B2B |
| C5 | Registro de tratamiento / DPIA simplificado por módulo HC | Compliance fuerte Perú |
| C6 | Revisión anual de permisos Spatie vs matriz de roles | Drift de roles |

## Mapa rápido: ¿puede esperar?

| Tema | ¿Esperar al 100% funcional? |
|------|-----------------------------|
| Backups + restore | **No** |
| HTTPS, debug off, cookies seguras | **No** |
| Monitoreo básico + incidentes | **No** |
| Revisión portal/API | **No** — al terminar cada módulo |
| CSP estricta | **Parcial** — endurecer cuando UI estable |
| 2FA admin | **No al día 1**, **sí antes del primer cliente pagando** |
| Pentest | **Sí** — pre-lanzamiento comercial |
| Documentación legal completa | **Paralelo** al producto; firma al vender B2B |

## Referencias

- Hosting y backups: [`docs/hosting-verpex.md`](../hosting-verpex.md)
- Incidentes: [`docs/operaciones/RESPUESTA-INCIDENTES.md`](../operaciones/RESPUESTA-INCIDENTES.md)
- ADR seguridad app: [`DECISIONES.md`](DECISIONES.md) (2026-10-10)
- Kanban: filas `F1-SEC-*` en [`TAREAS.md`](TAREAS.md)
