<?php

namespace App\Models;

use Database\Factories\PasajeroFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id_pasajero
 * @property int $id_reserva
 * @property string $tipo_documento
 * @property string $nombre
 * @property string $apellido
 * @property string $identificacion
 * @property Carbon|null $fecha_nacimiento
 * @property string $tipo_pasajero
 * @property string|null $documento_respaldo Ruta en el disco privado; nunca se expone.
 * @property-read bool $tiene_respaldo
 * @property-read Reserva $reserva
 */
#[Table('pasajeros', key: 'id_pasajero')]
#[Fillable([
    'id_reserva',
    'tipo_documento',
    'nombre',
    'apellido',
    'identificacion',
    'fecha_nacimiento',
    'tipo_pasajero',
    'documento_respaldo',
])]
#[Hidden(['documento_respaldo'])]
#[Appends(['tiene_respaldo'])]
class Pasajero extends Model
{
    /** @use HasFactory<PasajeroFactory> */
    use HasFactory;

    /**
     * Documentos con los que puede identificarse un pasajero.
     *
     * @var list<string>
     */
    public const TIPOS_DOCUMENTO = ['Cedula', 'Pasaporte'];

    /**
     * Disco privado donde se guardan los documentos de respaldo.
     */
    public const DISCO_RESPALDOS = 'local';

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tipo_documento' => 'Cedula',
    ];

    /**
     * Obtiene la reserva a la que pertenece el pasajero.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * La identificación con solo sus cuatro últimos caracteres, para listados de andén.
     */
    public function documentoOculto(): string
    {
        return '••••'.substr($this->identificacion, -4);
    }

    /**
     * Obtiene el boleto del pasajero: el último, porque al reprogramarlo se emite otro.
     *
     * @return HasOne<Boleto, $this>
     */
    public function boleto(): HasOne
    {
        return $this->hasOne(Boleto::class, 'id_pasajero', 'id_pasajero')->latestOfMany('id_boleto');
    }

    /**
     * Indica si se adjuntó un documento que respalda la categoría, sin revelar dónde está.
     *
     * @return Attribute<bool, never>
     */
    protected function tieneRespaldo(): Attribute
    {
        return Attribute::get(fn (): bool => ($this->attributes['documento_respaldo'] ?? null) !== null);
    }

    /**
     * Borra del disco el documento de respaldo, si lo hay.
     */
    public function borrarRespaldo(): void
    {
        if ($this->documento_respaldo !== null) {
            Storage::disk(self::DISCO_RESPALDOS)->delete($this->documento_respaldo);
            $this->update(['documento_respaldo' => null]);
        }
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
        ];
    }
}
