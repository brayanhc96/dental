# BRIEF F - Reportes  [Cursor]
Rama: feat/port-reports. Modulo DentalPin: reports.
Completa pages/reports y ReportExportController: tablero con filtros por rango de fechas y profesional: ingresos (pagos por metodo), deuda pendiente, presupuestos (emitidos/aceptados/tasa de conversion), agenda (citas, asistencias, inasistencias, cancelaciones, ocupacion), tratamientos realizados por servicio/profesional, pacientes nuevos vs recurrentes, recalls (contactados/agendados). Graficos simples (Chart.js si ya existe, si no CSS) y exportacion CSV/Excel. Consultas agregadas eficientes (sin N+1).
CONTEXTO: Sistema dental Laravel 12 + Livewire 3 + MySQL para un consultorio en Peru. Se porta funcionalidad y diseno de DentalPin (referencia privada, solo uso propio; no copies codigo literal, adapta a Laravel/Livewire/Tailwind del proyecto). Referencia: D:\dev\Cursor - IA\Clinica dental\referencia\clinicareferencia_extracted\dentalpin-main (backend/app/modules/<modulo>/ con su frontend Vue, y docs/). Lee docs/MAPA-DENTALPIN.md y docs/ia/COLABORACION-IA.md si existen.
REGLAS:
- Trabaja SOLO en esta carpeta (worktree) y en la rama ya activa; no cambies de rama, no push, no merge.
- No cambies la norma MINSA NTS 188 del odontograma, sus colores (rojo/azul) ni los roles existentes (salvo que este brief lo pida).
- Respeta clinic_id (multi-clinica), permisos Spatie (agrega permisos nuevos al seeder de permisos sin renombrar los existentes y asignalos a los roles que correspondan), dinero en decimal, textos en espanol de Peru, mismo estilo visual (Tailwind/Livewire/componentes existentes). Agrega la entrada en el menu lateral si es pantalla nueva.
- Nada de envios reales de email/WhatsApp/SMS (usa log o fakes). No metas datos reales de pacientes.
- No modifiques composer.json. No arranques servidores largos.
- No commitees: agent-session.jsonl, capture/, craft.json, feed.json, inbox/, investigation.cany/, usage.json.- Tests Pest en tests/Feature/<Modulo>: ejecuta `vendor\bin\pest tests/Feature/<Modulo>` (NO php artisan test) y deja todo en verde; `vendor\bin\pint` en archivos tocados; `php artisan migrate --force` en la BD local de este worktree.
- Si tocas vistas/CSS/JS ejecuta `npm run build`.
- Registra en docs/ia/CURSOR.md lo hecho y lo pendiente. Haz commit(s) en la rama activa con mensajes feat(<modulo>): ...