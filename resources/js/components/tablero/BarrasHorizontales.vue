<script setup lang="ts">
import { computed } from 'vue';

type Fila = { etiqueta: string; valor: number; texto: string; detalle: string };

const props = defineProps<{
    filas: Fila[];
    /** Fin de la escala; sin él, el valor más alto. */
    maximo?: number;
}>();

const tope = computed(
    () => props.maximo ?? Math.max(1, ...props.filas.map((fila) => fila.valor)),
);

function ancho(valor: number): string {
    if (valor <= 0) {
        return '0';
    }

    // Un valor muy pequeño se sigue viendo.
    return `max(2px, ${Math.min(100, (valor / tope.value) * 100)}%)`;
}
</script>

<template>
    <p
        v-if="filas.length === 0"
        class="py-6 text-center text-sm text-muted-foreground"
    >
        Sin datos en este periodo.
    </p>
    <ul v-else class="space-y-1">
        <li
            v-for="fila in filas"
            :key="fila.etiqueta"
            class="group relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 rounded-md px-2 py-1.5 outline-none hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)_auto]"
            tabindex="0"
            :aria-label="`${fila.etiqueta}: ${fila.texto}. ${fila.detalle}`"
        >
            <!-- En el móvil el nombre va encima de su barra, para leerlo entero. -->
            <span
                class="col-span-2 truncate text-sm sm:col-span-1"
                :title="fila.etiqueta"
                >{{ fila.etiqueta }}</span
            >
            <span class="flex h-3 items-center border-l">
                <span
                    class="h-3 rounded-r-[4px] bg-[#257de0] group-hover:brightness-110 dark:bg-[#338ced]"
                    :style="{ width: ancho(fila.valor) }"
                />
            </span>
            <span class="text-right text-sm font-medium tabular-nums">{{
                fila.texto
            }}</span>
            <span
                class="pointer-events-none absolute top-full left-1/2 z-10 hidden -translate-x-1/2 rounded-md border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap text-popover-foreground shadow-md group-hover:block group-focus-visible:block"
                aria-hidden="true"
            >
                {{ fila.detalle }}
            </span>
        </li>
    </ul>
</template>
