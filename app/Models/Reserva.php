<?php

namespace App\Models;

use App\Notifications\AvisoOrden;
use Database\Factories\ReservaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Orden de compra de uno o varios pasajeros para un viaje.
 *
 * Nace "Pendiente" de pago y retiene sus asientos hasta "fecha_expiracion".
 * No tiene usuario cuando se compra como invitado o en la taquilla.
 *
 * @property int $id_reserva
 * @property int|null $id_usuario
 * @property int $id_viaje
 * @property string $codigo_reserva
 * @property int $cantidad_pasajeros
 * @property string $monto_total
 * @property string $estado_reserva
 * @property Carbon|null $fecha_expiracion
 * @property string $canal
 * @property string $tipo_orden
 * @property string $subtotal
 * @property string $total_descuento
 * @property string $porcentaje_impuesto
 * @property string $monto_impuesto
 * @property string|null $nombre_contacto
 * @property string|null $correo_contacto
 * @property string|null $telefono_contacto
 * @property string|null $version_politica
 * @property Carbon|null $politica_aceptada_en
 * @property string|null $ip_consentimiento
 * @property Carbon|null $created_at
 * @property-read Usuario|null $usuario
 * @property-read Viaje $viaje
 * @property-read Venta|null $venta
 */
#[Table('reservas', key: 'id_reserva')]
#[Fillable([
    'id_usuario',
    'id_viaje',
    'codigo_reserva',
    'cantidad_pasajeros',
    'monto_total',
    'estado_reserva',
    'fecha_expiracion',
    'canal',
    'tipo_orden',
    'subtotal',
    'total_descuento',
    'porcentaje_impuesto',
    'monto_impuesto',
    'nombre_contacto',
    'correo_contacto',
    'telefono_contacto',
    'version_politica',
    'politica_aceptada_en',
    'ip_consentimiento',
])]
#[Hidden(['ip_consentimiento'])]
class Reserva extends Model
{
    /** @use HasFactory<ReservaFactory> */
    use HasFactory;

