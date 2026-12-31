// Tipos de la compra: mapa de asientos, retención, tarifas e importes.

export type EstadoAsientoComprador =
    | 'Libre'
    | 'Seleccionado'
    | 'Bloqueado'
    | 'Vendido';

export type AsientoMapa = {
    id_asiento: number;
    numero: number;
    estado: EstadoAsientoComprador;
};

export type VagonMapa = {
    numero: number;
    asientos: AsientoMapa[];
};

export type AsientoRetenido = {
    id_asiento: number;
    vagon: number;
    numero: number;
};

export type Bloqueo = {
    expira_en: string;
    segundos: number;
    asientos: AsientoRetenido[];
};

export type TarifaCategoria = {
    tipo_pasajero: string;
    precio: string;
    porcentaje: string;
    requisito?: string | null;
};

export type Importes = {
    lineas?: {
        tipo_pasajero: string;
        precio_base: string;
        porcentaje: string;
        precio: string;
    }[];
    subtotal: string;
    total_descuento: string;
    porcentaje_impuesto: string;
    monto_impuesto: string;
    monto_total: string;
};

export type TipoDocumento = 'Cedula' | 'Pasaporte';

export type PasajeroFormulario = {
    id_pasajero?: number;
    tipo_documento: TipoDocumento;
    identificacion: string;
    nombre: string;
    apellido: string;
    fecha_nacimiento: string;
    tipo_pasajero: string;
    respaldo: File | null;
    tiene_respaldo?: boolean;
};

export type ViajeEnVenta = {
    id_viaje: number;
    fecha_hora_salida: string;
    fecha_hora_llegada: string | null;
    ruta: {
        nombre: string;
        estacion_origen: string;
        estacion_destino: string;
    };
};
