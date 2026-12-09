<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden de compra {{ $number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.45; }
        .head { width: 100%; margin-bottom: 18px; }
        .head td { vertical-align: top; }
        .clinic { font-size: 13px; font-weight: bold; }
        .muted { color: #475569; }
        .doc { text-align: right; }
        .doc h1 { font-size: 16px; margin: 0 0 4px; }
        .badge { display: inline-block; margin-top: 4px; padding: 2px 8px; border: 1px solid #94a3b8; border-radius: 9px; font-size: 10px; }
        .section-title { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: #475569; margin: 14px 0 4px; }
        table.lines { width: 100%; border-collapse: collapse; }
        table.lines th { text-align: left; font-size: 10px; color: #475569; border-bottom: 1px solid #94a3b8; padding: 5px 4px; }
        table.lines td { border-bottom: 1px solid #e2e8f0; padding: 5px 4px; }
        .num { text-align: right; white-space: nowrap; }
        .total { margin-top: 8px; text-align: right; font-size: 12px; font-weight: bold; }
        .watermark { position: fixed; top: 40%; left: 12%; font-size: 72px; color: #e2e8f0; transform: rotate(-30deg); z-index: -1; }
        .foot { margin-top: 36px; border-top: 1px solid #e2e8f0; padding-top: 6px; font-size: 8px; color: #64748b; text-align: center; }
    </style>
</head>
<body>
    @if ($isDraft)
        <div class="watermark">BORRADOR</div>
    @endif

    <table class="head">
        <tr>
            <td>
                <div class="clinic">{{ $clinicName }}</div>
                @if (filled($clinicRuc))<div class="muted">RUC {{ $clinicRuc }}</div>@endif
                @if (filled($clinicAddress))<div class="muted">{{ $clinicAddress }}</div>@endif
            </td>
            <td class="doc">
                <h1>Orden de compra {{ $number }}</h1>
                <div class="muted">Fecha: {{ $created }}</div>
                <span class="badge">{{ $order->status->label() }}</span>
            </td>
        </tr>
    </table>

    <div class="section-title">Proveedor</div>
    <div><strong>{{ $order->supplier->name ?? '—' }}</strong></div>
    <div class="muted">Fecha prevista: {{ $expected }}</div>

    <div class="section-title">Artículos</div>
    <table class="lines">
        <thead>
            <tr>
                <th>#</th>
                <th>Artículo</th>
                <th class="num">Cant. pedida</th>
                <th class="num">Cant. recibida</th>
                <th class="num">Precio unit.</th>
                <th class="num">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->lines as $i => $line)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $line->item->name ?? '—' }}</td>
                    <td class="num">{{ $line->quantity_ordered }}</td>
                    <td class="num">{{ $line->quantity_received }}</td>
                    <td class="num">{{ \App\Support\MoneyFormatter::format($line->unit_price ?? '0') }}</td>
                    <td class="num">{{ \App\Support\MoneyFormatter::format($line->lineTotal()) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="total">Total: {{ \App\Support\MoneyFormatter::format($total) }}</p>

    @if (filled($order->notes))
        <div class="section-title">Observaciones</div>
        <div>{{ $order->notes }}</div>
    @endif

    <p class="foot">Generado el {{ $generatedAt }}</p>
</body>
</html>
