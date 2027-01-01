<?php

namespace App\Actions\Auditoria;

use App\Models\BitacoraAuditoria;
use Illuminate\Support\Facades\DB;

/**
 * Recorre la bitácora entera y comprueba que cada sello corresponda a su registro y enlace
 * con el anterior (RF-09.4).
 *
 * La cadena delata cambios, huecos e intercalados. Que falten registros del final solo se
 * nota contra un sello guardado fuera, como el que imprime cada informe forense.
 *
 * @phpstan-type Verificacion array{integra: bool, revisados: int, sello: string, falla: array{id_bitacora: int, motivo: string}|null}
 */
class VerificarCadena
{
    /**
     * @return Verificacion
     */
    public function __invoke(): array
    {
        $anterior = SelloBitacora::ORIGEN;
        $revisados = 0;
        $falla = null;

        // Se leen las columnas tal como están guardadas, que es lo que se selló.
        foreach (DB::table((new BitacoraAuditoria)->getTable())->lazyById(1000, 'id_bitacora') as $fila) {
            $motivo = match (true) {
                $fila->hash_anterior !== $anterior => 'No enlaza con el registro anterior: falta, sobra o cambió de sitio alguno.',
                $fila->hash !== SelloBitacora::calcular((array) $fila, $anterior) => 'Su contenido no coincide con su sello: fue modificado.',
                default => null,
            };

            if ($motivo !== null) {
                $falla = ['id_bitacora' => (int) $fila->id_bitacora, 'motivo' => $motivo];
                break;
            }

            $revisados++;
            $anterior = (string) $fila->hash;
        }

        return ['integra' => $falla === null, 'revisados' => $revisados, 'sello' => $anterior, 'falla' => $falla];
    }
}
