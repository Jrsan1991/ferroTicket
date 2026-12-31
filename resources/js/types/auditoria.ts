// Tipos de dominio asociados a BitacoraAuditoria, ValidacionAbordaje y Pasajero.

import type {
    Boleto,
    PasajeroResumen,
    ValidacionAbordajeItem,
} from './boleto';
import type { Reserva } from './reserva';
import type { UsuarioOpcion } from './ruta';

export type RegistroBitacora = {
    id_bitacora: number;
    id_usuario: number | null;
    accion: string;
    entidad: string;
    id_entidad: number | null;
    valores_anteriores: Record<string, unknown> | null;
    valores_nuevos: Record<string, unknown> | null;
    direccion_ip: string | null;
    user_agent: string | null;
    created_at: string;
    usuario?: UsuarioOpcion | null;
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
