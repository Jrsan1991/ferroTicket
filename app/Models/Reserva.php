<?php

namespace App\Models;

use App\Actions\Avisos\DespacharAvisos;
use App\Actions\Facturacion\AutorizarFactura;
use App\Actions\Facturacion\EmitirFactura;
use App\Notifications\AvisoOrden;
use Carbon\CarbonInterface;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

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
 * @property string|null $clave_idempotencia
 * @property string $estado_cobro
 * @property string|null $motivo_cancelacion
 * @property string|null $fiscal_tipo_identificacion
 * @property string|null $fiscal_identificacion
 * @property string|null $fiscal_razon_social
 * @property string|null $fiscal_direccion
 * @property Carbon|null $created_at
 * @property-read Usuario|null $usuario
 * @property-read Viaje $viaje
 * @property-read Venta|null $venta
 * @property-read FacturaElectronica|null $factura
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
    'clave_idempotencia',
    'estado_cobro',
    'motivo_cancelacion',
    'fiscal_tipo_identificacion',
    'fiscal_identificacion',
    'fiscal_razon_social',
    'fiscal_direccion',
])]
#[Hidden(['ip_consentimiento', 'clave_idempotencia'])]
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
        'estado_cobro' => 'SinIniciar',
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
     * Obtiene los intentos de cobro en la pasarela.
     *
     * @return HasMany<TransaccionPago, $this>
     */
    public function transacciones(): HasMany
    {
        return $this->hasMany(TransaccionPago::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene la factura electrónica de la venta.
     *
     * @return HasOne<FacturaElectronica, $this>
     */
    public function factura(): HasOne
    {
        return $this->hasOne(FacturaElectronica::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene las devoluciones pedidas sobre lo cobrado.
     *
     * @return HasMany<Reembolso, $this>
     */
    public function reembolsos(): HasMany
    {
        return $this->hasMany(Reembolso::class, 'id_reserva', 'id_reserva');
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
     * Determina si la orden todavía puede corregirse: pendiente, vigente, sin pagos
     * registrados y sin un cobro en línea a medias.
     */
    public function admiteCambios(): bool
    {
        return $this->estaPendiente()
            && ! $this->haExpirado()
            && ! $this->pagos()->whereIn('estado_pago', Pago::ESTADOS_QUE_CUENTAN)->exists()
            && ! $this->tieneCobroEnCurso();
    }

    /**
     * Determina si quien compró está pagando ahora mismo en la pasarela.
     */
    public function tieneCobroEnCurso(): bool
    {
        return $this->transacciones()->enCurso()->exists();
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
     * Lo cobrado que todavía no se ha devuelto ni se ha pedido devolver.
     */
    public function montoReembolsable(): float
    {
        $comprometido = (float) $this->reembolsos()->where('estado', '!=', Reembolso::RECHAZADO)->sum('monto');

        return round(max($this->montoPagado() - $comprometido, 0), 2);
    }

    /**
     * Confirma la reserva, emite y firma sus boletos, registra la venta, genera la factura
     * y avisa al titular.
     */
    public function confirmar(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_reserva' => 'Confirmada', 'fecha_expiracion' => null, 'estado_cobro' => 'Aprobado']);

            $emitidos = $this->boletos()->where('estado_boleto', 'Pendiente')->pluck('id_boleto')->all();

            $this->boletos()->whereKey($emitidos)->update([
                'estado_boleto' => 'Emitido',
                'fecha_emision' => now(),
            ]);

            $this->boletos()->whereKey($emitidos)->get()
                ->each(fn (Boleto $boleto) => $boleto->setRelation('reserva', $this)->firmar());

            $this->viaje->venderAsientos($emitidos);
            $this->registrarVenta();

            $factura = app(EmitirFactura::class)($this);
            // El SRI se consulta después de responder: si falla, la factura queda en cola.
            DB::afterCommit(fn () => defer(fn () => app(AutorizarFactura::class)($factura)));

            // Quien tiene cuenta lo ve además en la aplicación; los boletos van a todos por correo.
            if ($this->usuario !== null) {
                Notificacion::enviar(
                    $this->usuario,
                    'Reserva confirmada',
                    "Tu reserva {$this->codigo_reserva} fue confirmada y tus boletos ya fueron emitidos.",
                    'Reserva',
                );
            }

            app(DespacharAvisos::class)->boletos($this);
        });
    }

    /**
     * Cancela la reserva, anula sus boletos sin usar, libera sus asientos, anula la venta
     * y pide la devolución de lo cobrado.
     *
     * @param  string|null  $motivo  "Vencida" o "PagoRechazado"; null cuando se cancela a propósito.
     */
    public function cancelar(?string $motivo = null): void
    {
        DB::transaction(function () use ($motivo): void {
            $anulados = $this->boletos()->whereIn('estado_boleto', Boleto::ESTADOS_OCUPAN_ASIENTO)->get();

            if ($anulados->isNotEmpty()) {
                // Solo los emitidos tenían un QR: su anulación queda en el historial.
                $anulados->where('estado_boleto', 'Emitido')->each(fn (Boleto $boleto) => CambioBoleto::registrar(
                    $boleto,
                    CambioBoleto::ANULACION,
                    match ($motivo) {
                        'Vencida' => 'La orden venció sin pago',
                        'PagoRechazado' => 'El pago fue rechazado',
                        default => 'Cancelación de la orden',
                    },
                    Auth::id() === null ? null : (int) Auth::id(),
                ));

                $this->boletos()->whereKey($anulados->modelKeys())->update(['estado_boleto' => 'Anulado']);

                // Cada asiento se libera en el viaje de su boleto, que al reprogramar ya no es el de la orden.
                foreach ($anulados->groupBy('id_viaje') as $idViaje => $boletos) {
                    Viaje::whereKey($idViaje)->lockForUpdate()->firstOrFail()->liberarAsientos($boletos->modelKeys());
                }
            }

            $this->transacciones()->where('estado', TransaccionPago::INICIADA)->update([
                'estado' => TransaccionPago::ABANDONADA,
                'resuelta_en' => now(),
            ]);

            $this->venta()->update(['estado' => 'Anulada']);
            $this->update(['estado_reserva' => 'Cancelada', 'fecha_expiracion' => null, 'motivo_cancelacion' => $motivo]);
            Reembolso::solicitar($this, 'Cancelación de la orden');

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
     * La salida más próxima de sus boletos sin usar; sin ninguno, la del viaje de la orden.
     */
    public function primeraSalidaPorUsar(): CarbonInterface
    {
        $salida = Viaje::whereIn('id_viaje', $this->boletos()
            ->whereIn('estado_boleto', Boleto::ESTADOS_OCUPAN_ASIENTO)->select('id_viaje'))
            ->orderBy('fecha_hora_salida')
            ->first()?->fecha_hora_salida;

        return $salida ?? $this->viaje->fecha_hora_salida;
    }

    /**
     * La salida más lejana entre el viaje de la orden y los de sus boletos.
     */
    public function ultimaSalida(): CarbonInterface
    {
        $salida = Viaje::whereIn('id_viaje', $this->boletos()->select('id_viaje'))
            ->orderByDesc('fecha_hora_salida')
            ->first()?->fecha_hora_salida;

        return $salida?->greaterThan($this->viaje->fecha_hora_salida) ? $salida : $this->viaje->fecha_hora_salida;
    }

    /**
     * Enlace firmado con el que un invitado gestiona su orden sin tener cuenta.
     *
     * Caduca el día siguiente al último viaje, porque la página muestra datos personales.
     *
     * @param  array<string, string>  $parametros  Los que pida la ruta además de la orden.
     */
    public function urlInvitado(string $nombreRuta = 'ordenes.show', array $parametros = []): string
    {
        return URL::temporarySignedRoute(
            $nombreRuta,
            $this->ultimaSalida()->copy()->addDay(),
            ['reserva' => $this->codigo_reserva, ...$parametros],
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
