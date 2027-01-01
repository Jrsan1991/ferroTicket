// Tipos de dominio asociados a Notificacion e IncidenciaOperativa.

import type { ViajeResumen } from './boleto';
import type { UsuarioOpcion } from './ruta';

export type Notificacion = {
    id_notificacion: number;
    id_usuario: number;
    titulo: string;
    mensaje: string;
    tipo: string;
    canal: string;
    leida: boolean;
    fecha_lectura: string | null;
    created_at: string;
};

export type EstadoIncidencia = 'Abierta' | 'En atencion' | 'Resuelta';

export type GravedadIncidencia = 'Baja' | 'Media' | 'Alta' | 'Critica';

export type TipoContingencia = 'Novedad' | 'Retraso' | 'Cancelacion';

export type Incidencia = {
    id_incidencia: number;
    id_viaje: number | null;
    id_usuario: number | null;
    tipo_incidencia: string;
    descripcion: string;
    nivel_gravedad: GravedadIncidencia;
    estado_incidencia: EstadoIncidencia;
    fecha_reporte: string;
    fecha_resolucion: string | null;
    tipo_contingencia: TipoContingencia;
    minutos_retraso: number | null;
    acciones: string | null;
    boletos_afectados_count?: number;
    viaje?: ViajeResumen | null;
    usuario?: UsuarioOpcion | null;
};

export type PermisosContingencia = {
    notificar: boolean;
    cancelar: boolean;
};

export type PermisosIncidencias = PermisosContingencia & {
    crear: boolean;
    editar: boolean;
    eliminar: boolean;
};

export type OrdenAfectada = {
    id_reserva: number;
    codigo_reserva: string;
    contacto: string | null;
    telefono: string | null;
    por_devolver: boolean;
    boletos: {
        id_boleto: number;
        codigo_boleto: string;
        pasajero: string;
        estado_boleto: string;
    }[];
};

export type ViajeManifiesto = {
    id_viaje: number;
    ruta: string;
    origen: string;
    destino: string;
    fecha_hora_salida: string;
    estado_viaje: string;
    capacidad_total: number;
};

export type PasajeroManifiesto = {
    id_boleto: number;
    codigo_boleto: string;
    codigo_reserva: string;
    nombre: string;
    documento: string;
    categoria: string;
    vagon: number | null;
    asiento: number | null;
    abordado_en: string | null;
    estacion: string | null;
    sin_conexion: boolean;
};
