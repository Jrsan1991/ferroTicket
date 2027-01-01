// Los envíos programados de reportes (RF-08.3).

import type { UsuarioOpcion } from './ruta';

export type FrecuenciaReporte = 'diaria' | 'semanal' | 'mensual';

export type EntregaReporte = {
    correo: string;
    enviado_en: string | null;
    id_mensaje: string | null;
    error: string | null;
};

export type EjecucionReporte = {
    id_ejecucion: number;
    id_programado: number;
    programada_para: string;
    periodo_desde: string;
    periodo_hasta: string;
    estado: 'Pendiente' | 'Enviado' | 'Fallido';
    intentos: number;
    entregas: EntregaReporte[];
    nombre_archivo: string | null;
    bytes: number | null;
    huella: string | null;
    error: string | null;
    proximo_intento_en: string | null;
    terminada_en: string | null;
    programado?: {
        id_programado: number;
        nombre: string;
        formato: string;
    } | null;
};

export type ReporteProgramado = {
    id_programado: number;
    nombre: string;
    frecuencia: FrecuenciaReporte;
    hora: string;
    dia_semana: number | null;
    dia_mes: number | null;
    formato: 'pdf' | 'xlsx' | 'json';
    destinatarios: string[];
    filtros: {
        id_ruta: number | null;
        tarifa: string | null;
        canal: string | null;
        agrupar: string;
    } | null;
    activo: boolean;
    proximo_envio_en: string | null;
    ultimo_envio_en: string | null;
    usuario?: UsuarioOpcion | null;
    ultima_ejecucion?: EjecucionReporte | null;
};
