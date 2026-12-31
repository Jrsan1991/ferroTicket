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

export type ReglaDescuento = {
    id_regla: number;
    tipo_pasajero: string;
    porcentaje: string;
    requisito: string | null;
    fecha_inicio_vigencia: string;
    fecha_fin_vigencia: string | null;
    activa: boolean;
};

export type LineaCotizacion = {
    tipo_pasajero: string;
    precio_base: string | null;
    porcentaje: string | null;
    precio: string | null;
    requisito: string | null;
    cantidad: number;
    subtotal: string | null;
};

export type Cotizacion = {
    fecha: string;
    categorias: LineaCotizacion[];
    total: string | null;
};
