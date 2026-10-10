import { Calendar } from '@fullcalendar/core';
import esLocale from '@fullcalendar/core/locales/es';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import luxon3Plugin from '@fullcalendar/luxon3';

// Solo plugins MIT. Los resource-* de FullCalendar son de pago: las columnas por profesional van con filtros.

/**
 * Monta la agenda. `wire` es el componente Livewire: agendaFeed, openNew, openAppointment y moveAppointment.
 * Las reglas (solapes, horario, permisos) viven en el servidor; aquí solo se pinta y se avisa.
 */
export function mountAgenda(el, wire, options) {
    const calendar = new Calendar(el, {
        plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin, luxon3Plugin],
        locale: esLocale,
        timeZone: options.timeZone,
        initialView: window.matchMedia('(max-width: 899px)').matches ? 'timeGridDay' : 'timeGridWeek',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'timeGridDay,timeGridWeek,dayGridMonth' },
        height: 'auto',
        allDaySlot: false,
        nowIndicator: true,
        slotMinTime: options.slotMinTime,
        slotMaxTime: options.slotMaxTime,
        slotDuration: '00:30:00',
        snapDuration: '00:15:00',
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        dayMaxEvents: 3,
        navLinks: true,
        editable: options.canManage,
        eventDurationEditable: options.canManage,
        events(info, success, failure) {
            wire.agendaFeed(info.startStr, info.endStr)
                .then((feed) => {
                    calendar.setOption('businessHours', feed.businessHours);
                    success(feed.events);
                })
                .catch(failure);
        },
        dateClick(info) {
            if (!options.canManage) return;
            if (info.view.type === 'dayGridMonth') {
                calendar.changeView('timeGridDay', info.dateStr);
                return;
            }
            wire.openNew(info.dateStr.slice(0, 10), info.dateStr.slice(11, 16));
        },
        eventClick(info) {
            if (info.event.display === 'background') return;
            wire.openAppointment(Number(info.event.id));
        },
        eventDrop: (info) => move(info),
        eventResize: (info) => move(info),
        eventDidMount(info) {
            if (info.event.display === 'background') return;
            const { status, professional, room, alert } = info.event.extendedProps;
            info.el.title = [info.event.title, status, professional, room].filter(Boolean).join(' · ');
            if (alert) {
                const icon = document.createElement('i');
                icon.className = 'ph-duotone ph-warning-octagon';
                icon.setAttribute('aria-label', 'Alerta médica');
                info.el.querySelector('.fc-event-title')?.before(icon);
            }
        },
    });

    // El servidor decide: si rechaza (solape, horario, feriado, permiso), la cita vuelve a su sitio con el aviso.
    async function move(info) {
        try {
            const error = await wire.moveAppointment(Number(info.event.id), info.event.startStr, info.event.endStr);
            if (error) {
                info.revert();
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: error, type: 'danger' } }));
            }
        } catch {
            info.revert();
        }
    }

    calendar.render();

    return calendar;
}
