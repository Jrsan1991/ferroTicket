// Aviso sonoro y vibración distintos para cada veredicto, para no tener que mirar.

import { ref } from 'vue';
import type { Veredicto } from '@/lib/abordaje/tipos';

const TONOS: Record<
    Veredicto,
    { notas: [frecuencia: number, ms: number][]; vibracion: number[] }
> = {
    valido: { notas: [[1046, 140]], vibracion: [90] },
    usado: {
        notas: [
            [520, 160],
            [520, 160],
        ],
        vibracion: [120, 80, 120],
    },
    invalido: { notas: [[180, 600]], vibracion: [500] },
};

export function useAlertas() {
    const silenciado = ref(false);
    let audio: AudioContext | null = null;

    // Los navegadores solo dejan sonar después de un gesto del usuario.
    function preparar(): void {
        audio ??= new AudioContext();

        if (audio.state === 'suspended') {
            void audio.resume();
        }
    }

    function avisar(veredicto: Veredicto): void {
        const { notas, vibracion } = TONOS[veredicto];
        navigator.vibrate?.(vibracion);

        if (silenciado.value || !audio) {
            return;
        }

        let inicio = audio.currentTime;

        for (const [frecuencia, ms] of notas) {
            const oscilador = audio.createOscillator();
            const volumen = audio.createGain();
            oscilador.type = veredicto === 'invalido' ? 'square' : 'sine';
            oscilador.frequency.value = frecuencia;
            volumen.gain.value = 0.25;
            oscilador.connect(volumen).connect(audio.destination);
            oscilador.start(inicio);
            oscilador.stop(inicio + ms / 1000);
            inicio += ms / 1000 + 0.08;
        }
    }

    return { silenciado, preparar, avisar };
}
