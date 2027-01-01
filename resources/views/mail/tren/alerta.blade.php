@extends('mail.tren.layout')

@section('subtitulo', 'Aviso sobre tu viaje')

@section('contenido')
    @if ($incidencia->viaje)
        <p style="margin:0 0 16px;">
            @if ($incidencia->tipo_contingencia === 'Cancelacion')
                <strong>Se canceló</strong> el viaje de la ruta {{ $incidencia->viaje->ruta->nombre }} que salía el {{ $salida }}.
            @elseif ($incidencia->tipo_contingencia === 'Retraso')
                El viaje de la ruta {{ $incidencia->viaje->ruta->nombre }} del {{ $salida }} <strong>saldrá con unos {{ $incidencia->minutos_retraso }} minutos de retraso</strong>.
            @else
                Hay una novedad en el viaje de la ruta {{ $incidencia->viaje->ruta->nombre }} del {{ $salida }}.
            @endif
        </p>
    @endif

    <p style="margin:0 0 16px;">{{ $incidencia->descripcion }}</p>

    <p style="margin:0 0 6px;">Pasajeros afectados:</p>
    <ul style="margin:0 0 16px;padding-left:20px;">
        @foreach ($pasajeros as $pasajero)
            <li>{{ $pasajero }}</li>
        @endforeach
    </ul>

    @if ($incidencia->tipo_contingencia === 'Cancelacion')
        <p style="margin:0 0 16px;">Puedes <strong>cambiar tu boleto a otra salida sin costo</strong> o <strong>pedir la devolución</strong> de lo pagado. Acércate a la boletería e indica tu orden {{ $orden }}.</p>
    @endif
@endsection
