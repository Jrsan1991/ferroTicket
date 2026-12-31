// Tipos de dominio asociados a Pago y Tarifa para las vistas de gestión.

import type { TarifaResumen } from './boleto';
import type { PagoResumen, Reserva } from './reserva';
import type { RutaOpcion } from './ruta';

export type EstadoPago = 'Pendiente' | 'Aprobado' | 'Rechazado';

export type PagoDetalle = Omit<PagoResumen, 'estado_pago'> & {
    estado_pago: EstadoPago;
    id_usuario: number | null;
    created_at: string;
    reserva?: Reserva;
    usuario?: {
        id_usuario: number;
        nombre: string;
        apellido: string;
        name: string;
    } | null;
};

export type ReservaPagable = {
    id_reserva: number;
    codigo_reserva: string;
    monto_total: string;
    saldo_pendiente: number;
};

export type PermisosPagos = {
    registrar: boolean;
    editar: boolean;
    verTodos: boolean;
};

export type TarifaDetalle = TarifaResumen & {
    ruta?: RutaOpcion;
};

