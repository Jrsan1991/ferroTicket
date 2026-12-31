<?php

namespace App\Actions\Reservas;

use App\Models\ReservaTemporal;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Retiene para un comprador los asientos que eligió, sin venderlos todavía.
 */
class BloquearAsientos
{
    public function __construct(protected LiberarVencidas $liberarVencidas) {}

    /**
     * Sustituye la retención anterior del comprador por los asientos pedidos.
     *
     * Volver a elegir asientos en el mismo viaje no reinicia el reloj, para que nadie
     * pueda retenerlos indefinidamente.
     *
     * @param  array<int, int>  $idsAsiento
     *
     * @throws ValidationException
     */
    public function __invoke(
        Viaje $viaje,
        array $idsAsiento,
        string $token,
        ?int $idUsuario = null,
        ?string $ip = null,
    ): CarbonImmutable {
        ($this->liberarVencidas)($viaje->id_viaje);

        try {
            return DB::transaction(function () use ($viaje, $idsAsiento, $token, $idUsuario, $ip): CarbonImmutable {
                $viaje = Viaje::with('ruta')->whereKey($viaje->id_viaje)->lockForUpdate()->firstOrFail();

                if (! $viaje->aceptaReservas()) {
                    throw ValidationException::withMessages([
                        'asientos' => 'El viaje seleccionado no está disponible para reservas.',
                    ]);
                }

                $anterior = ReservaTemporal::query()->vigentes()
                    ->where('token', $token)
                    ->where('id_viaje', $viaje->id_viaje)
                    ->min('expira_en');

                ReservaTemporal::where('token', $token)->delete();

                $this->comprobarTopePorDireccion($ip, count($idsAsiento));

                if ($viaje->cuposALaVenta() < count($idsAsiento)) {
                    throw ValidationException::withMessages([
                        'asientos' => $viaje->mensajeSinCupo($viaje->cuposALaVenta()),
                    ]);
                }

                $disponibles = $viaje->asientos()
                    ->where('estado', 'Libre')
                    ->whereKey($idsAsiento)
                    ->whereNotIn('id_asiento', ReservaTemporal::query()->vigentes()->select('id_asiento'))
                    ->count();

                if ($disponibles !== count($idsAsiento)) {
                    throw $this->asientoYaTomado();
                }

                $expira = $anterior === null
                    ? CarbonImmutable::now()->addMinutes((int) config('ferrocarril.minutos_bloqueo'))
                    : CarbonImmutable::parse($anterior);

                foreach ($idsAsiento as $idAsiento) {
                    ReservaTemporal::create([
                        'token' => $token,
                        'id_viaje' => $viaje->id_viaje,
                        'id_asiento' => $idAsiento,
                        'id_usuario' => $idUsuario,
                        'direccion_ip' => $ip,
                        'expira_en' => $expira,
                    ]);
                }

                return $expira;
            });
        } catch (UniqueConstraintViolationException) {
            // Otro comprador retuvo el mismo asiento en este instante.
            throw $this->asientoYaTomado();
        }
    }

    /**
     * Impide que una sola dirección acapare el tren con retenciones.
     *
     * @throws ValidationException
     */
    protected function comprobarTopePorDireccion(?string $ip, int $pedidos): void
    {
        if ($ip === null) {
            return;
        }

        $retenidos = ReservaTemporal::query()->vigentes()->where('direccion_ip', $ip)->count();

        if ($retenidos + $pedidos > (int) config('ferrocarril.max_bloqueos_por_ip')) {
            throw ValidationException::withMessages([
                'asientos' => 'Hay demasiados asientos retenidos desde tu conexión. Completa o abandona esas compras primero.',
            ]);
        }
    }

    protected function asientoYaTomado(): ValidationException
    {
        return ValidationException::withMessages([
            'asientos' => 'Alguno de los asientos elegidos ya no está disponible. Elige otro.',
        ]);
    }
}
