// Presentación compartida del estado de un boleto.

export function clasesEstadoBoleto(estado: string): string {
    switch (estado) {
        case 'Emitido':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Pendiente':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        case 'Usado':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'Reprogramado':
            return 'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-500/30 dark:bg-violet-500/10 dark:text-violet-300';
        default:
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}

// Franja de la tarjeta, del mismo color que la etiqueta.
export function franjaEstadoBoleto(estado: string): string {
    switch (estado) {
        case 'Emitido':
            return 'border-l-emerald-500';
        case 'Pendiente':
            return 'border-l-amber-500';
        case 'Usado':
            return 'border-l-sky-500';
        case 'Reprogramado':
            return 'border-l-violet-500';
        default:
            return 'border-l-red-500';
    }
}

// El QR y el PDF solo sirven mientras el boleto da derecho a viaje o lo dio.
export function tieneBoletoDigital(estado: string): boolean {
    return estado === 'Emitido' || estado === 'Usado';
}
