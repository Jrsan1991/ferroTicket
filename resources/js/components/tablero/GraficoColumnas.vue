<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';

type Punto = { etiqueta: string; valor: number; detalle: string };

const props = defineProps<{
    puntos: Punto[];
    descripcion: string;
    formato: (valor: number) => string;
    formatoEje: (valor: number) => string;
}>();

const ALTO = 220;
const MARGEN = { arriba: 8, derecha: 4, abajo: 24, izquierda: 64 };

const contenedor = useTemplateRef<HTMLDivElement>('contenedor');
const { width } = useElementSize(contenedor);
const activo = ref<number | null>(null);

// El siguiente número "redondo" por encima del máximo, para un eje legible.
const tope = computed(() => {
    const maximo = Math.max(0, ...props.puntos.map((punto) => punto.valor));

    if (maximo === 0) {
        return 1;
    }

    const potencia = 10 ** Math.floor(Math.log10(maximo));
    const unidad = maximo / potencia;

    return (
        (unidad <= 1 ? 1 : unidad <= 2 ? 2 : unidad <= 5 ? 5 : 10) * potencia
    );
});

const anchoUtil = computed(() =>
    Math.max(0, width.value - MARGEN.izquierda - MARGEN.derecha),
);
const altoUtil = ALTO - MARGEN.arriba - MARGEN.abajo;
const banda = computed(
    () => anchoUtil.value / Math.max(1, props.puntos.length),
);
const marcas = computed(() =>
    [0, tope.value / 2, tope.value].map((valor) => ({
        valor,
        y: MARGEN.arriba + altoUtil * (1 - valor / tope.value),
    })),
);

// Columnas finas, con la punta redondeada y la base recta.
const columnas = computed(() => {
    const ancho = Math.max(1, Math.min(24, banda.value - 2));
    const base = MARGEN.arriba + altoUtil;

    return props.puntos.map((punto, indice) => {
        const alto = (Math.max(0, punto.valor) / tope.value) * altoUtil;
        const x =
            MARGEN.izquierda + indice * banda.value + (banda.value - ancho) / 2;
        const y = base - alto;
        const radio = Math.min(4, alto, ancho / 2);

        return {
            centro: x + ancho / 2,
            y,
            trazo:
                alto === 0
                    ? ''
                    : `M${x},${base}V${y + radio}Q${x},${y} ${x + radio},${y}H${x + ancho - radio}Q${x + ancho},${y} ${x + ancho},${y + radio}V${base}Z`,
        };
    });
});

// Con muchas columnas solo se rotulan algunas, sin que se encimen.
const salto = computed(() =>
    Math.max(
        1,
        Math.ceil(
            props.puntos.length / Math.max(1, Math.floor(anchoUtil.value / 46)),
        ),
    ),
);

const resaltado = computed(() =>
    activo.value === null
        ? null
        : {
              punto: props.puntos[activo.value],
              columna: columnas.value[activo.value],
          },
);

function mover(paso: number): void {
    const ultimo = props.puntos.length - 1;
    activo.value =
        activo.value === null
            ? paso > 0
                ? 0
                : ultimo
            : Math.min(ultimo, Math.max(0, activo.value + paso));
}
</script>

<template>
    <div
        ref="contenedor"
        class="relative rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
        tabindex="0"
        role="group"
        :aria-label="`${descripcion}. Usa las flechas para recorrer los valores.`"
        @keydown.left.prevent="mover(-1)"
        @keydown.right.prevent="mover(1)"
        @blur="activo = null"
        @pointerleave="activo = null"
    >
        <svg
            v-if="width > 0"
            :width="width"
            :height="ALTO"
            class="block"
            aria-hidden="true"
        >
            <g v-for="marca in marcas" :key="marca.valor">
                <line
                    :x1="MARGEN.izquierda"
                    :x2="width - MARGEN.derecha"
                    :y1="marca.y"
                    :y2="marca.y"
                    class="stroke-border"
                    stroke-width="1"
                />
                <text
                    :x="MARGEN.izquierda - 8"
                    :y="marca.y + 4"
                    text-anchor="end"
                    class="fill-muted-foreground text-[11px] tabular-nums"
                >
                    {{ formatoEje(marca.valor) }}
                </text>
            </g>

            <path
                v-for="(columna, indice) in columnas"
                :key="indice"
                :d="columna.trazo"
                class="fill-[#257de0] dark:fill-[#338ced]"
                :opacity="activo === null || activo === indice ? 1 : 0.55"
            />

            <template v-for="(punto, indice) in puntos" :key="punto.etiqueta">
                <text
                    v-if="indice % salto === 0"
                    :x="columnas[indice].centro"
                    :y="ALTO - 8"
                    text-anchor="middle"
                    class="fill-muted-foreground text-[11px]"
                >
                    {{ punto.etiqueta }}
                </text>
                <!-- La zona sensible es toda la banda, no solo la columna. -->
                <rect
                    :x="MARGEN.izquierda + indice * banda"
                    :y="MARGEN.arriba"
                    :width="banda"
                    :height="altoUtil"
                    fill="transparent"
                    @pointerenter="activo = indice"
                />
            </template>
        </svg>
        <div v-else :style="{ height: `${ALTO}px` }" />

        <div
            v-if="resaltado"
            class="pointer-events-none absolute z-10 -translate-y-full rounded-md border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap text-popover-foreground shadow-md"
            :class="
                resaltado.columna.centro > width / 2 ? '-translate-x-full' : ''
            "
            :style="{
                left: `${resaltado.columna.centro}px`,
                top: `${Math.max(48, resaltado.columna.y - 6)}px`,
            }"
        >
            <p class="text-sm font-semibold">
                {{ formato(resaltado.punto.valor) }}
            </p>
            <p class="text-muted-foreground">
                {{ resaltado.punto.etiqueta }} · {{ resaltado.punto.detalle }}
            </p>
        </div>

        <p class="sr-only" aria-live="polite">
            <template v-if="resaltado">
                {{ resaltado.punto.etiqueta }}:
                {{ formato(resaltado.punto.valor) }},
                {{ resaltado.punto.detalle }}
            </template>
        </p>
    </div>
</template>
