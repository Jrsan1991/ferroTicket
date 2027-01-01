// Lectura de QR con la cámara. Usa BarcodeDetector donde el navegador lo ofrece (Chromium
// en Android, macOS y ChromeOS); en el resto, como iPhone, Windows o Firefox, descifra
// cada fotograma con jsQR. Va incluido en la página para que también funcione sin conexión.

import jsQR from 'jsqr';
import { onBeforeUnmount, ref } from 'vue';
import type { Ref } from 'vue';

type Detector = {
    detect(fuente: HTMLVideoElement): Promise<{ rawValue: string }[]>;
};

type ConstructorDetector = {
    new (opciones: { formats: string[] }): Detector;
    getSupportedFormats?(): Promise<string[]>;
};

/** Devuelve el texto del QR que ve la cámara, o null si no distingue ninguno. */
type Lector = (video: HTMLVideoElement) => Promise<string | null>;

/** Un mismo QR frente a la cámara no se vuelve a leer antes de este tiempo. */
const PAUSA_MISMO_CODIGO_MS = 4000;

const PAUSA_ENTRE_LECTURAS_MS = 200;

/** Lado mayor de la imagen que analiza jsQR: con más píxeles solo tarda más. */
const LADO_MAXIMO_PX = 800;

async function lectorNativo(): Promise<Lector | null> {
    const Nativo = (
        window as unknown as { BarcodeDetector?: ConstructorDetector }
    ).BarcodeDetector;

    if (!Nativo) {
        return null;
    }

    try {
        // Hay navegadores que ofrecen la interfaz sin saber leer QR.
        const formatos = await Nativo.getSupportedFormats?.();

        if (formatos && !formatos.includes('qr_code')) {
            return null;
        }

        const detector = new Nativo({ formats: ['qr_code'] });

        return async (video) =>
            (await detector.detect(video))[0]?.rawValue ?? null;
    } catch {
        return null;
    }
}

function lectorPorImagen(): Lector {
    const lienzo = document.createElement('canvas');
    const contexto = lienzo.getContext('2d', { willReadFrequently: true });

    return async (video) => {
        if (!contexto || video.videoWidth === 0) {
            return null;
        }

        const escala = Math.min(
            1,
            LADO_MAXIMO_PX / Math.max(video.videoWidth, video.videoHeight),
        );
        lienzo.width = Math.round(video.videoWidth * escala);
        lienzo.height = Math.round(video.videoHeight * escala);
        contexto.drawImage(video, 0, 0, lienzo.width, lienzo.height);
        const imagen = contexto.getImageData(0, 0, lienzo.width, lienzo.height);

        // Los QR de los boletos son oscuros sobre claro: no hace falta probar invertidos.
        const codigo = jsQR(imagen.data, imagen.width, imagen.height, {
            inversionAttempts: 'dontInvert',
        });

        return codigo?.data || null;
    };
}

export function useCamaraQr(
    video: Ref<HTMLVideoElement | null>,
    alLeer: (texto: string) => void,
) {
    // Fuera de HTTPS o localhost el navegador no da acceso a la cámara.
    const disponible = navigator.mediaDevices !== undefined;
    const encendida = ref(false);
    const error = ref<string | null>(null);

    let flujo: MediaStream | null = null;
    let temporizador: number | undefined;
    let ultimo = { texto: '', momento: 0 };

    async function encender(): Promise<void> {
        if (!disponible || !video.value) {
            return;
        }

        error.value = null;

        try {
            flujo = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment' },
                audio: false,
            });
        } catch {
            error.value =
                'No se pudo abrir la cámara. Revisa el permiso del navegador.';

            return;
        }

        video.value.srcObject = flujo;
        await video.value.play();
        encendida.value = true;
        leer((await lectorNativo()) ?? lectorPorImagen());
    }

    function leer(lector: Lector): void {
        temporizador = window.setTimeout(async () => {
            if (video.value && encendida.value) {
                const texto = await lector(video.value).catch(() => null);
                const ahora = Date.now();

                if (
                    texto &&
                    (texto !== ultimo.texto ||
                        ahora - ultimo.momento > PAUSA_MISMO_CODIGO_MS)
                ) {
                    ultimo = { texto, momento: ahora };
                    alLeer(texto);
                }

                leer(lector);
            }
        }, PAUSA_ENTRE_LECTURAS_MS);
    }

    function apagar(): void {
        encendida.value = false;
        window.clearTimeout(temporizador);
        flujo?.getTracks().forEach((pista) => pista.stop());
        flujo = null;
    }

    onBeforeUnmount(apagar);

    return { disponible, encendida, error, encender, apagar };
}
