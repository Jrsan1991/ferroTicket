// Tipos del pago en línea, la factura y las devoluciones de una orden.

export type TipoIdentificacionFiscal =
    | 'Cedula'
    | 'Ruc'
    | 'Pasaporte'
    | 'ConsumidorFinal';

export type DatosFiscales = {
    tipo_identificacion: TipoIdentificacionFiscal;
    identificacion: string;
    razon_social: string;
    direccion: string;
};

export type EstadoCompra = {
    // Nulo cuando la orden ya no está pendiente o quien mira no puede pagarla.
    cobro: {
        motivo: string | null;
        monto: string;
        url_iniciar: string;
        url_continuar: string | null;
        fiscal: DatosFiscales;
        admite_consumidor_final: boolean;
    } | null;
    cancelacion: {
        motivo: 'Vencida' | 'PagoRechazado' | null;
        url_nueva_seleccion: string;
    } | null;
    boletos: {
        id_boleto: number;
        codigo_boleto: string;
        estado_boleto: string;
        pasajero: string;
        vagon: number | null;
        asiento: number | null;
        nueva_salida: string | null;
        url_digital: string | null;
        url_pdf: string | null;
    }[];
    factura: {
        numero: string;
        estado: 'Pendiente' | 'Autorizada' | 'Rechazada';
        clave_acceso: string;
        simulada: boolean;
        url_xml: string | null;
        url_ride: string | null;
    } | null;
    reembolsos: {
        id_reembolso: number;
        monto: string;
        estado: 'Pendiente' | 'Procesado' | 'Rechazado';
    }[];
};
