{{-- Plantilla de los correos al pasajero. Tablas y estilos en línea: es lo que leen Gmail y Outlook. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $titulo }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .contenedor { width: 100% !important; }
            .margen { padding-left: 16px !important; padding-right: 16px !important; }
            .boton a { display: block !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f4;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f4;">
    <tr>
        <td align="center" style="padding:24px 8px;">
            <table role="presentation" class="contenedor" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background-color:#ffffff;border-radius:8px;overflow:hidden;">
                <tr>
                    <td class="margen" style="background-color:#065f46;padding:20px 32px;color:#ffffff;">
                        <div style="font-size:22px;font-weight:bold;">Tren de la Libertad</div>
                        <div style="font-size:13px;color:#d1fae5;">@yield('subtitulo')</div>
                    </td>
                </tr>
                <tr>
                    <td class="margen" style="padding:28px 32px;font-size:15px;line-height:1.55;">
                        <p style="margin:0 0 16px;">Hola, {{ $nombre }}:</p>

                        @yield('contenido')

                        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;">
                            <tr>
                                <td class="boton" style="border-radius:6px;background-color:#065f46;">
                                    <a href="{{ $enlace }}" style="display:inline-block;padding:12px 24px;color:#ffffff;font-weight:bold;text-decoration:none;">Ver mi orden {{ $orden }}</a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td class="margen" style="padding:16px 32px;background-color:#f9fafb;font-size:12px;line-height:1.5;color:#6b7280;">
                        Este correo contiene datos personales y enlaces a tu orden: no lo reenvíes.
                        Si no hiciste esta compra, comunícate con la boletería.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
