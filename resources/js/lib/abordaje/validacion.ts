// Motor de validación sin conexión: comprueba la firma del padrón y decide con él.

import type {
    BoletoDelPadron,
    Padron,
    PadronFirmado,
    Resultado,
} from './tipos';

function deBase64Url(texto: string): Uint8Array<ArrayBuffer> {
    const binario = atob(texto.replaceAll('-', '+').replaceAll('_', '/'));

    return Uint8Array.from(binario, (caracter) => caracter.charCodeAt(0));
}

/** Devuelve el padrón solo si la firma corresponde a su contenido. */
export async function abrirPadron(firmado: PadronFirmado): Promise<Padron> {
    const clave = await crypto.subtle.importKey(
        'jwk',
        firmado.clave_publica,
        { name: 'ECDSA', namedCurve: 'P-256' },
        false,
        ['verify'],
    );
    const autentico = await crypto.subtle.verify(
        { name: 'ECDSA', hash: 'SHA-256' },
        clave,
        deBase64Url(firmado.firma),
        new TextEncoder().encode(firmado.contenido),
    );

    if (!autentico) {
        throw new Error('El padrón fue modificado: descárgalo de nuevo.');
    }

    return JSON.parse(firmado.contenido) as Padron;
}

async function huellaDe(texto: string): Promise<string> {
    const resumen = await crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(texto),
    );

    return Array.from(new Uint8Array(resumen), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}

/** El boleto del padrón que corresponde al QR leído o al código escrito a mano. */
export async function buscarBoleto(
    lectura: string,
    padron: Padron,
): Promise<BoletoDelPadron | undefined> {
    if (lectura.startsWith('FT1.')) {
        const huella = await huellaDe(lectura);

        return padron.boletos.find((boleto) => boleto.huella === huella);
    }

    return padron.boletos.find(
        (boleto) => boleto.codigo === lectura.toUpperCase(),
    );
}

function diaEn(zona: string, fecha: Date): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: zona,
        dateStyle: 'short',
    }).format(fecha);
}

export async function validarSinConexion(
    lectura: string,
    padron: Padron,
    abordadosAqui: Set<string>,
    ahora: Date = new Date(),
): Promise<Resultado> {
    const boleto = await buscarBoleto(lectura, padron);
    const resultado = (
        veredicto: Resultado['veredicto'],
        mensaje: string,
    ): Resultado => ({
        veredicto,
        mensaje,
        pasajero: boleto?.pasajero ?? null,
        asiento: boleto?.asiento ?? null,
        codigo: boleto?.codigo ?? null,
        sinConexion: true,
    });

    if (!boleto) {
        return resultado(
            'invalido',
            'No figura en el padrón de esta salida: puede ser de otro horario, estar anulado o alterado, o haberse vendido después de la descarga.',
        );
    }

    if (['Cancelado', 'Suspendido'].includes(padron.viaje.estado)) {
        return resultado(
            'invalido',
            `El viaje está ${padron.viaje.estado.toLowerCase()}.`,
        );
    }

    const zona = padron.zona_horaria;

    if (diaEn(zona, new Date(padron.viaje.salida)) !== diaEn(zona, ahora)) {
        return resultado('invalido', 'Esta salida no es de hoy.');
    }

    if (boleto.estado === 'Usado' || boleto.abordado_en) {
        return resultado('usado', 'Ya había abordado según el padrón.');
    }

    if (abordadosAqui.has(boleto.codigo)) {
        return resultado('usado', 'Ya abordó en este dispositivo.');
    }

    return resultado('valido', 'Abordaje guardado para sincronizar.');
}
