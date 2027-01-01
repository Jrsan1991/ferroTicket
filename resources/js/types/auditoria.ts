// Tipos de dominio asociados a BitacoraAuditoria, ValidacionAbordaje y Pasajero.

import type { Boleto, PasajeroResumen, ValidacionAbordajeItem } from './boleto';
import type { Reserva } from './reserva';
import type { UsuarioOpcion } from './ruta';

export type RegistroBitacora = {
    id_bitacora: number;
    id_usuario: number | null;
    accion: string;
    modulo: string;
    entidad: string;
    id_entidad: number | null;
    valores_anteriores: Record<string, unknown> | null;
    valores_nuevos: Record<string, unknown> | null;
    direccion_ip: string | null;
    user_agent: string | null;
    hash_anterior: string;
    hash: string;
    created_at: string;
    usuario?: UsuarioOpcion | null;
};

export type SeveridadAlerta = 'Baja' | 'Media' | 'Alta' | 'Crítica';

export type EstadoAlerta = 'Nueva' | 'En revisión' | 'Resuelta';

export type SeguimientoAlerta = {
    id_seguimiento: number;
    estado_anterior: EstadoAlerta;
    estado_nuevo: EstadoAlerta;
    nota: string | null;
    created_at: string;
    usuario?: UsuarioOpcion | null;
};

export type AlertaSeguridad = {
    id_alerta: number;
    regla: string;
    severidad: SeveridadAlerta;
    estado: EstadoAlerta;
    titulo: string;
    descripcion: string;
    direccion_ip: string | null;
    id_usuario: number | null;
    ocurrencias: number;
    detectada_en: string;
    ultima_deteccion_en: string;
    resuelta_en: string | null;
    usuario?: UsuarioOpcion | null;
    resolutor?: UsuarioOpcion | null;
    seguimientos?: SeguimientoAlerta[];
};

export type ReglaAlerta = {
    id_regla: number;
    clave: string;
    nombre: string;
    descripcion: string;
    umbral: number;
    ventana_minutos: number;
    severidad: SeveridadAlerta;
    activa: boolean;
};

export type EnlacePaginacion = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginado<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: EnlacePaginacion[];
};

export type ValidacionDetalle = ValidacionAbordajeItem & {
    boleto?: Boleto;
};

export type PasajeroDetalle = PasajeroResumen & {
    reserva?: Reserva;
    boleto?: Boleto | null;
};
