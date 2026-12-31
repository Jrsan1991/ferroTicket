import { useTimestamp } from '@vueuse/core';
import { computed, toValue } from 'vue';
import type { MaybeRefOrGetter } from 'vue';

// Segundos que faltan para una fecha ISO, actualizados cada segundo, y su formato m:ss.
export function useCuentaRegresiva(
    fin: MaybeRefOrGetter<string | null | undefined>,
) {
    const ahora = useTimestamp({ interval: 1000 });

    const segundos = computed(() => {
        const valor = toValue(fin);

        return valor
            ? Math.max(0, Math.ceil((Date.parse(valor) - ahora.value) / 1000))
            : 0;
    });

    const tiempo = computed(
        () =>
            `${Math.floor(segundos.value / 60)}:${String(segundos.value % 60).padStart(2, '0')}`,
    );

    return { segundos, tiempo };
}
