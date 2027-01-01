<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una respuesta a una alerta: quién cambió su estado, cuándo y con qué nota.
 *
 * @property int $id_seguimiento
 * @property int $id_alerta
 * @property int|null $id_usuario
 * @property string $estado_anterior
 * @property string $estado_nuevo
 * @property string|null $nota
 * @property Carbon $created_at
 */
#[Table('seguimientos_alerta', key: 'id_seguimiento')]
#[Fillable(['id_alerta', 'id_usuario', 'estado_anterior', 'estado_nuevo', 'nota'])]
class SeguimientoAlerta extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
