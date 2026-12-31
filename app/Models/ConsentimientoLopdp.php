<?php

namespace App\Models;

use Database\Factories\ConsentimientoLopdpFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Evidencia de que un usuario aceptó una versión de la política de protección de datos (LOPDP).
 *
 * @property int $id_consentimiento
 * @property int $id_usuario
 * @property string $version
 * @property string|null $direccion_ip
 * @property string|null $user_agent
 * @property Carbon $aceptado_en
 */
#[Table('consentimientos_lopdp', key: 'id_consentimiento')]
#[Fillable(['id_usuario', 'version', 'direccion_ip', 'user_agent', 'aceptado_en'])]
class ConsentimientoLopdp extends Model
{
    /** @use HasFactory<ConsentimientoLopdpFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * Obtiene el usuario que dio el consentimiento.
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
            'aceptado_en' => 'datetime',
        ];
    }
}
