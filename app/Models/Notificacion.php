<?php

namespace App\Models;

use Database\Factories\NotificacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_notificacion
 * @property int $id_usuario
 * @property string $titulo
 * @property string $mensaje
 * @property string $tipo
 * @property string $canal
 * @property bool $leida
 * @property Carbon|null $fecha_lectura
 */
#[Table('notificaciones', key: 'id_notificacion')]
#[Fillable([
    'id_usuario',
    'titulo',
    'mensaje',
    'tipo',
    'canal',
    'leida',
    'fecha_lectura',
])]
class Notificacion extends Model
{
    /** @use HasFactory<NotificacionFactory> */
    use HasFactory;

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tipo' => 'General',
        'canal' => 'Sistema',
        'leida' => false,
    ];

    /**
     * Obtiene el usuario que recibe la notificación.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Envía una notificación dentro de la aplicación al usuario indicado.
     */
    public static function enviar(Usuario $usuario, string $titulo, string $mensaje, string $tipo = 'General', string $canal = 'Sistema'): self
    {
        return static::create([
            'id_usuario' => $usuario->id_usuario,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'tipo' => $tipo,
            'canal' => $canal,
        ]);
    }

    /**
     * Marca la notificación como leída.
     */
    public function marcarLeida(): bool
    {
        if ($this->leida) {
            return true;
        }

        return $this->update(['leida' => true, 'fecha_lectura' => now()]);
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'leida' => 'boolean',
            'fecha_lectura' => 'datetime',
        ];
    }
}