    /**
     * Minutos durante los cuales una reserva pendiente retiene sus asientos antes de expirar.
     */
    public const MINUTOS_EXPIRACION = 30;

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'canal' => 'Web',
        'tipo_orden' => 'Individual',
    ];

    /**
     * Obtiene el usuario que realizó la reserva.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Obtiene el viaje reservado.
     *
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene los pasajeros que viajan con esta reserva, en el orden en que se registraron.
     *
     * @return HasMany<Pasajero, $this>
     */
    public function pasajeros(): HasMany
    {
        return $this->hasMany(Pasajero::class, 'id_reserva', 'id_reserva')->orderBy('id_pasajero');
    }

    /**
     * Obtiene los boletos de esta reserva.
     *
     * @return HasMany<Boleto, $this>
     */
    public function boletos(): HasMany
    {
        return $this->hasMany(Boleto::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene los pagos registrados para esta reserva.
     *
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene la venta registrada al pagarse la reserva.
     *
     * @return HasOne<Venta, $this>
     */
    public function venta(): HasOne
    {
        return $this->hasOne(Venta::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Genera un nuevo código único de reserva.
     */
    public static function generarCodigo(): string
    {
        do {
            $codigo = 'RES-'.Str::upper(Str::random(10));
        } while (static::where('codigo_reserva', $codigo)->exists());

        return $codigo;
    }

    /**
     * Determina si la reserva todavía está pendiente de pago.
     */
    public function estaPendiente(): bool
    {
        return $this->estado_reserva === 'Pendiente';
    }

    /**
     * Determina si la reserva pendiente ya superó su tiempo de expiración.
     */
    public function haExpirado(): bool
    {
        return $this->fecha_expiracion !== null && $this->fecha_expiracion->isPast();
    }

    /**
     * Determina si la orden todavía puede corregirse: pendiente, vigente y sin pagos registrados.
     */
    public function admiteCambios(): bool
    {
        return $this->estaPendiente()
            && ! $this->haExpirado()
            && ! $this->pagos()->whereIn('estado_pago', Pago::ESTADOS_QUE_CUENTAN)->exists();
    }

    /**
     * Filtra las reservas cuyo plazo de pago venció sin ningún pago recibido ni por verificar.
     *
     * @param  Builder<Reserva>  $query
     */
    #[Scope]
    protected function vencidas(Builder $query): void
    {
        $query->where('estado_reserva', 'Pendiente')
            ->where('fecha_expiracion', '<=', now())
            ->whereDoesntHave('pagos', fn (Builder $pagos) => $pagos->whereIn('estado_pago', Pago::ESTADOS_QUE_CUENTAN));
    }

    /**
     * Obtiene el monto total ya pagado mediante pagos aprobados.
     */
    public function montoPagado(): float
    {
        return (float) $this->pagos()->where('estado_pago', 'Aprobado')->sum('monto');
    }

    /**
     * Obtiene el monto pendiente por pagar de la reserva.
     */
    public function saldoPendiente(): float
    {
        return round(max((float) $this->monto_total - $this->montoPagado(), 0), 2);
    }

    /**
     * Confirma la reserva, emite sus boletos, registra la venta y avisa al titular.
     */
    public function confirmar(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_reserva' => 'Confirmada', 'fecha_expiracion' => null]);

            $emitidos = $this->boletos()->where('estado_boleto', 'Pendiente')->pluck('id_boleto')->all();

            $this->boletos()->whereKey($emitidos)->update([
                'estado_boleto' => 'Emitido',
                'fecha_emision' => now(),
            ]);

            $this->viaje->venderAsientos($emitidos);
            $this->registrarVenta();

            $codigos = $this->boletos()->where('estado_boleto', 'Emitido')->pluck('codigo_boleto')->implode(', ');

            $this->notificarTitular(
                'Reserva confirmada',
                "Tu reserva {$this->codigo_reserva} fue confirmada y tus boletos ya fueron emitidos.",
                ["Boletos: {$codigos}"],
            );
        });
    }

    /**
     * Cancela la reserva, anula sus boletos sin usar, libera sus asientos y anula la venta.
     */
    public function cancelar(): void
    {
        DB::transaction(function (): void {
            $anulados = $this->boletos()
                ->whereIn('estado_boleto', Boleto::ESTADOS_OCUPAN_ASIENTO)
                ->pluck('id_boleto')
                ->all();

            if ($anulados !== []) {
                $this->boletos()->whereKey($anulados)->update(['estado_boleto' => 'Anulado']);
                Viaje::whereKey($this->id_viaje)->lockForUpdate()->firstOrFail()->liberarAsientos($anulados);
            }

            $this->venta()->update(['estado' => 'Anulada']);
            $this->update(['estado_reserva' => 'Cancelada', 'fecha_expiracion' => null]);

            // Sin viaje no hay razón para conservar los documentos de respaldo.
            $this->pasajeros()->whereNotNull('documento_respaldo')->get()->each->borrarRespaldo();
        });
    }

    /**
     * Nombre de quien hizo la compra, tenga o no cuenta.
     */
    public function nombreTitular(): string
    {
        return $this->usuario->name ?? $this->nombre_contacto ?? 'Invitado';
    }

    /**
     * Enlace firmado con el que un invitado gestiona su orden sin tener cuenta.
     *
     * Caduca el día siguiente al viaje, porque la página muestra datos personales.
     */
    public function urlInvitado(string $nombreRuta = 'ordenes.show'): string
    {
        return URL::temporarySignedRoute(
            $nombreRuta,
            $this->viaje->fecha_hora_salida->copy()->addDay(),
            ['reserva' => $this->codigo_reserva],
        );
    }

    /**
     * Avisa al titular: dentro de la aplicación si tiene cuenta, por correo si compró como invitado.
     *
     * @param  list<string>  $detalles  Líneas adicionales para el correo del invitado.
     */
    public function notificarTitular(string $titulo, string $mensaje, array $detalles = []): void
    {
        if ($this->usuario !== null) {
            Notificacion::enviar($this->usuario, $titulo, $mensaje, 'Reserva');

            return;
        }

        if ($this->correo_contacto !== null) {
            Notification::route('mail', $this->correo_contacto)
                ->notify(new AvisoOrden($titulo, [$mensaje, ...$detalles], $this->urlInvitado()));
        }
    }

    /**
     * Anota el canal, quien cobró y el medio de pago de la reserva pagada.
     */
    protected function registrarVenta(): void
    {
        $pago = $this->pagos()->where('estado_pago', 'Aprobado')->latest('id_pago')->first();

        $this->venta()->updateOrCreate([], [
            'canal' => $this->canal,
            'id_operador' => $pago?->id_usuario,
            'metodo_pago' => $pago?->metodo_pago,
            'monto' => $this->monto_total,
            'estado' => 'Registrada',
            'fecha_venta' => now(),
        ]);
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad_pasajeros' => 'integer',
            'monto_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'total_descuento' => 'decimal:2',
            'porcentaje_impuesto' => 'decimal:2',
            'monto_impuesto' => 'decimal:2',
            'fecha_expiracion' => 'datetime',
            'politica_aceptada_en' => 'datetime',
        ];
    }
}
