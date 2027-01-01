// Datos que maneja el escáner del andén, con y sin conexión.

export type BoletoDelPadron = {
    codigo: string;
    /** SHA-256 del contenido del QR: un QR alterado no coincide con ninguna. */
    huella: string | null;
    pasajero: string;
    documento: string;
    asiento: string | null;
    estado: 'Emitido' | 'Usado';
    abordado_en: string | null;
};

export type Padron = {
    version: number;
    generado_en: string;
    zona_horaria: string;
    viaje: {
        id_viaje: number;
        ruta: string;
        origen: string;
        destino: string;
        salida: string;
        estado: string;
    };
    boletos: BoletoDelPadron[];
};

/** El padrón tal como llega del servidor: el texto firmado y con qué comprobarlo. */
export type PadronFirmado = {
    contenido: string;
    firma: string;
    clave_publica: JsonWebKey;
};

/** Un abordaje hecho sin conexión que todavía no llega al servidor. */
export type LecturaPendiente = {
    id_local: string;
    lectura: string;
    estacion: string;
    momento: string;
    id_viaje: number;
    codigo: string;
    pasajero: string;
};

export type Veredicto = 'valido' | 'usado' | 'invalido';

export type Resultado = {
    veredicto: Veredicto;
    mensaje: string;
    pasajero: string | null;
    asiento: string | null;
    codigo: string | null;
    sinConexion: boolean;
};

export type Sincronizacion = {
    id_local: string;
    resultado: 'registrado' | 'ya_sincronizado' | 'duplicado' | 'rechazado';
    mensaje: string | null;
    codigo_boleto: string | null;
};
