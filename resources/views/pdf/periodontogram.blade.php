<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Periodontograma</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1a1a1a; margin: 18px; }
        h1 { font-size: 14px; margin: 0 0 4px; }
        h2 { font-size: 10px; margin: 12px 0 4px; text-transform: uppercase; letter-spacing: 0.04em; }
        .muted { color: #555; }
        .header { border-bottom: 1px solid #ccc; padding-bottom: 8px; margin-bottom: 8px; }
        .grid-2 { width: 100%; }
        .grid-2 td { vertical-align: top; width: 50%; padding: 2px 8px 2px 0; }
        table.perio { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.perio td, table.perio th { border: 1px solid #ccc; text-align: center; padding: 1px 0; font-size: 7px; height: 12px; }
        table.perio th.label { width: 62px; text-align: left; padding-left: 3px; font-weight: bold; color: #444; background: #f6f6f6; }
        table.perio td.tooth { font-size: 8px; font-weight: bold; background: #f0f0f0; }
        table.perio td.absent { background: #e6e6e6; color: #999; }
        table.perio tr.face td.face { text-align: left; padding-left: 3px; font-weight: bold; text-transform: uppercase; color: #666; background: #fafafa; }
        .deep { color: #c62828; font-weight: bold; }
        .very-deep { color: #c62828; font-weight: bold; background: #fde8e8; }
        .dot-b { color: #c62828; }
        .dot-p { color: #1565c0; }
        .dot-s { color: #b26a00; }
        table.idx { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.idx td { border: 1px solid #ccc; padding: 4px 6px; font-size: 9px; }
        table.idx td.v { font-weight: bold; font-size: 11px; }
        .box { border: 1px solid #ccc; padding: 6px; min-height: 30px; margin-top: 4px; white-space: pre-wrap; }
        .legend { margin-top: 4px; font-size: 7px; color: #555; }
        .signatures { margin-top: 18px; width: 100%; }
        .signatures td { width: 50%; vertical-align: top; }
        .line { border-top: 1px solid #333; width: 70%; margin-top: 30px; }
        .footnote { margin-top: 10px; font-size: 7px; color: #666; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    @php
        $fmt = function ($value, int $decimals = 1): string {
            if ($value === null) {
                return '—';
            }
            $text = number_format((float) $value, $decimals, '.', '');

            return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
        };
        $siteRows = [
            ['key' => 'probing_depth_mm', 'label' => 'PS (mm)'],
            ['key' => 'gingival_margin_mm', 'label' => 'MG (mm)'],
            ['key' => 'cal', 'label' => 'NIC (mm)'],
        ];
        $flagRows = [
            ['key' => 'bleeding', 'label' => 'Sangrado', 'class' => 'dot-b'],
            ['key' => 'plaque', 'label' => 'Placa', 'class' => 'dot-p'],
            ['key' => 'suppuration', 'label' => 'Supuración', 'class' => 'dot-s'],
        ];
    @endphp

    <div class="header">
        <h1>Periodontograma</h1>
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
                <strong>Examen del {{ $snapshot->recorded_on->format('d/m/Y') }}</strong> · {{ $snapshot->status->label() }}<br>
                <span class="muted">
                    Registró: {{ $snapshot->recorder?->name ?? '—' }}
                    @if ($snapshot->closed_at)
                        · Cerrado el {{ $snapshot->closed_at->timezone('America/Lima')->format('d/m/Y H:i') }}
                    @endif
                </span>
            </td>
        </tr>
    </table>

    <h2>Índices</h2>
    <table class="idx">
        <tr>
            <td>Sangrado al sondaje (BoP)<br><span class="v">{{ $fmt($indices['bop_pct'] ?? null) }}{{ ($indices['bop_pct'] ?? null) !== null ? ' %' : '' }}</span></td>
            <td>Índice de placa<br><span class="v">{{ $fmt($indices['pi_pct'] ?? null) }}{{ ($indices['pi_pct'] ?? null) !== null ? ' %' : '' }}</span></td>
            <td>Sitios con PS ≥ 4 mm<br><span class="v">{{ $indices['sites_4mm'] ?? 0 }}</span></td>
            <td>Piezas con PS ≥ 5 mm<br><span class="v">{{ $indices['deep_teeth_5mm'] ?? 0 }}</span></td>
            <td>NIC medio<br><span class="v">{{ $fmt($indices['cal_mean_mm'] ?? null, 2) }}{{ ($indices['cal_mean_mm'] ?? null) !== null ? ' mm' : '' }}</span></td>
            <td>Piezas presentes<br><span class="v">{{ $indices['present_teeth'] ?? 0 }}</span> <span class="muted">({{ $indices['measured_sites'] ?? 0 }} sitios medidos)</span></td>
        </tr>
    </table>

    @foreach ($arches as $arch)
        <h2>{{ $arch['label'] }}</h2>
        <table class="perio">
            <tr>
                <th class="label">Pieza</th>
                @foreach ($arch['teeth'] as $t)
                    <td colspan="3" class="tooth {{ $grid[$t]['tooth']['is_present'] ? '' : 'absent' }}">
                        {{ $t }}{{ $grid[$t]['tooth']['is_implant'] ? ' IMP' : '' }}{{ $grid[$t]['tooth']['is_present'] ? '' : ' (aus.)' }}
                    </td>
                @endforeach
            </tr>
            <tr>
                <th class="label">Movilidad</th>
                @foreach ($arch['teeth'] as $t)
                    <td colspan="3" class="{{ $grid[$t]['tooth']['is_present'] ? '' : 'absent' }}">{{ $grid[$t]['tooth']['mobility'] ?? '' }}</td>
                @endforeach
            </tr>
            <tr>
                <th class="label">Pronóstico</th>
                @foreach ($arch['teeth'] as $t)
                    @php $prognosis = $grid[$t]['tooth']['prognosis']; @endphp
                    <td colspan="3" class="{{ $grid[$t]['tooth']['is_present'] ? '' : 'absent' }}">{{ $prognosis ? \App\Enums\PerioPrognosis::from($prognosis)->label() : '' }}</td>
                @endforeach
            </tr>
            <tr>
                <th class="label">Encía querat.</th>
                @foreach ($arch['teeth'] as $t)
                    <td colspan="3" class="{{ $grid[$t]['tooth']['is_present'] ? '' : 'absent' }}">{{ $grid[$t]['tooth']['keratinized_gingiva_mm'] ?? '' }}</td>
                @endforeach
            </tr>

            @foreach ($arch['faces'] as $faceInfo)
                @php $face = $faceInfo['face']; $furcField = $face === 'buccal' ? 'furcation_buccal' : 'furcation_lingual'; @endphp
                <tr class="face">
                    <td class="face" colspan="49">{{ $faceInfo['label'] }}</td>
                </tr>
                <tr>
                    <th class="label">Furca</th>
                    @foreach ($arch['teeth'] as $t)
                        <td colspan="3" class="{{ $grid[$t]['tooth']['is_present'] ? '' : 'absent' }}">{{ $grid[$t]['tooth'][$furcField] ?? '' }}</td>
                    @endforeach
                </tr>
                @foreach ($siteRows as $row)
                    <tr>
                        <th class="label">{{ $row['label'] }}</th>
                        @foreach ($arch['teeth'] as $t)
                            @foreach (\App\Services\PeriodontogramService::displaySites($t, $face) as $code)
                                @php
                                    $present = $grid[$t]['tooth']['is_present'];
                                    $value = $present ? $grid[$t]['sites'][$code][$row['key']] : null;
                                    $tone = '';
                                    if ($row['key'] === 'probing_depth_mm' && $value !== null) {
                                        $tone = $value >= 6 ? 'very-deep' : ($value >= 4 ? 'deep' : '');
                                    }
                                @endphp
                                <td class="{{ $present ? $tone : 'absent' }}">{{ $value ?? '' }}</td>
                            @endforeach
                        @endforeach
                    </tr>
                @endforeach
                @foreach ($flagRows as $row)
                    <tr>
                        <th class="label">{{ $row['label'] }}</th>
                        @foreach ($arch['teeth'] as $t)
                            @foreach (\App\Services\PeriodontogramService::displaySites($t, $face) as $code)
                                @php $present = $grid[$t]['tooth']['is_present']; @endphp
                                <td class="{{ $present ? $row['class'] : 'absent' }}">{{ $present && $grid[$t]['sites'][$code][$row['key']] ? '●' : '' }}</td>
                            @endforeach
                        @endforeach
                    </tr>
                @endforeach
            @endforeach
        </table>
    @endforeach

    <p class="legend">
        PS: profundidad de sondaje · MG: margen gingival (negativo = recesión) · NIC: nivel de inserción clínica (PS + MG).
        En rojo, PS ≥ 4 mm; fondo rojo, PS ≥ 6 mm. Sitios por pieza en orden de distal a mesial hacia la línea media.
    </p>

    <h2>Notas</h2>
    <div class="box">{{ $snapshot->notes ?: 'Sin notas.' }}</div>

    <table class="signatures">
        <tr>
            <td>
                <div class="line"></div>
                {{ $snapshot->closer?->name ?? $snapshot->recorder?->name ?? 'Odontólogo(a)' }}
                @if (($snapshot->closer ?? $snapshot->recorder)?->cop_number)
                    · COP {{ ($snapshot->closer ?? $snapshot->recorder)->cop_number }}
                @endif
            </td>
            <td></td>
        </tr>
    </table>

    <p class="footnote">Impreso el {{ $printedAt->format('d/m/Y H:i') }}. Documento de la historia clínica; uso confidencial (Ley 29733).</p>
</body>
</html>
