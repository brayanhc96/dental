<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f6f7;font-family:Arial,Helvetica,sans-serif;color:#1b2430;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dfe5e8;border-radius:8px;">
                    <tr>
                        <td style="padding:20px 24px;border-bottom:1px solid #dfe5e8;font-size:18px;font-weight:bold;color:#0e1217;">{{ $clinicName }}</td>
                    </tr>
                    <tr>
                        <td style="padding:24px;font-size:16px;line-height:1.5;">{!! nl2br(e($body)) !!}</td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px;border-top:1px solid #dfe5e8;font-size:12px;color:#5b6773;">
                            Recibe este mensaje porque es paciente de {{ $clinicName }}. Si no desea más correos, avise a la clínica y dejaremos de enviárselos.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
