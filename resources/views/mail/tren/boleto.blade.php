@extends('mail.tren.layout')

@section('subtitulo', 'Boleto electrónico')

@section('contenido')
    <p style="margin:0 0 16px;">Tu orden {{ $orden }} está confirmada. Presenta el código QR al abordar, en el teléfono o impreso; cada boleto va también adjunto en PDF.</p>

    @foreach ($boletos as $boleto)
        @include('mail.tren.ficha', ['boleto' => $boleto])
    @endforeach
@endsection
