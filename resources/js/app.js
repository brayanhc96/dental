import './bootstrap';
import '@phosphor-icons/web/duotone';

// Fallos de Livewire (red caída, 5xx, sesión vencida): aviso propio en español, nunca el modal con HTML/códigos (spec §4.5.5).
// Tras enviar un formulario con errores, foco al primer campo marcado (no en validación por blur: no roba el foco).
let submittedForm = null;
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
