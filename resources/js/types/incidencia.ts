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
    viaje?: ViajeResumen | null;
    usuario?: UsuarioOpcion | null;
};

export type PermisosIncidencias = {
    crear: boolean;
    editar: boolean;
    eliminar: boolean;
};
