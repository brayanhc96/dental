# BRIEF E - Galeria de fotos y radiografias  [Cursor]
Rama: feat/port-media. Modulo DentalPin: media (y vistas de imaging_viewer basicas).
Mejora PatientFile/PatientFileController existentes (no los rehagas): galeria por paciente con miniaturas, categorias (foto intraoral, extraoral, radiografia periapical, panoramica, documento), etiquetas por pieza dental, fecha, visor ampliado con zoom/rotar/comparar antes-despues lado a lado, subida multiple con arrastrar, descarga, borrado con permiso. Almacenamiento privado (storage local, no public), validacion de tipo/tamano.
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