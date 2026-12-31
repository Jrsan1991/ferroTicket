<script setup lang="ts">
import { ArrowDown, ArrowUp, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ParadaResumen } from '@/types';

type Props = {
    estaciones: Pick<ParadaResumen, 'id_estacion' | 'nombre'>[];
};

const props = defineProps<Props>();

// Identificadores de las estaciones elegidas, en el orden del recorrido.
const paradas = defineModel<number[]>({ required: true });

const porAgregar = ref('');

// Estaciones que todavía no forman parte del recorrido.
const disponibles = computed(() =>
    props.estaciones.filter(
        (estacion) => !paradas.value.includes(estacion.id_estacion),
    ),
);

// Al elegir una estación se agrega al final del recorrido.
watch(porAgregar, (valor) => {
    if (valor) {
        paradas.value = [...paradas.value, Number(valor)];
        porAgregar.value = '';
    }
});

function nombreDe(idEstacion: number): string {
    return (
        props.estaciones.find((estacion) => estacion.id_estacion === idEstacion)
            ?.nombre ?? 'Estación no disponible'
    );
}

function rolDe(posicion: number): string {
    if (posicion === 0) {
        return 'Origen';
    }

    return posicion === paradas.value.length - 1
        ? 'Destino'
        : 'Parada intermedia';
}

// Intercambia una parada con la anterior (-1) o la siguiente (+1).
function mover(posicion: number, salto: -1 | 1): void {
    const orden = [...paradas.value];
    const destino = posicion + salto;

    [orden[posicion], orden[destino]] = [orden[destino], orden[posicion]];
    paradas.value = orden;
}

function quitar(posicion: number): void {
    paradas.value = paradas.value.filter((_, indice) => indice !== posicion);
}
</script>

<template>
    <div class="grid gap-2">
        <ol
            v-if="paradas.length"
            class="divide-y rounded-md border text-sm"
            data-test="paradas-de-la-ruta"
        >
            <li
                v-for="(idEstacion, posicion) in paradas"
                :key="idEstacion"
                class="flex items-center gap-3 px-3 py-2"
            >
                <span
                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold"
                >
                    {{ posicion + 1 }}
                </span>
                <span class="flex-1">
                    {{ nombreDe(idEstacion) }}
                    <span class="block text-xs text-muted-foreground">
                        {{ rolDe(posicion) }}
                    </span>
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="posicion === 0"
                    :aria-label="`Subir ${nombreDe(idEstacion)}`"
                    @click="mover(posicion, -1)"
                >
                    <ArrowUp class="size-3.5" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="posicion === paradas.length - 1"
                    :aria-label="`Bajar ${nombreDe(idEstacion)}`"
                    @click="mover(posicion, 1)"
                >
                    <ArrowDown class="size-3.5" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :aria-label="`Quitar ${nombreDe(idEstacion)}`"
                    @click="quitar(posicion)"
                >
                    <X class="size-3.5" />
                </Button>
            </li>
        </ol>
        <p v-else class="text-sm text-muted-foreground">
            Agrega las estaciones en el orden en que las recorre el tren.
        </p>

        <Select v-model="porAgregar">
            <SelectTrigger
                class="w-full"
                aria-label="Agregar estación al recorrido"
                data-test="agregar-parada"
            >
                <SelectValue placeholder="Agregar estación..." />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="estacion in disponibles"
                    :key="estacion.id_estacion"
                    :value="String(estacion.id_estacion)"
                >
                    {{ estacion.nombre }}
                </SelectItem>
                <p
                    v-if="disponibles.length === 0"
                    class="px-2 py-1.5 text-sm text-muted-foreground"
                >
                    No quedan estaciones por agregar.
                </p>
            </SelectContent>
        </Select>
    </div>
</template>
