<?php

namespace App\Models;

use App\Actions\Auditoria\CatalogoEventos;
use App\Actions\Auditoria\SelloBitacora;
use App\Exceptions\BitacoraInmutableException;
use Database\Factories\BitacoraAuditoriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Un registro de auditoría. Solo se añaden: no se cambian ni se borran, y cada uno queda
 * sellado con el anterior (ver SelloBitacora).
 *
 * @property int $id_bitacora
 * @property int|null $id_usuario
 * @property string $accion
 * @property string $modulo
 * @property string $entidad
 * @property int|null $id_entidad
 * @property array<string, mixed>|null $valores_anteriores
 * @property array<string, mixed>|null $valores_nuevos
 * @property string|null $direccion_ip
 * @property string|null $user_agent
 * @property string $hash_anterior
 * @property string $hash
 * @property Carbon $created_at
 */
#[Table('bitacora_auditoria', key: 'id_bitacora')]
#[Fillable([
    'id_usuario',
    'accion',
    'modulo',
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
     * Marca de la petición que ya dejó su propio registro.
     */
    public const PETICION_ANOTADA = 'auditoria.anotada';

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
        return static::anotar([
            'id_usuario' => Auth::id(),
            'accion' => $accion,
            'entidad' => class_basename($entidad),
            'id_entidad' => $entidad->getKey(),
            'valores_anteriores' => $valoresAnteriores,
            'valores_nuevos' => $valoresNuevos,
        ]);
    }

    /**
     * Registra algo que no es el cambio de un registro, como una exportación o un acceso.
     *
     * @param  array<string, mixed>  $detalle
     * @param  int|null  $idUsuario  Si no es quien tiene la sesión, como en un intento de acceso.
     */
    public static function registrarEvento(string $accion, string $entidad, array $detalle, ?int $idEntidad = null, ?int $idUsuario = null): self
    {
        return static::anotar([
            'id_usuario' => $idUsuario ?? Auth::id(),
            'accion' => $accion,
            'entidad' => $entidad,
            'id_entidad' => $idEntidad,
            'valores_nuevos' => $detalle,
        ]);
    }

    public function save(array $options = []): bool
    {
        // El sello depende del registro anterior: leerlo y escribir el nuevo van juntos.
        return $this->exists
            ? parent::save($options)
            : DB::transaction(fn (): bool => parent::save($options));
    }

    protected function performInsert(Builder $query)
    {
        $this->modulo ??= CatalogoEventos::moduloDe($this->entidad);
        $this->setCreatedAt($this->freshTimestamp());
        $this->hash_anterior = static::query()->latest('id_bitacora')->value('hash') ?? SelloBitacora::ORIGEN;
        $this->hash = SelloBitacora::calcular($this->getAttributes(), $this->hash_anterior);

        return parent::performInsert($query);
    }

    protected function performUpdate(Builder $query)
    {
        throw new BitacoraInmutableException('modificar', $this->id_bitacora);
    }

    protected function performDeleteOnModel()
    {
        throw new BitacoraInmutableException('borrar', $this->id_bitacora);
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

    /**
     * @param  array<string, mixed>  $datos
     */
    protected static function anotar(array $datos): self
    {
        request()->attributes->set(self::PETICION_ANOTADA, true);

        return static::create([
            ...$datos,
            'direccion_ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
