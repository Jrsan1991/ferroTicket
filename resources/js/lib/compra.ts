// Formatos y textos compartidos por las pantallas de compra.

import type { PasajeroFormulario } from '@/types';

// Los horarios del tren se muestran en la hora de Ecuador, esté donde esté quien compra.
const ZONA = 'America/Guayaquil';

export function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'full',
        timeStyle: 'short',
        timeZone: ZONA,
    }).format(new Date(fecha));
}

export function formatearHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        timeStyle: 'short',
        timeZone: ZONA,
    }).format(new Date(fecha));
}

// Identifica un envío para que pulsar dos veces no cree dos órdenes. No usa randomUUID
// porque los navegadores solo lo ofrecen en conexiones seguras.
export function nuevaClave(): string {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}

export function etiquetaCategoria(tipo: string): string {
    return tipo === 'Nino' ? 'Niño' : tipo;
}

export function etiquetaDocumento(tipo: string): string {
    return tipo === 'Pasaporte' ? 'Pasaporte' : 'Cédula';
}

export function nuevoPasajero(
    tipoPasajero: string = 'Adulto',
): PasajeroFormulario {
    return {
        tipo_documento: 'Cedula',
        identificacion: '',
        nombre: '',
        apellido: '',
        fecha_nacimiento: '',
        tipo_pasajero: tipoPasajero,
        respaldo: null,
    };
}

export function clasesEstadoReserva(estado: string): string {
    switch (estado) {
        case 'Confirmada':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Pendiente':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        default:
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}
