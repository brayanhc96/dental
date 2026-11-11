# BRIEF D - Ordenes de laboratorio  [Cursor]
Rama: feat/port-lab-orders. Modulo DentalPin: lab_orders (y contacts para laboratorios).
Crea laboratorios (directorio simple) y ordenes de laboratorio por paciente: pieza(s), tipo de trabajo (corona, puente, protesis, ferula...), material, color, fechas (envio, prometida, recibida), estados (borrador, enviada, en proceso, recibida, instalada, cancelada), costo, notas, adjuntos opcionales, enlace a plan de tratamiento. UI: pestana en ficha del paciente + listado global con filtros y alertas de atrasadas. PDF de orden. Permisos lab_orders.view/manage.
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