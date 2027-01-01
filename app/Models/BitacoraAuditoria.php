<?php

namespace App\Models;

use Database\Factories\BitacoraAuditoriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $id_bitacora
 * @property int|null $id_usuario
 * @property string $accion
 * @property string $entidad
 * @property int|null $id_entidad
 * @property array<string, mixed>|null $valores_anteriores
 * @property array<string, mixed>|null $valores_nuevos
 * @property string|null $direccion_ip
 * @property string|null $user_agent
 */
#[Table('bitacora_auditoria', key: 'id_bitacora')]
#[Fillable([
    'id_usuario',
    'accion',
    'entidad',
    'id_entidad',
    'valores_anteriores',
    'valores_nuevos',
    'direccion_ip',
    'user_agent',
])]
class BitacoraAuditoria extends Model
{
    /** @use HasFactory<BitacoraAuditoriaFactory> */
    use HasFactory;

    /**
     * Obtiene el usuario que realizó la acción auditada.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Registra una acción realizada sobre el modelo indicado por el usuario actual.
     *
     * @param  array<string, mixed>|null  $valoresAnteriores
     * @param  array<string, mixed>|null  $valoresNuevos
     */
    public static function registrar(string $accion, Model $entidad, ?array $valoresAnteriores = null, ?array $valoresNuevos = null): self
    {
        return static::create([
            'id_usuario' => Auth::id(),
            'accion' => $accion,
            'entidad' => class_basename($entidad),
            'id_entidad' => $entidad->getKey(),
            'valores_anteriores' => $valoresAnteriores,
            'valores_nuevos' => $valoresNuevos,
            'direccion_ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    /**
     * Registra una acción del usuario actual que no recae sobre un registro, como una exportación.
     *
     * @param  array<string, mixed>  $detalle
     */
    public static function registrarEvento(string $accion, string $entidad, array $detalle): self
    {
        return static::create([
            'id_usuario' => Auth::id(),
            'accion' => $accion,
            'entidad' => $entidad,
            'valores_nuevos' => $detalle,
            'direccion_ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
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
            'id_entidad' => 'integer',
            'valores_anteriores' => 'array',
            'valores_nuevos' => 'array',
        ];
    }
}
