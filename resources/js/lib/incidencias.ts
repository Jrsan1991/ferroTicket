// Presentación común de las incidencias en el listado, el detalle y el manifiesto.

import type { GravedadIncidencia, Incidencia } from '@/types';

export function clasesGravedad(gravedad: GravedadIncidencia): string {
    switch (gravedad) {
        case 'Baja':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'Media':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Alta':
            return 'border-orange-200 bg-orange-50 text-orange-700 dark:border-orange-500/30 dark:bg-orange-500/10 dark:text-orange-300';
        case 'Critica':
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}

/**
 * Lo que la incidencia le hizo a la salida, o nada si no la cambió.
 */
export function etiquetaContingencia(
    incidencia: Pick<Incidencia, 'tipo_contingencia' | 'minutos_retraso'>,
): string | null {
    switch (incidencia.tipo_contingencia) {
        case 'Retraso':
            return `Retraso de ${incidencia.minutos_retraso} min`;
        case 'Cancelacion':
            return 'Viaje cancelado';
        default:
            return null;
    }
}
