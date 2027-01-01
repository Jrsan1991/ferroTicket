<?php

namespace App\Models;

use Database\Factories\ValidacionAbordajeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_validacion
 * @property int $id_boleto
 * @property int|null $id_usuario
 * @property string $estacion
 * @property string $resultado
 * @property string|null $observacion
 * @property Carbon $fecha_hora_validacion
 * @property string|null $id_local
 * @property string $origen
 * @property string|null $id_dispositivo
 */
#[Table('validaciones_abordaje', key: 'id_validacion')]
#[Fillable([
    'id_boleto',
    'id_usuario',
    'estacion',
    'resultado',
    'observacion',
    'fecha_hora_validacion',
    'id_local',
    'origen',
    'id_dispositivo',
])]
class ValidacionAbordaje extends Model
{
    /** @use HasFactory<ValidacionAbordajeFactory> */
    use HasFactory;

    /**
     * Obtiene el boleto validado.
     *
     * @return BelongsTo<Boleto, $this>
     */
    public function boleto(): BelongsTo
    {
        return $this->belongsTo(Boleto::class, 'id_boleto', 'id_boleto');
    }

    /**
     * Obtiene el miembro del personal de control que realizó la validación.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_hora_validacion' => 'datetime',
        ];
    }
}
