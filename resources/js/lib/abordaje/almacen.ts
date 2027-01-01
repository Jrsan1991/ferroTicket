// Almacenamiento del escáner en IndexedDB. El padrón y la cola se guardan cifrados con
// AES-GCM y una clave que se genera en el dispositivo y no se puede exportar.

import type { LecturaPendiente, PadronFirmado } from './tipos';

const BASE = 'ferroticket-abordaje';
const ALMACENES = ['claves', 'padrones', 'cola', 'abordados'] as const;
/** Marca en localStorage de que este navegador se usó como escáner. */
const EN_USO = 'ft-abordaje';

type Almacen = (typeof ALMACENES)[number];
type Sellado = { iv: Uint8Array<ArrayBuffer>; datos: ArrayBuffer };

let base: Promise<IDBDatabase> | null = null;

function abrir(): Promise<IDBDatabase> {
    base ??= new Promise((resolver, rechazar) => {
        const peticion = indexedDB.open(BASE, 1);

        peticion.onupgradeneeded = () => {
            ALMACENES.forEach((nombre) =>
                peticion.result.createObjectStore(nombre),
            );
        };
        peticion.onsuccess = () => resolver(peticion.result);
        peticion.onerror = () => rechazar(peticion.error);
    });

    return base;
}

async function operar<T>(
    almacen: Almacen,
    modo: IDBTransactionMode,
    operacion: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
    const db = await abrir();

    return new Promise((resolver, rechazar) => {
        const transaccion = db.transaction(almacen, modo);
        const peticion = operacion(transaccion.objectStore(almacen));

        // Se da por hecho al confirmarse la transacción, no antes.
        transaccion.oncomplete = () => resolver(peticion.result);
        transaccion.onerror = () => rechazar(transaccion.error);
        transaccion.onabort = () => rechazar(transaccion.error);
    });
}

async function clave(): Promise<CryptoKey> {
    const guardada = await operar<CryptoKey | undefined>(
        'claves',
        'readonly',
        (store) => store.get('local'),
    );

    if (guardada) {
        return guardada;
    }

    const nueva = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
    await operar('claves', 'readwrite', (store) => store.put(nueva, 'local'));

    return nueva;
}

async function sellar(valor: unknown): Promise<Sellado> {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const datos = await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv },
        await clave(),
        new TextEncoder().encode(JSON.stringify(valor)),
    );

    return { iv, datos };
}

async function abrirSello<T>({ iv, datos }: Sellado): Promise<T> {
    const claro = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv },
        await clave(),
        datos,
    );

    return JSON.parse(new TextDecoder().decode(claro)) as T;
}

export async function guardarPadron(
    idViaje: number,
    padron: PadronFirmado,
): Promise<void> {
    const sellado = await sellar(padron);
    await operar('padrones', 'readwrite', (store) =>
        store.put(sellado, idViaje),
    );
}

export async function leerPadron(
    idViaje: number,
): Promise<PadronFirmado | null> {
    const sellado = await operar<Sellado | undefined>(
        'padrones',
        'readonly',
        (store) => store.get(idViaje),
    );

    return sellado ? abrirSello<PadronFirmado>(sellado) : null;
}

/** Borra los padrones de las salidas que ya no están en la lista. */
export async function conservarPadrones(idsViaje: number[]): Promise<void> {
    const guardados = await operar<IDBValidKey[]>(
        'padrones',
        'readonly',
        (store) => store.getAllKeys(),
    );

    await Promise.all(
        guardados
            .filter((id) => !idsViaje.includes(id as number))
            .map((id) =>
                operar('padrones', 'readwrite', (store) => store.delete(id)),
            ),
    );
}

export async function encolar(lectura: LecturaPendiente): Promise<void> {
    const sellado = await sellar(lectura);
    await operar('cola', 'readwrite', (store) =>
        store.put(sellado, lectura.id_local),
    );
}

/** La cola en el orden en que se leyó. */
export async function leerCola(): Promise<LecturaPendiente[]> {
    const sellados = await operar<Sellado[]>('cola', 'readonly', (store) =>
        store.getAll(),
    );
    const lecturas = await Promise.all(
        sellados.map((sellado) => abrirSello<LecturaPendiente>(sellado)),
    );

    return lecturas.sort((a, b) => a.momento.localeCompare(b.momento));
}

export async function quitarDeLaCola(idLocal: string): Promise<void> {
    await operar('cola', 'readwrite', (store) => store.delete(idLocal));
}

/** Los códigos ya embarcados con este dispositivo, para no aceptarlos otra vez sin red. */
export async function recordarAbordado(codigo: string): Promise<void> {
    await operar('abordados', 'readwrite', (store) => store.put(true, codigo));
}

export async function leerAbordados(): Promise<Set<string>> {
    const codigos = await operar<IDBValidKey[]>(
        'abordados',
        'readonly',
        (store) => store.getAllKeys(),
    );

    return new Set(codigos as string[]);
}

export function marcarEnUso(): void {
    localStorage.setItem(EN_USO, '1');
}

export async function borrarTodo(): Promise<void> {
    (await abrir()).close();
    base = null;

    await new Promise<void>((resolver, rechazar) => {
        const peticion = indexedDB.deleteDatabase(BASE);
        peticion.onsuccess = () => resolver();
        peticion.onerror = () => rechazar(peticion.error);
    });
    await caches?.delete('abordaje-v1');
    localStorage.removeItem(EN_USO);
}

/**
 * Al cerrar sesión no deben quedar datos de pasajeros en el dispositivo. Si hay abordajes
 * sin sincronizar se conserva todo: perderlos sería peor.
 */
export async function limpiarAlCerrarSesion(): Promise<void> {
    if (localStorage.getItem(EN_USO) && (await leerCola()).length === 0) {
        await borrarTodo();
    }
}
