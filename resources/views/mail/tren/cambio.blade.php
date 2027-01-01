@extends('mail.tren.layout')

@section('subtitulo', $anulado ? 'Anulación de boleto' : 'Cambio de fecha')

@section('contenido')
    @if ($anulado)
        <p style="margin:0 0 16px;">Se anuló el boleto <strong>{{ $boleto['codigo'] }}</strong> de {{ $boleto['pasajero'] }}. Su código QR ya no sirve para abordar.</p>
    @else
        <p style="margin:0 0 16px;">Se cambió la fecha de tu boleto. <strong>El código QR anterior ya no sirve</strong>: usa el nuevo, que va aquí y adjunto en PDF.</p>
    @endif

    <p style="margin:0 0 16px;">Motivo registrado: {{ $motivo }}</p>

    @unless ($anulado)
        @include('mail.tren.ficha', ['boleto' => $boleto])
    @endunless
@endsection
