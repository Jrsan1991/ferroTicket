<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { clasesEstadoViaje } from '@/lib/viajes';
import type { ViajeDetalle } from '@/types';

type Props = {
    viajes: ViajeDetalle[];
    vista: 'semana' | 'mes';
};

const props = defineProps<Props>();

const emit = defineEmits<{ seleccionar: [viaje: ViajeDetalle] }>();

const NOMBRES_DE_DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

// Día que determina la semana o el mes en pantalla.
const referencia = ref(new Date());

function claveDe(fecha: Date): string {
    return `${fecha.getFullYear()}-${fecha.getMonth()}-${fecha.getDate()}`;
}

function inicioDeSemana(fecha: Date): Date {
    const inicio = new Date(
        fecha.getFullYear(),
        fecha.getMonth(),
        fecha.getDate(),
    );
    inicio.setDate(inicio.getDate() - ((inicio.getDay() + 6) % 7));

    return inicio;
}

// Los 7 días de la semana, o las 6 semanas que cubren el mes.
const dias = computed(() => {
    const inicio = inicioDeSemana(
        props.vista === 'semana'
            ? referencia.value
            : new Date(
                  referencia.value.getFullYear(),
                  referencia.value.getMonth(),
                  1,
              ),
    );

    return Array.from(
        { length: props.vista === 'semana' ? 7 : 42 },
        (_, indice) =>
            new Date(
                inicio.getFullYear(),
                inicio.getMonth(),
                inicio.getDate() + indice,
            ),
    );
});

const viajesPorDia = computed(() => {
    const grupos = new Map<string, ViajeDetalle[]>();

    for (const viaje of props.viajes) {
        const clave = claveDe(new Date(viaje.fecha_hora_salida));
        grupos.set(clave, [...(grupos.get(clave) ?? []), viaje]);
    }

    return grupos;
});

const titulo = computed(() => {
    if (props.vista === 'mes') {
        return new Intl.DateTimeFormat('es-EC', {
            month: 'long',
            year: 'numeric',
        }).format(referencia.value);
    }

    const formato = new Intl.DateTimeFormat('es-EC', { dateStyle: 'medium' });

    return `${formato.format(dias.value[0])} – ${formato.format(dias.value[6])}`;
});

function desplazar(salto: -1 | 1): void {
    const fecha = referencia.value;

    referencia.value =
        props.vista === 'semana'
            ? new Date(
                  fecha.getFullYear(),
                  fecha.getMonth(),
                  fecha.getDate() + 7 * salto,
              )
            : new Date(fecha.getFullYear(), fecha.getMonth() + salto, 1);
}

function irAHoy(): void {
    referencia.value = new Date();
}

function hora(fecha: string | null): string {
    return fecha
        ? new Intl.DateTimeFormat('es-EC', {
              hour: '2-digit',
              minute: '2-digit',
              hourCycle: 'h23',
          }).format(new Date(fecha))
        : '—';
}

function fueraDelMes(dia: Date): boolean {
    return (
        props.vista === 'mes' && dia.getMonth() !== referencia.value.getMonth()
    );
}
</script>

<template>
    <div class="flex flex-col gap-3 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p
                class="font-medium first-letter:uppercase"
                data-test="calendario-titulo"
            >
                {{ titulo }}
            </p>
            <div class="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    aria-label="Anterior"
                    data-test="calendario-anterior"
                    @click="desplazar(-1)"
                >
                    <ChevronLeft class="size-4" />
                </Button>
                <Button variant="outline" size="sm" @click="irAHoy">Hoy</Button>
                <Button
                    variant="outline"
                    size="sm"
                    aria-label="Siguiente"
                    data-test="calendario-siguiente"
                    @click="desplazar(1)"
                >
                    <ChevronRight class="size-4" />
                </Button>
            </div>
        </div>

        <div
            class="hidden grid-cols-7 gap-1 text-xs font-medium text-muted-foreground uppercase sm:grid"
        >
            <span v-for="nombre in NOMBRES_DE_DIAS" :key="nombre" class="px-2">
                {{ nombre }}
            </span>
        </div>

        <div class="grid grid-cols-1 gap-1 sm:grid-cols-7">
            <div
                v-for="(dia, indice) in dias"
                :key="claveDe(dia)"
                :class="[
                    'min-h-24 flex-col gap-1 rounded-md border p-1.5',
                    fueraDelMes(dia) ? 'bg-muted/30 opacity-60' : '',
                    claveDe(dia) === claveDe(new Date())
                        ? 'border-primary'
                        : '',
                    viajesPorDia.has(claveDe(dia)) ? 'flex' : 'hidden sm:flex',
                ]"
            >
                <span class="text-xs font-semibold text-muted-foreground">
                    <span class="sm:hidden">
                        {{ NOMBRES_DE_DIAS[indice % 7] }}
                    </span>
                    {{ dia.getDate() }}
                </span>

                <button
                    v-for="viaje in viajesPorDia.get(claveDe(dia)) ?? []"
                    :key="viaje.id_viaje"
                    type="button"
                    :class="[
                        'rounded border px-1.5 py-1 text-left text-xs leading-tight hover:opacity-80',
                        clasesEstadoViaje(viaje.estado_viaje),
                    ]"
                    :title="`${viaje.ruta?.nombre ?? 'Ruta'} · ${viaje.convoy}`"
                    :data-test="`calendario-viaje-${viaje.id_viaje}`"
                    @click="emit('seleccionar', viaje)"
                >
                    <span class="block font-semibold">
                        {{ hora(viaje.fecha_hora_salida) }} –
                        {{ hora(viaje.fecha_hora_llegada) }}
                    </span>
                    <span class="block truncate">
                        {{ viaje.ruta?.codigo_ruta }} · {{ viaje.convoy }}
                    </span>
                    <span class="block">{{ viaje.estado_viaje }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
