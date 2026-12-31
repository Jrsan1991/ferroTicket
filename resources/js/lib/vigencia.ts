// Utilidades compartidas por las tarifas y los descuentos con período de vigencia.

export type Vigencia = {
    activa: boolean;
    fecha_inicio_vigencia: string;
    fecha_fin_vigencia: string | null;
};

export type EstadoVigencia = 'Vigente' | 'Programada' | 'Vencida' | 'Inactiva';

// Toma solo la parte de fecha (AAAA-MM-DD) de un valor ISO.
export function soloFecha(fecha: string | null): string {
    return fecha ? fecha.slice(0, 10) : '';
}

// Formatea una fecha de vigencia en español sin desfase de zona horaria.
export function formatearFecha(fecha: string | null): string {
    if (!fecha) {
        return 'Indefinida';
    }

    const [anio, mes, dia] = soloFecha(fecha).split('-').map(Number);

    return new Intl.DateTimeFormat('es-EC', { dateStyle: 'medium' }).format(
        new Date(anio, mes - 1, dia),
    );
}

export function formatearMoneda(valor: string): string {
    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(Number.parseFloat(valor));
}

export function estadoVigencia(
    registro: Vigencia,
    hoy: string,
): EstadoVigencia {
    if (!registro.activa) {
        return 'Inactiva';
    }

    if (soloFecha(registro.fecha_inicio_vigencia) > hoy) {
        return 'Programada';
    }

    const fin = soloFecha(registro.fecha_fin_vigencia);

    return fin && fin < hoy ? 'Vencida' : 'Vigente';
}

export function clasesVigencia(estado: EstadoVigencia): string {
    switch (estado) {
        case 'Vigente':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Programada':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'Vencida':
        case 'Inactiva':
            return 'border-zinc-200 bg-zinc-50 text-zinc-600 dark:border-zinc-500/30 dark:bg-zinc-500/10 dark:text-zinc-300';
    }
}
