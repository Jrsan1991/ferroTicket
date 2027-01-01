// Peticiones del escáner. Usa fetch con tiempo límite para saber pronto que no hay red.

/** Sin respuesta del servidor: no hay red o tardó demasiado. */
export class SinConexion extends Error {}

function tokenXsrf(): string {
    const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return cookie ? decodeURIComponent(cookie[1]) : '';
}

export async function pedir(
    url: string,
    datos?: unknown,
    limiteMs = 4000,
): Promise<{ estado: number; cuerpo: unknown }> {
    let respuesta: Response;

    try {
        respuesta = await fetch(url, {
            method: datos === undefined ? 'GET' : 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': tokenXsrf(),
            },
            body: datos === undefined ? undefined : JSON.stringify(datos),
            signal: AbortSignal.timeout(limiteMs),
        });
    } catch {
        throw new SinConexion();
    }

    return {
        estado: respuesta.status,
        cuerpo: await respuesta.json().catch(() => null),
    };
}

/** UUID v4, también donde randomUUID no existe (páginas sin HTTPS). */
export function identificador(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}
