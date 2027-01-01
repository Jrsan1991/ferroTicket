// Tipos de dominio asociados al modelo Boleto y sus relaciones cargadas.

export type EstadoBoleto =
    | 'Pendiente'
    | 'Emitido'
    | 'Usado'
    | 'Anulado'
    | 'Reprogramado';

export type Vigencia = {
    estado:
        | 'Vigente'
        | 'PendienteDePago'
        | 'Usado'
        | 'Anulado'
        | 'Reprogramado'
        | 'ViajeCancelado'
        | 'ViajeSuspendido'
        | 'Vencido';
    vigente: boolean;
    mensaje: string;
};

export type RutaFerroviariaResumen = {
    id_ruta: number;
    codigo_ruta: string;
    nombre: string;
    estacion_origen: string;
    estacion_destino: string;
    distancia_km: number;
    estado_ruta: string;
    paradas?: ParadaResumen[];
};

export type ParadaResumen = {
    id_estacion: number;
    nombre: string;
    referencia: string | null;
};

export type ViajeResumen = {
    id_viaje: number;
    id_ruta: number;
    fecha_hora_salida: string;
    fecha_hora_llegada: string | null;
    capacidad_total: number;
    asientos_disponibles: number;
    precio_base: string;
    estado_viaje: string;
    ruta?: RutaFerroviariaResumen;
};

export type ReservaResumen = {
    id_reserva: number;
    // Nulo cuando se compró sin cuenta o en la taquilla.
    id_usuario: number | null;
    id_viaje: number;
    codigo_reserva: string;
    cantidad_pasajeros: number;
    monto_total: string;
    estado_reserva: string;
    fecha_expiracion: string | null;
    viaje?: ViajeResumen;
};

export type PasajeroResumen = {
    id_pasajero: number;
    id_reserva: number;
    nombre: string;
    apellido: string;
    tipo_documento?: 'Cedula' | 'Pasaporte';
    identificacion: string;
    tiene_respaldo?: boolean;
    fecha_nacimiento: string | null;
    tipo_pasajero: string;
};

export type TarifaResumen = {
    id_tarifa: number;
    id_ruta: number;
    tipo_pasajero: string;
    precio: string;
    fecha_inicio_vigencia: string;
    fecha_fin_vigencia: string | null;
    activa: boolean;
};

export type ValidacionAbordajeItem = {
    id_validacion: number;
    id_boleto: number;
    id_usuario: number | null;
    estacion: string;
    resultado: string;
    observacion: string | null;
    fecha_hora_validacion: string;
    usuario?: {
        id_usuario: number;
        nombre: string;
        apellido: string;
        name: string;
    } | null;
};

export type Boleto = {
    id_boleto: number;
    id_reserva: number;
    id_pasajero: number;
    id_tarifa: number;
    codigo_boleto: string;
    uuid: string;
    vigencia?: Vigencia;
    precio: string;
    porcentaje_descuento: string;
    estado_boleto: EstadoBoleto;
    fecha_emision: string | null;
    created_at: string;
    updated_at: string;
    pasajero?: PasajeroResumen;
    asiento?: {
        id_asiento: number;
        numero: number;
        vagon?: { numero: number };
    } | null;
    tarifa?: TarifaResumen;
    reserva?: ReservaResumen;
    id_viaje: number;
    viaje?: ViajeResumen;
    validaciones?: ValidacionAbordajeItem[];
};
