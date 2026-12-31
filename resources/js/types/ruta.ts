// Tipos de dominio asociados a RutaFerroviaria y Viaje para las vistas de gestión.

import type {
    ParadaResumen,
    RutaFerroviariaResumen,
    ViajeResumen,
} from './boleto';

export type EstadoRuta = 'Activa' | 'Inactiva';

export type EstadoViaje =
    | 'Programado'
    | 'En curso'
    | 'Finalizado'
    | 'Cancelado'
    | 'Suspendido';

export type EstadoAtractivo = 'Pendiente' | 'Autorizado' | 'Inactivo';

export type AtractivoResumen = {
    id_atractivo: number;
    nombre_emprendimiento: string;
    categoria: string;
    descripcion: string;
    estado: EstadoAtractivo;
    ubicacion: string | null;
    horario: string | null;
    imagenes: string[] | null;
    imagenes_urls: string[];
};

// Ficha que se muestra en la vitrina pública, sin datos internos.
export type AtractivoPublico = Omit<AtractivoResumen, 'estado' | 'imagenes'> & {
    ruta: string;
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
    convoy: string;
    id_frecuencia: number | null;
    reservas_count?: number;
};

export type Frecuencia = {
    id_frecuencia: number;
    id_ruta: number;
    convoy: string;
    hora_salida: string;
    duracion_minutos: number;
    dias_semana: number[];
    fecha_inicio: string;
    fecha_fin: string;
    capacidad_total: number;
    precio_base: string;
    viajes_count?: number;
    ruta?: RutaFerroviariaResumen;
};

export type VagonResumen = {
    numero: number;
    capacidad: number;
    libres: number;
    reservados: number;
    vendidos: number;
    asientos: { numero: number; estado: 'Libre' | 'Reservado' | 'Vendido' }[];
};

export type PermisosGestion = {
    crear: boolean;
    editar: boolean;
    eliminar: boolean;
};

export type PermisosRutas = PermisosGestion & {
    gestionarEstaciones: boolean;
};

export type Estacion = ParadaResumen & {
    estado: EstadoRuta;
    rutas_count?: number;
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
