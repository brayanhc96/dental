import './bootstrap';
import '@phosphor-icons/web/duotone';
import './patient-imaging-viewer';

// Agenda (F1-08): FullCalendar se descarga solo al abrir la pantalla de agenda (chunk aparte).
window.agendaCalendar = (el, wire, options) => import('./agenda.js').then(({ mountAgenda }) => mountAgenda(el, wire, options));

// Fallos de Livewire (red caída, 5xx, sesión vencida): aviso propio en español, nunca el modal con HTML/códigos (spec §4.5.5).
// Tras pulsar un botón del formulario (enviar o regla de negocio), foco al primer campo marcado.
// No en blur: un wire:model.blur no debe robar el foco.
let submittedForm = null;
document.addEventListener('click', (e) => {
    const button = e.target.closest('form button');
    if (button) submittedForm = button.form;
}, true);
document.addEventListener('submit', (e) => { submittedForm = e.target; }, true);

document.addEventListener('livewire:init', () => {
    Livewire.hook('commit', ({ succeed }) => {
        succeed(() => requestAnimationFrame(() => {
            submittedForm?.querySelector('[aria-invalid=true]')?.focus();
            submittedForm = null;
        }));
    });

    Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            preventDefault();
            const message = {
                419: 'Tu sesión venció. Recarga la página para continuar.',
                403: 'No tienes permiso para realizar esta acción.',
            }[status] ?? 'No pudimos guardar los cambios. Revisa tu conexión e inténtalo otra vez.';
            window.dispatchEvent(new CustomEvent('toast', { detail: { message, type: 'danger' } }));
        });
    });
});
