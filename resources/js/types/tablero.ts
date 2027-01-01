// Los indicadores del tablero, tal como los arma IndicadoresEnVivo.

export type PeriodoTablero = 'hoy' | '7d' | '30d' | 'mes' | 'anio';

export type GrupoVentas = {
    clave: string;
    etiqueta: string;
    ordenes: number;
    boletos: number;
    ingresos_brutos: string;
    devoluciones: string;
    ingreso_neto: string;
};

export type Tablero = {
    periodo: PeriodoTablero;
    desde: string;
    hasta: string;
    actualizado_en: string;
    kpis: {
        ordenes: number;
        boletos: number;
        ingresos_brutos: string;
        devoluciones: string;
        ingreso_neto: string;
        ocupacion_porcentaje: number;
        abordados: number;
    };
    serie: {
        clave: string;
        etiqueta: string;
        ingreso_neto: string;
        boletos: number;
    }[];
    rutas: GrupoVentas[];
    canales: GrupoVentas[];
    ocupacion: {
        id_ruta: number;
        ruta: string;
        viajes: number;
        capacidad: number;
        boletos: number;
        porcentaje: number;
    }[];
    procedencia: {
        procedencia: string;
        boletos: number;
        porcentaje: number;
    }[];
};
