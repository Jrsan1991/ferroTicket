{{-- La ficha de un boleto: viaje, asiento y, si sirve para abordar, su QR. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d1d5db;border-radius:8px;margin:0 0 16px;">
    <tr>
        <td style="padding:16px;">
            <div style="font-size:17px;font-weight:bold;">{{ $boleto['pasajero'] }}</div>
            <div style="color:#6b7280;font-size:13px;">{{ $boleto['categoria'] }}</div>
            <div style="margin-top:10px;font-weight:bold;">{{ $boleto['ruta'] }}</div>
            <div>{{ $boleto['trayecto'] }}</div>
            <div>{{ ucfirst($boleto['salida']) }}</div>
            @if ($boleto['asiento'])
                <div>{{ $boleto['asiento'] }}</div>
            @endif
            <div style="margin-top:8px;font-family:'Courier New',monospace;font-size:12px;color:#374151;">{{ $boleto['codigo'] }}</div>
            @if ($boleto['qr'])
                <div style="margin-top:12px;text-align:center;">
                    <img src="{{ $message->embedData($boleto['qr'], "qr-{$boleto['codigo']}.png", 'image/png') }}" width="200" height="200" alt="Código QR del boleto {{ $boleto['codigo'] }}" style="width:200px;height:200px;">
                </div>
            @endif
        </td>
    </tr>
</table>
