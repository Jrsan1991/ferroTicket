<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un asiento de un vagón en un viaje concreto.
 *
 * Un asiento Reservado sin boleto es un cupo bloqueado por la administración.
 *
 * @property int $id_asiento
 * @property int $id_vagon
 * @property int $id_viaje
 * @property int $numero
 * @property string $estado
 * @property int|null $id_boleto
 */
#[Table('inventario_asientos', key: 'id_asiento')]
#[Fillable(['id_vagon', 'id_viaje', 'numero', 'estado', 'id_boleto'])]
class InventarioAsiento extends Model
{
    public const LIBRE = 'Libre';

    public const RESERVADO = 'Reservado';

    public const VENDIDO = 'Vendido';

    /**
     * Estado que corresponde al asiento de un boleto.
     */
    public static function estadoPara(Boleto $boleto): string
    {
        return $boleto->estado_boleto === 'Pendiente' ? self::RESERVADO : self::VENDIDO;
    }

    /**
     * Obtiene el vagón al que pertenece.
     *
     * @return BelongsTo<Vagon, $this>
     */
    public function vagon(): BelongsTo
    {
        return $this->belongsTo(Vagon::class, 'id_vagon', 'id_vagon');
    }

    /**
     * Obtiene el boleto que lo ocupa, si lo hay.
     *
     * @return BelongsTo<Boleto, $this>
     */
    public function boleto(): BelongsTo
    {
        return $this->belongsTo(Boleto::class, 'id_boleto', 'id_boleto');
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
        ];
    }
}
