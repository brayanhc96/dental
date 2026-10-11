<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Reserva tu cita · Clínica Dental</title>
    <meta name="robots" content="noindex">
    <style>
        :root { --ink:#0E1320; --mute:#5B6475; --line:#D9DFE8; --bg:#F5F7FA; --accent:#0E7490; --danger:#B42318; color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--ink); font-size: 16px; line-height: 1.45; }
        main { max-width: 640px; margin: 0 auto; padding: 20px 16px 48px; }
        h1 { font-size: 24px; margin: 0 0 6px; }
        p.lead { margin: 0 0 20px; color: var(--mute); }
        fieldset { border: 1px solid var(--line); border-radius: 12px; background: #fff; padding: 16px; margin: 0 0 16px; }
        legend { font-weight: 700; padding: 0 6px; }
        label { display: block; font-weight: 600; font-size: 14px; margin: 10px 0 4px; }
        input, select, textarea { width: 100%; min-height: 44px; padding: 10px 12px; border: 1px solid #9AA4B5; border-radius: 8px; font: inherit; background: #fff; }
        textarea { min-height: 88px; }
        .grid { display: grid; gap: 12px; }
        @media (min-width: 560px) { .grid.two { grid-template-columns: 1fr 1fr; } }
        .slots { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 8px; margin-top: 8px; }
        .slot { min-height: 44px; border: 1px solid var(--accent); background: #fff; color: var(--accent); border-radius: 8px; font-weight: 600; cursor: pointer; }
        .slot[aria-pressed="true"] { background: var(--accent); color: #fff; }
        .btn { min-height: 48px; width: 100%; border: 0; border-radius: 10px; background: var(--accent); color: #fff; font-weight: 700; font-size: 16px; cursor: pointer; }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .msg { padding: 12px 14px; border-radius: 10px; margin: 12px 0; }
        .msg.error { background: #FEF3F2; color: var(--danger); border: 1px solid #FECDCA; }
        .msg.ok { background: #ECFDF3; border: 1px solid #ABEFC6; }
        .hp { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
        .muted { color: var(--mute); font-size: 14px; }
        :focus-visible { outline: 3px solid #1AA6C0; outline-offset: 2px; }
        a.wa { display: inline-block; margin-top: 10px; min-height: 44px; line-height: 44px; padding: 0 16px; border-radius: 10px; background: #25D366; color: #06280f; font-weight: 700; text-decoration: none; }
    </style>
</head>
<body>
<main>
    <h1>Reserva tu cita</h1>
    <p class="lead">Elige el servicio, el horario y tus datos. Te confirmaremos por WhatsApp.</p>

    <div id="status" class="msg error" role="alert" hidden></div>

    <form id="booking" novalidate>
        <fieldset>
            <legend>1. Servicio y profesional</legend>
            <label for="service">Servicio</label>
            <select id="service" required><option value="">Cargando servicios…</option></select>
            <label for="dentist">Profesional</label>
            <select id="dentist"><option value="">Cualquiera disponible</option></select>
        </fieldset>

        <fieldset>
            <legend>2. Fecha y hora</legend>
            <label for="date">Día</label>
            <input id="date" type="date" required>
            <p class="muted" id="slotsHint">Elige un día para ver los horarios libres (hora de Lima).</p>
            <div id="slots" class="slots" role="group" aria-label="Horarios disponibles"></div>
        </fieldset>

        <fieldset>
            <legend>3. Tus datos</legend>
            <div class="grid two">
                <div>
                    <label for="doc_type">Documento</label>
                    <select id="doc_type"><option value="dni">DNI</option><option value="ce">Carné de extranjería</option><option value="passport">Pasaporte</option></select>
                </div>
                <div>
                    <label for="doc_number">Número</label>
                    <input id="doc_number" inputmode="numeric" autocomplete="off" required maxlength="15">
                </div>
            </div>
            <div class="grid two">
                <div><label for="first_names">Nombres</label><input id="first_names" autocomplete="given-name" required maxlength="80"></div>
                <div><label for="last_names">Apellidos</label><input id="last_names" autocomplete="family-name" required maxlength="80"></div>
            </div>
            <div class="grid two">
                <div><label for="phone">Celular (9 dígitos)</label><input id="phone" inputmode="tel" autocomplete="tel" required maxlength="9"></div>
                <div><label for="email">Correo (opcional)</label><input id="email" type="email" autocomplete="email" maxlength="150"></div>
            </div>
            <label for="comment">Comentario (opcional)</label>
            <textarea id="comment" maxlength="500"></textarea>

            {{-- Honeypot: los humanos no lo ven ni lo llenan. --}}
            <div class="hp" aria-hidden="true"><label for="website">Sitio web</label><input id="website" tabindex="-1" autocomplete="off"></div>

            <label style="display:flex; gap:10px; align-items:flex-start; font-weight:400;">
                <input id="consent" type="checkbox" style="width:auto; min-height:auto; margin-top:4px;" required>
                <span>Acepto la política de privacidad y el tratamiento de mis datos personales para gestionar mi cita (Ley 29733).</span>
            </label>
        </fieldset>

        <button id="submit" class="btn" type="submit">Solicitar cita</button>
    </form>

    <section id="done" class="msg ok" role="status" hidden></section>
</main>

<script src="{{ asset('js/reserva.js') }}" defer></script>
</body>
</html>
