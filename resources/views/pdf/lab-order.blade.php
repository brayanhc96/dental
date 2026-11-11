<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden de laboratorio #{{ $order->id }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.4; }
        h1 { font-size: 16px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; font-weight: 600; width: 32%; }
        .meta { font-size: 9px; color: #64748b; margin-top: 16px; }
    </style>
</head>
<body>
    <h1>Orden de laboratorio</h1>
    <p><strong>Paciente:</strong> {{ $order->patient->full_name }} · HC {{ $order->patient->clinical_record_number }}</p>
    <p><strong>Laboratorio:</strong> {{ $order->laboratory->name }}</p>

    <table>
        <tr><th>Estado</th><td>{{ $order->status->label() }}</td></tr>
        <tr><th>Tipo de trabajo</th><td>{{ $order->work_type->label() }}</td></tr>
        <tr><th>Pieza(s)</th><td>{{ $order->tooth_reference ?: '—' }}</td></tr>
        <tr><th>Material</th><td>{{ $order->material ?: '—' }}</td></tr>
        <tr><th>Color / tono</th><td>{{ $order->shade ?: '—' }}</td></tr>
        <tr><th>Enviado</th><td>{{ $order->sent_date?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><th>Fecha prometida</th><td>{{ $order->promised_date?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><th>Recibido</th><td>{{ $order->received_date?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><th>Instalado</th><td>{{ $order->installed_date?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><th>Costo</th><td>{{ $order->cost !== null ? \App\Support\MoneyFormatter::format($order->cost) : '—' }}</td></tr>
        @if ($order->treatmentPlan)
            <tr><th>Plan de tratamiento</th><td>#{{ $order->treatment_plan_id }} — {{ $order->treatmentPlan->title }}</td></tr>
        @endif
        <tr><th>Notas</th><td>{{ $order->notes ?: '—' }}</td></tr>
    </table>

    <p class="meta">Generado el {{ $generatedAt->format('d/m/Y H:i') }} por {{ $actor->name }}. Documento interno de la clínica.</p>
</body>
</html>
