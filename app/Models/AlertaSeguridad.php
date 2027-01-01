<?php

namespace App\Models;

use Database\Factories\AlertaSeguridadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un posible incidente detectado y el estado de su atención.
 *
 * @property int $id_alerta
 * @property string $regla
 * @property string $severidad
 * @property string $estado
 * @property string $titulo
 * @property string $descripcion
 * @property string $clave
 * @property string|null $direccion_ip
 * @property int|null $id_usuario
 * @property int $ocurrencias
 * @property Carbon $detectada_en
 * @property Carbon $ultima_deteccion_en
 * @property Carbon|null $resuelta_en
 * @property int|null $resuelta_por
 */
#[Table('alertas_seguridad', key: 'id_alerta')]
#[Fillable([
    'regla',
    'severidad',
    'estado',
    'titulo',
    'descripcion',
    'clave',
    'direccion_ip',
    'id_usuario',
    'ocurrencias',
    'detectada_en',
    'ultima_deteccion_en',
    'resuelta_en',
    'resuelta_por',
])]
class AlertaSeguridad extends Model
{
    /** @use HasFactory<AlertaSeguridadFactory> */
    use HasFactory;

    public const NUEVA = 'Nueva';

    public const EN_REVISION = 'En revisión';

    public const RESUELTA = 'Resuelta';

    public const ESTADOS = [self::NUEVA, self::EN_REVISION, self::RESUELTA];

    /** De menor a mayor. */
    public const SEVERIDADES = ['Baja', 'Media', 'Alta', 'Crítica'];

    /**
     * A qué estados puede pasar cada uno. Una alerta resuelta no se reabre: si vuelve a
     * ocurrir se crea otra.
     */
    public const TRANSICIONES = [
        self::NUEVA => [self::EN_REVISION, self::RESUELTA],
        self::EN_REVISION => [self::RESUELTA],
        self::RESUELTA => [],
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => self::NUEVA,
        'ocurrencias' => 1,
    ];

    /**
     * El usuario cuya actividad disparó la alerta, si se conoce.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function resolutor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'resuelta_por', 'id_usuario');
    }

    /**
     * La bitácora de respuesta, en orden.
     *
     * @return HasMany<SeguimientoAlerta, $this>
     */
    public function seguimientos(): HasMany
    {
        return $this->hasMany(SeguimientoAlerta::class, 'id_alerta', 'id_alerta')->orderBy('id_seguimiento');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ocurrencias' => 'integer',
            'detectada_en' => 'datetime',
            'ultima_deteccion_en' => 'datetime',
            'resuelta_en' => 'datetime',
        ];
    }
}
