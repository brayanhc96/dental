/* Reserva pública (M12, 6B). Consume /api/public/v1. Sin datos sensibles en el cliente. */
(function () {
    'use strict';

    var API = '/api/public/v1';
    var el = function (id) { return document.getElementById(id); };
    var state = { slot: null };

    function show(kind, text) {
        var box = el('status');
        box.className = 'msg ' + (kind === 'ok' ? 'ok' : 'error');
        box.textContent = text;
        box.hidden = false;
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function hide() { el('status').hidden = true; }

    function fail(res, data) {
        if (res.status === 429) {
            var wait = res.headers.get('Retry-After');
            return show('error', 'Demasiadas solicitudes. Intenta en ' + (wait ? Math.ceil(Number(wait) / 60) + ' minutos' : 'unos minutos') + '.');
        }
        if (res.status === 409 && data && data.code === 'slot_unavailable') {
            show('error', data.message || 'Ese horario acaba de ocuparse. Elige otro.');
            renderSlots(data.alternatives || []);
            return;
        }
        if (res.status === 422 && data && data.errors) {
            var first = Object.values(data.errors)[0];
            return show('error', Array.isArray(first) ? first[0] : (data.message || 'Revisa los datos enviados.'));
        }
        show('error', (data && data.message) || 'No pudimos procesar tu solicitud. Intenta de nuevo.');
    }

    function getJSON(path) {
        return fetch(API + path, { headers: { Accept: 'application/json' } }).then(function (res) {
            return res.json().then(function (data) { return { res: res, data: data }; });
        });
    }

    function loadServices() {
        getJSON('/services').then(function (r) {
            var select = el('service');
            select.innerHTML = '<option value="">Elige un servicio</option>';
            (r.data.data || []).forEach(function (s) {
                var o = document.createElement('option');
                o.value = s.id;
                o.textContent = s.name + ' (' + s.duration_min + ' min)';
                select.appendChild(o);
            });
        }).catch(function () { show('error', 'No pudimos cargar los servicios. Recarga la página.'); });
    }

    function loadDentists() {
        var sid = el('service').value;
        var select = el('dentist');
        select.innerHTML = '<option value="">Cualquiera disponible</option>';
        if (!sid) { return; }
        getJSON('/dentists?service_id=' + encodeURIComponent(sid)).then(function (r) {
            (r.data.data || []).forEach(function (d) {
                var o = document.createElement('option');
                o.value = d.id;
                o.textContent = d.name;
                select.appendChild(o);
            });
        });
    }

    function renderSlots(list) {
        var box = el('slots');
        box.innerHTML = '';
        state.slot = null;
        if (!list.length) {
            el('slotsHint').textContent = 'No hay horarios libres para ese día. Prueba otro día.';
            return;
        }
        el('slotsHint').textContent = 'Elige un horario:';
        list.forEach(function (slot) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'slot';
            b.setAttribute('aria-pressed', 'false');
            b.textContent = slot.start.substring(11, 16);
            b.title = slot.start.substring(0, 10) + ' ' + slot.start.substring(11, 16) + ' (hora de Lima)';
            b.addEventListener('click', function () {
                box.querySelectorAll('.slot').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
                b.setAttribute('aria-pressed', 'true');
                state.slot = slot;
            });
            box.appendChild(b);
        });
    }

    function loadSlots() {
        var sid = el('service').value;
        var date = el('date').value;
        if (!sid || !date) { return; }
        var params = new URLSearchParams({ service_id: sid, from: date, to: date });
        var did = el('dentist').value;
        if (did) { params.set('dentist_id', did); }
        el('slotsHint').textContent = 'Buscando horarios…';
        getJSON('/availability?' + params.toString()).then(function (r) {
            if (!r.res.ok) { return fail(r.res, r.data); }
            var days = r.data.data || [];
            renderSlots(days.length ? days[0].slots : []);
        }).catch(function () { show('error', 'No pudimos buscar horarios. Intenta de nuevo.'); });
    }

    function submit(event) {
        event.preventDefault();
        hide();
        if (!el('consent').checked) { return show('error', 'Debes aceptar la política de privacidad para reservar.'); }
        if (!state.slot) { return show('error', 'Elige un horario.'); }

        var body = {
            service_id: el('service').value,
            dentist_id: state.slot.dentist_id,
            start: state.slot.start,
            patient: {
                document_type: el('doc_type').value,
                document_number: el('doc_number').value.trim(),
                first_names: el('first_names').value.trim(),
                last_names: el('last_names').value.trim(),
                phone: el('phone').value.trim(),
                email: el('email').value.trim() || null
            },
            comment: el('comment').value.trim() || null,
            consent: true,
            captcha_token: (document.querySelector('[name="cf-turnstile-response"]') || {}).value || 'no-captcha',
            website: el('website').value
        };

        el('submit').disabled = true;
        fetch(API + '/bookings', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'Idempotency-Key': (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()) },
            body: JSON.stringify(body)
        }).then(function (res) {
            return res.json().then(function (data) { return { res: res, data: data }; });
        }).then(function (r) {
            if (r.res.status !== 201) { return fail(r.res, r.data); }
            var d = r.data.data;
            var done = el('done');
            done.hidden = false;
            done.textContent = 'Recibimos tu solicitud. Código: ' + d.code + ' · ' + d.start.substring(0, 16).replace('T', ' ') + ' · ' + d.dentist + '. ';
            var link = document.createElement('a');
            link.href = d.whatsapp_url;
            link.className = 'wa';
            link.rel = 'noopener';
            link.textContent = 'Escribir por WhatsApp';
            done.appendChild(link);
            el('booking').hidden = true;
            done.scrollIntoView({ behavior: 'smooth' });
        }).catch(function () {
            show('error', 'Sin conexión. Revisa tu internet e intenta de nuevo.');
        }).finally(function () { el('submit').disabled = false; });
    }

    document.addEventListener('DOMContentLoaded', function () {
        loadServices();
        el('service').addEventListener('change', function () { loadDentists(); loadSlots(); });
        el('dentist').addEventListener('change', loadSlots);
        el('date').addEventListener('change', loadSlots);
        el('booking').addEventListener('submit', submit);
        el('date').min = new Date().toISOString().substring(0, 10);
    });
})();