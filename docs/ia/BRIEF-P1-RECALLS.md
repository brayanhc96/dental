# BRIEF P1 - Port recalls
Lee docs/MAPA-DENTALPIN.md y docs/ia/COLABORACION-IA.md.
1) En feat/integration haz un commit de los cambios pendientes: "chore: WIP antes del port de recalls". Sin push.
2) Crea la rama feat/port-recalls desde feat/integration.
3) Porta el modulo recalls (referencia/clinicareferencia_extracted/dentalpin-main/backend/app/modules/recalls) a Laravel 12 + Livewire 3, mejorando lo que ya existe (no lo rehagas): estados, posponer (snooze), auto-enlace con la cita al agendar y estadisticas simples. Lee solo los archivos de ese modulo, nunca el zip completo.
4) No toques el odontograma MINSA, los colores/diseno ni los roles. Respeta clinic_id y los permisos de Spatie. Las tareas en segundo plano van por queue database + schedule. No envies correos ni WhatsApp reales; deja la interfaz preparada.
5) Escribe tests en Pest, corre solo los de recalls y pint en los archivos tocados. Registra lo hecho en docs/ia/CURSOR.md.
6) Haz commit en feat/port-recalls. Nada de push ni merge. No arranques servidores largos.
