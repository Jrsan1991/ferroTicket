// Tipos de dominio asociados a RutaFerroviaria y Viaje para las vistas de gestión.

import type { RutaFerroviariaResumen, ViajeResumen } from './boleto';

export type EstadoRuta = 'Activa' | 'Inactiva';

export type EstadoViaje =
    | 'Programado'
    | 'En curso'
    | 'Finalizado'
    | 'Cancelado';

export type AtractivoResumen = {
    id_atractivo: number;
    nombre_emprendimiento: string;
    categoria: string;
    descripcion: string;
    acreditado_oficial: boolean;
};

export type RutaDetalle = Omit<RutaFerroviariaResumen, 'estado_ruta'> & {
    estado_ruta: EstadoRuta;
    viajes_count?: number;
    atractivos?: AtractivoResumen[];
    viajes?: ViajeResumen[];
};

export type RutaOpcion = Pick<
    RutaFerroviariaResumen,
    | 'id_ruta'
    | 'codigo_ruta'
    | 'nombre'
    | 'estacion_origen'
    | 'estacion_destino'
>;

export type ViajeDetalle = Omit<ViajeResumen, 'estado_viaje'> & {
    estado_viaje: EstadoViaje;
    reservas_count?: number;
};

export type PermisosGestion = {
    crear: boolean;
    editar: boolean;
    eliminar: boolean;
};

export type AtractivoDetalle = AtractivoResumen & {
    id_ruta: number;
    id_usuario: number | null;
    ruta?: RutaOpcion;
    usuario?: UsuarioOpcion | null;
};

export type PermisosAtractivos = PermisosGestion & {
    acreditar: boolean;
};

export type UsuarioOpcion = {
    id_usuario: number;
    nombre: string;
    apellido: string;
    name: string;
};
