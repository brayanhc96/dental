<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100dvh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; background: #EEF1F6; color: #0E1320; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        .card { width: 100%; max-width: 420px; background: #fff; border: 1px solid #E7EBF1; border-radius: 16px; padding: 2rem; }
        .code { margin: 0; font-size: .875rem; font-weight: 600; color: #616A79; font-variant-numeric: tabular-nums; }
        h1 { margin: .25rem 0 0; font-size: 1.5rem; letter-spacing: -.02em; }
        p { margin: .75rem 0 0; color: #3C4658; line-height: 1.5; }
        a { display: inline-block; margin-top: 1.25rem; color: #0E7490; font-weight: 600; }
    </style>
</head>
<body>
    <div class="card">
        <p class="code">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ url('/') }}">Volver al inicio</a>
    </div>
</body>
</html>
