// Tipos de dominio asociados al modelo Reserva y sus relaciones cargadas.

import type {
    Boleto,
    PasajeroResumen,
    ReservaResumen,
    RutaFerroviariaResumen,
    ViajeResumen,
} from './boleto';

export type EstadoReserva = 'Pendiente' | 'Confirmada' | 'Cancelada';

export type PagoResumen = {
    id_pago: number;
    id_reserva: number;
    monto: string;
    metodo_pago: string;
    referencia_transaccion: string | null;
    estado_pago: string;
    fecha_pago: string | null;
};

export type Reserva = Omit<ReservaResumen, 'estado_reserva'> & {
    estado_reserva: EstadoReserva;
    canal?: string;
    tipo_orden?: string;
    subtotal?: string;
    total_descuento?: string;
    porcentaje_impuesto?: string;
    monto_impuesto?: string;
    nombre_contacto?: string | null;
    correo_contacto?: string | null;
    telefono_contacto?: string | null;
    created_at: string;
    updated_at: string;
    usuario?: {
        id_usuario: number;
        nombre: string;
        apellido: string;
        name: string;
        email: string;
    };
    pasajeros?: PasajeroResumen[];
    boletos?: Boleto[];
    pagos?: PagoResumen[];
};

export type ViajeReservable = ViajeResumen & {
    ruta: RutaFerroviariaResumen;
};

export type RolGestionado = {
    id_rol: number;
    nombre: string;
    tipo_rol: string;
    descripcion: string | null;
    permisos: string[] | null;
    usuarios_count: number;
};
