<script setup lang="ts">
import { Lock, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import type { AsientoMapa, EstadoAsientoComprador, VagonMapa } from '@/types';

const props = defineProps<{
    vagones: VagonMapa[];
    maximo: number;
}>();

// Identificadores de los asientos elegidos.
const seleccion = defineModel<number[]>({ required: true });

const vagonActivo = ref(props.vagones[0]?.numero ?? 1);

// Si la composición del tren cambia, vuelve al primer vagón.
watch(
    () => props.vagones.map((vagon) => vagon.numero),
    (numeros) => {
        if (!numeros.includes(vagonActivo.value)) {
            vagonActivo.value = numeros[0] ?? 1;
        }
    },
);

const vagon = computed(() =>
    props.vagones.find((item) => item.numero === vagonActivo.value),
);

// Un asiento propio puede llegar marcado "Seleccionado" y haberse quitado de la elección.
function estadoVisible(asiento: AsientoMapa): EstadoAsientoComprador {
    if (seleccion.value.includes(asiento.id_asiento)) {
        return 'Seleccionado';
    }

    return asiento.estado === 'Seleccionado' ? 'Libre' : asiento.estado;
}

function alternar(asiento: AsientoMapa): void {
    if (seleccion.value.includes(asiento.id_asiento)) {
        seleccion.value = seleccion.value.filter(
            (id) => id !== asiento.id_asiento,
        );
    } else if (seleccion.value.length < props.maximo) {
        seleccion.value = [...seleccion.value, asiento.id_asiento];
    }
}

function libres(item: VagonMapa): number {
    return item.asientos.filter((asiento) => asiento.estado === 'Libre').length;
}

const CLASES: Record<EstadoAsientoComprador, string> = {
    Libre: 'border-input bg-background hover:border-primary',
    Seleccionado: 'border-primary bg-primary text-primary-foreground',
    Bloqueado:
        'border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/20 dark:text-amber-200',
    Vendido: 'border-border bg-muted text-muted-foreground',
};

const ESTADOS = Object.keys(CLASES) as EstadoAsientoComprador[];

const ETIQUETAS: Record<EstadoAsientoComprador, string> = {
    Libre: 'Libre',
    Seleccionado: 'Seleccionado',
    Bloqueado: 'Bloqueado',
    Vendido: 'Vendido',
};
</script>

<template>
    <div class="space-y-4">
        <ul class="flex flex-wrap gap-4 text-xs" aria-label="Leyenda">
            <li
                v-for="estado in ESTADOS"
                :key="estado"
                class="flex items-center gap-2"
            >
                <span
                    class="flex size-5 items-center justify-center rounded border"
                    :class="CLASES[estado]"
                    aria-hidden="true"
                >
                    <Lock v-if="estado === 'Bloqueado'" class="size-3" />
                    <X v-if="estado === 'Vendido'" class="size-3" />
                </span>
                {{ ETIQUETAS[estado] }}
            </li>
        </ul>

        <div
            v-if="vagones.length > 1"
            class="flex flex-wrap gap-2"
            role="group"
            aria-label="Elegir vagón"
        >
            <Button
                v-for="item in vagones"
                :key="item.numero"
                type="button"
                size="sm"
                :variant="item.numero === vagonActivo ? 'default' : 'outline'"
                :aria-pressed="item.numero === vagonActivo"
                @click="vagonActivo = item.numero"
            >
                Vagón {{ item.numero }} · {{ libres(item) }} libres
            </Button>
        </div>

        <div
            v-if="vagon"
            class="mx-auto grid w-fit grid-cols-[repeat(2,2.75rem)_1rem_repeat(2,2.75rem)] gap-2 rounded-xl border p-3"
            role="group"
            :aria-label="`Asientos del vagón ${vagon.numero}`"
        >
            <template
                v-for="(asiento, indice) in vagon.asientos"
                :key="asiento.id_asiento"
            >
                <span v-if="indice % 4 === 2" aria-hidden="true" />
                <button
                    type="button"
                    class="flex h-11 flex-col items-center justify-center rounded-md border text-xs font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed"
                    :class="CLASES[estadoVisible(asiento)]"
                    :disabled="
                        estadoVisible(asiento) === 'Bloqueado' ||
                        estadoVisible(asiento) === 'Vendido'
                    "
                    :aria-pressed="estadoVisible(asiento) === 'Seleccionado'"
                    :aria-label="`Vagón ${vagon.numero}, asiento ${asiento.numero}: ${ETIQUETAS[estadoVisible(asiento)]}`"
                    :data-test="`asiento-${vagon.numero}-${asiento.numero}`"
                    @click="alternar(asiento)"
                >
                    {{ asiento.numero }}
                    <Lock
                        v-if="estadoVisible(asiento) === 'Bloqueado'"
                        class="size-3"
                        aria-hidden="true"
                    />
                    <X
                        v-if="estadoVisible(asiento) === 'Vendido'"
                        class="size-3"
                        aria-hidden="true"
                    />
                </button>
            </template>
        </div>
    </div>
</template>
