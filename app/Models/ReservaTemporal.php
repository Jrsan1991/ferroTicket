<?php

namespace App\Models;

use Database\Factories\ReservaTemporalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Retención de un asiento mientras su comprador completa la orden.
 *
 * Vence sola: pasado "expira_en" no cuenta, aunque la fila todavía no se haya borrado.
 *
 * @property int $id_temporal
 * @property string $token
 * @property int $id_viaje
 * @property int $id_asiento
 * @property int|null $id_usuario
 * @property string|null $direccion_ip
 * @property Carbon $expira_en
 * @property-read InventarioAsiento $asiento
 */
#[Table('reservas_temporales', key: 'id_temporal')]
#[Fillable(['token', 'id_viaje', 'id_asiento', 'id_usuario', 'direccion_ip', 'expira_en'])]
class ReservaTemporal extends Model
{
    /** @use HasFactory<ReservaTemporalFactory> */
    use HasFactory;

    /**
     * Obtiene el asiento retenido.
     *
     * @return BelongsTo<InventarioAsiento, $this>
     */
    public function asiento(): BelongsTo
    {
        return $this->belongsTo(InventarioAsiento::class, 'id_asiento', 'id_asiento');
    }

    /**
     * Filtra las retenciones que todavía no vencen.
     *
     * @param  Builder<ReservaTemporal>  $query
     */
    #[Scope]
    protected function vigentes(Builder $query): void
    {
        $query->where('expira_en', '>', now());
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expira_en' => 'datetime',
        ];
    }
}
