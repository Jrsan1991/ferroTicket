// Permite abrir y recargar el escáner sin conexión. Solo guarda la página del escáner y
// los archivos compilados: los datos de pasajeros van cifrados en IndexedDB, no aquí.

const CACHE = 'abordaje-v1';
const PAGINA = '/abordaje';

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((nombres) =>
                Promise.all(
                    nombres
                        .filter(
                            (nombre) =>
                                nombre.startsWith('abordaje-') &&
                                nombre !== CACHE,
                        )
                        .map((nombre) => caches.delete(nombre)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

/** Los archivos compilados que la página enlaza. */
function archivosDe(html) {
    const enlaces = html.match(/[^"'\s()]*\/build\/[^"'\s()\\]+/g) ?? [];

    return enlaces
        .map((enlace) => new URL(enlace, self.location.origin))
        .filter((url) => url.origin === self.location.origin)
        .map((url) => url.href);
}

async function guardar(urls) {
    const cache = await caches.open(CACHE);
    const pagina = await fetch(PAGINA, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html' },
    });

    // Una redirección es la pantalla de acceso: no sirve para trabajar sin conexión.
    if (!pagina.ok || pagina.redirected) {
        return false;
    }

    const enlazados = archivosDe(await pagina.clone().text());
    await cache.put(PAGINA, pagina);
    await Promise.all(
        [...new Set([...urls, ...enlazados])].map(async (url) => {
            if (!(await cache.match(url))) {
                await cache.add(url).catch(() => {});
            }
        }),
    );

    return true;
}

self.addEventListener('message', (event) => {
    if (event.data?.tipo === 'precargar') {
        event.waitUntil(
            guardar(event.data.urls)
                .catch(() => false)
                .then((listo) =>
                    event.source?.postMessage({ tipo: 'precargado', listo }),
                ),
        );
    }
});

async function primeroLaRed(request) {
    const cache = await caches.open(CACHE);

    try {
        const respuesta = await fetch(request);

        if (respuesta.ok && !respuesta.redirected) {
            await cache.put(PAGINA, respuesta.clone());
        }

        return respuesta;
    } catch {
        return (await cache.match(PAGINA)) ?? Response.error();
    }
}

async function primeroLaCache(request) {
    const cache = await caches.open(CACHE);
    const guardado = await cache.match(request, { ignoreVary: true });

    if (guardado) {
        return guardado;
    }

    const respuesta = await fetch(request);

    if (respuesta.ok) {
        await cache.put(request, respuesta.clone());
    }

    return respuesta;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(primeroLaCache(request));
    } else if (request.mode === 'navigate' && url.pathname === PAGINA) {
        event.respondWith(primeroLaRed(request));
    }
});
