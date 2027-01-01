@extends('mail.tren.layout')

@section('subtitulo', 'Factura electrónica')

@section('contenido')
    <p style="margin:0 0 16px;">Adjuntamos la factura de tu orden {{ $orden }} en PDF y XML.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d1d5db;border-radius:8px;margin:0 0 16px;">
        <tr>
            <td style="padding:16px;">
                <div><strong>Factura:</strong> {{ $factura->numero() }}</div>
                <div><strong>Cliente:</strong> {{ $factura->razon_social }}</div>
                <div><strong>Total:</strong> USD {{ $factura->importe_total }}</div>
                <div style="margin-top:8px;font-size:12px;color:#6b7280;">Clave de acceso</div>
                <div style="font-family:'Courier New',monospace;font-size:12px;word-break:break-all;">{{ $factura->clave_acceso }}</div>
            </td>
        </tr>
    </table>

    @if ($factura->simulada)
        <p style="margin:0 0 16px;color:#991b1b;font-weight:bold;">Documento de prueba, sin validez tributaria.</p>
    @endif
@endsection
