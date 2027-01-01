{{-- Correo de un reporte programado. Tablas y estilos en línea: es lo que leen Gmail y Outlook. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $nombre }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f4;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f4;">
    <tr>
        <td align="center" style="padding:24px 8px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background-color:#ffffff;border-radius:8px;overflow:hidden;">
                <tr>
                    <td style="background-color:#065f46;padding:20px 32px;color:#ffffff;">
                        <div style="font-size:22px;font-weight:bold;">Tren de la Libertad</div>
                        <div style="font-size:13px;color:#d1fae5;">{{ $nombre }}</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px 32px;font-size:15px;line-height:1.55;">
                        <p style="margin:0 0 16px;">Adjuntamos el reporte del periodo {{ $periodo }}.</p>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d1d5db;border-radius:8px;">
                            @foreach ([
                                'Ingreso neto' => 'USD '.number_format((float) $resumen['ingreso_neto'], 2, ',', '.'),
                                'Boletos vendidos' => $resumen['boletos'],
                                'Órdenes de compra' => $resumen['ordenes'],
                                'Ocupación' => number_format((float) $resumen['ocupacion_porcentaje'], 2, ',', '.').' %',
                            ] as $etiqueta => $valor)
                                <tr>
                                    <td style="padding:10px 16px;color:#6b7280;">{{ $etiqueta }}</td>
                                    <td style="padding:10px 16px;text-align:right;font-weight:bold;">{{ $valor }}</td>
                                </tr>
                            @endforeach
                        </table>
                        <p style="margin:16px 0 0;font-size:13px;color:#6b7280;">Archivo: {{ $archivo }}</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 32px;background-color:#f9fafb;font-size:12px;line-height:1.5;color:#6b7280;">
                        Recibes este correo porque tu dirección está en un envío programado de FerroTicket.
                        Contiene información interna: no lo reenvíes.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
