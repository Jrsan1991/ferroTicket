<script setup lang="ts">
import { Clock } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useCuentaRegresiva } from '@/composables/useCuentaRegresiva';

const props = withDefaults(
    defineProps<{
        // Segundos que faltan según el servidor, para no depender del reloj del equipo.
        segundos: number;
        texto?: string;
    }>(),
    { texto: 'Tus asientos quedan reservados por' },
);

const emit = defineEmits<{ vencido: [] }>();

const fin = ref<string | null>(null);

watch(
    () => props.segundos,
    (segundos) => {
        fin.value = new Date(Date.now() + segundos * 1000).toISOString();
    },
    { immediate: true },
);

const { segundos: restantes, tiempo } = useCuentaRegresiva(fin);

watch(restantes, (valor, anterior) => {
    if (valor === 0 && anterior > 0) {
        emit('vencido');
    }
});

// El lector de pantalla solo anuncia los minutos, no cada segundo.
const anuncio = computed(() => {
    const minutos = Math.ceil(restantes.value / 60);

    return restantes.value === 0
        ? 'El tiempo terminó.'
        : `Quedan menos de ${minutos} ${minutos === 1 ? 'minuto' : 'minutos'}.`;
});
</script>

<template>
    <div
        class="flex items-center gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
    >
        <Clock class="size-4 shrink-0" aria-hidden="true" />
        <p>
            {{ texto }}
            <span
                class="font-mono font-semibold tabular-nums"
                data-test="cuenta-regresiva"
                >{{ tiempo }}</span
            >
        </p>
        <span class="sr-only" role="status">{{ anuncio }}</span>
    </div>
</template>
