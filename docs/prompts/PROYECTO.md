# PROYECTO: Clinica dental (D:\dev\clinica-dental) - ficha para /avanza
Sistema de clinica dental (Peru): pacientes, agenda (FullCalendar), odontograma MINSA + PDF, tratamientos, portal de pacientes (M12B). Copia de trabajo en D:\dev desde 25/10/2026; el original en SynologyDrive queda intacto hasta que el usuario diga "si" para retirarlo.
Stack: Laravel 12 + Livewire 3/Volt, spatie/permission, dompdf, Tailwind + Vite. PHP 8.3 Laragon, MySQL base clinica_dental (local). Rama de trabajo: feat/integration (sin remoto).
Lee primero: docs/agentes/INICIO-SESION.md (estado vivo), docs/coordinacion/TAREAS.md, docs/colaboracion/COLABORACION-IA.md. Respetar bitacoras (Claude: docs/ia/CLAUDE-LOG.md; no editar docs/ia/CURSOR.md).

## Preparar (una vez, en D:\dev: no se copiaron vendor ni node_modules)
- `composer install` y `npm install` (gratis; regeneran vendor/ y node_modules/).

## Correr (puerto 8300; NO 8000, 8765, 5432, 4000, 3000)
- `C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe artisan serve --host=127.0.0.1 --port=8300` | `npm run build`

## Probar (comandos para `M init`; los corre el subagente tester)
1. `php artisan test` (base 11/10: 349 ok) y `vendor/bin/phpstan analyse` (baseline existente).
2. Capturas 1440/390 con escenario.py de agenda, ficha de paciente, odontograma y portal (usuario demo: credenciales solo en .env).
3. Datos: solo seeders/factories; nunca pacientes reales en tests ni capturas.

## Reglas
- No tocar bases de otros proyectos (ebals_crm*, emo). Sin migrate:fresh/db:wipe/rollback sin "si". Migraciones nuevas: backup de la BD local antes.
- Hosting (docs/hosting-verpex.md): deploy solo con "si". Secretos solo en .env.

## Marca
Clinica: limpio y confiable, blanco + un acento (azul/turquesa), tipografia legible, botones >=44px en movil. Referencias: paginas publicas de Dentrix/Doctoralia/Cliniko, Tailwind UI (gratis), Material 3.
