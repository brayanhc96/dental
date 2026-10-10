<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; line-height: 1.45; }
        h1 { font-size: 16px; margin: 0 0 16px; }
        .legend { margin-top: 36px; border-top: 1px solid #94a3b8; padding-top: 8px; font-size: 9px; color: #475569; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div>{!! $bodyHtml !!}</div>
    <p class="legend">{{ $legend }}</p>
</body>
</html>
