<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Odontograma NTS 188</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1a1a1a; margin: 24px; }
        h1 { font-size: 14px; margin: 0 0 4px; }
        h2 { font-size: 11px; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: 0.04em; }
        .muted { color: #555; }
        .header { border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 12px; }
        .grid-2 { width: 100%; }
        .grid-2 td { vertical-align: top; width: 50%; padding: 2px 8px 2px 0; }
        .row-label { font-size: 8px; font-weight: bold; text-transform: uppercase; color: #666; margin: 8px 0 2px; }
        table.chart { border-collapse: collapse; margin-bottom: 4px; }
        table.chart td.cell { width: 22px; height: 28px; border: 1px solid #bbb; text-align: center; vertical-align: middle; padding: 1px; font-size: 7px; }
        table.chart td.mid { width: 6px; border: none; }
        .sigla-bad { color: #c62828; font-weight: bold; }
        .sigla-good { color: #1565c0; font-weight: bold; }
        .num { font-size: 8px; font-weight: bold; }
        .legend { margin-top: 8px; font-size: 8px; }
        .legend span { margin-right: 12px; }
        .box { border: 1px solid #ccc; padding: 8px; min-height: 48px; margin-top: 4px; white-space: pre-wrap; }
        table.spec { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.spec th, table.spec td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; font-size: 9px; }
        table.spec th { background: #f3f3f3; }
        .signatures { margin-top: 24px; width: 100%; }
        .signatures td { width: 50%; padding-top: 32px; vertical-align: top; }
        .line { border-top: 1px solid #333; width: 80%; margin-top: 40px; }
        .footnote { margin-top: 16px; font-size: 7px; color: #666; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Odontograma — NTS N.° 188-MINSA/DGIESP-2022</h1>
        <p class="muted">
            {{ $clinic?->trade_name ?? 'Consultorio odontológico' }}
            @if ($clinic?->ruc)
                · RUC {{ $clinic->ruc }}
            @endif
            @if ($clinic?->ipress_code)
                · Código IPRESS {{ $clinic->ipress_code }}
            @endif
        </p>
    </div>

    <table class="grid-2">
        <tr>
            <td>
                <strong>Paciente:</strong> {{ $patient->full_name }}<br>
                <span class="muted">HC {{ $patient->clinical_record_number }}</span>
                @if ($patient->document_number)
                    · {{ $patient->document_type->label() }} {{ $patient->document_number }}
                @endif
                @if ($patient->age !== null)
                    · {{ $patient->age }} años
                @endif
            </td>
            <td>
                <strong>{{ $odontogram->type->label() }}</strong> · versión {{ $odontogram->version }}<br>
                <span class="muted">{{ $odontogram->dentition->label() }} · {{ $odontogram->recorded_on?->format('d/m/Y') }}</span>
            </td>
        </tr>
    </table>

    <h2>Gráfico odontológico</h2>
    <p class="muted" style="margin: 0 0 6px;">Derecha del paciente ← · → Izquierda del paciente</p>

    @foreach ($rows as $row)
        <div class="row-label">{{ $row['label'] }}</div>
        <table class="chart">
            <tr>
                @foreach ($row['cells'] as $cell)
                    @if ($cell['index'] === $row['half'])
                        <td class="mid"></td>
                    @endif
                    @php
                        $info = $paint[$cell['number']] ?? null;
                        $siglas = $info['siglas'] ?? [];
                    @endphp
                    <td class="cell">
                        @if ($siglas !== [])
                            @foreach ($siglas as $sigla)
                                <span @class(['sigla-bad' => $sigla['condition'] === 'bad', 'sigla-good' => $sigla['condition'] === 'good'])>{{ $sigla['text'] }}</span>
                            @endforeach
                        @endif
                        <div class="num">{{ $cell['number'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endforeach

    <div class="legend">
        <span><strong style="color:#1565c0;">■</strong> Azul: bueno o realizado</span>
        <span><strong style="color:#c62828;">■</strong> Rojo: malo o pendiente</span>
        <span>Exportación simplificada para impresión (símbolos gráficos en pantalla).</span>
    </div>

    <h2>Especificaciones</h2>
    @if ($specificationLines === [])
        <p class="muted">Sin hallazgos registrados.</p>
    @else
        <table class="spec">
            <thead>
                <tr>
                    <th>Descripción</th>
                    <th>Condición</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($specificationLines as $line)
                    <tr>
                        <td>{{ $line['label'] }}</td>
                        <td>{{ $line['detail'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (filled($odontogram->specifications))
        <h2>Texto de especificaciones</h2>
        <div class="box">{{ $odontogram->specifications }}</div>
    @endif

    @if (filled($odontogram->observations))
        <h2>Observaciones</h2>
        <div class="box">{{ $odontogram->observations }}</div>
    @endif

    <table class="signatures">
        <tr>
            <td>
                <div class="line"></div>
                <strong>{{ $professional?->name ?? 'Odontólogo' }}</strong><br>
                @if ($professional?->cop_number)
                    <span class="muted">COP {{ $professional->cop_number }}</span>
                @endif
            </td>
            <td>
                <div class="line"></div>
                <span class="muted">Firma del paciente o apoderado</span>
            </td>
        </tr>
    </table>

    <p class="footnote">Generado el {{ $printedAt->format('d/m/Y H:i') }} ({{ $printedAt->timezoneName }}).</p>
</body>
</html>
