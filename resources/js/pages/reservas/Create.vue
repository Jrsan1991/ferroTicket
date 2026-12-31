<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, TrainFront } from '@lucide/vue';
import { show as comprar } from '@/actions/App/Http/Controllers/CompraController';
import {
    create,
    index,
} from '@/actions/App/Http/Controllers/ReservaController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatearFechaHora } from '@/lib/compra';
import type { ViajeReservable } from '@/types';

type Props = {
    viajes: (ViajeReservable & { cupos_libres: number })[];
};

defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Reservas',
                href: index(),
            },
            {
                title: 'Nueva reserva',
                href: create(),
            },
        ],
    },
});

usePoll(15000, { only: ['viajes'] });
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head title="Nueva reserva" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Nueva reserva"
                description="Elige un viaje; en el siguiente paso escoges los asientos y registras a los pasajeros."
            />

            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver al listado</span>
                </Link>
            </Button>
        </div>

        <p
            v-if="viajes.length === 0"
            class="rounded-xl border px-6 py-14 text-center text-muted-foreground"
        >
            No hay viajes disponibles para reservar por ahora.
        </p>

        <ul v-else class="space-y-3">
            <li v-for="viaje in viajes" :key="viaje.id_viaje">
                <Card :data-test="`viaje-${viaje.id_viaje}`">
                    <CardContent
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="flex items-start gap-3">
                            <TrainFront
                                class="mt-0.5 size-5 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <div class="text-sm">
                                <p class="font-medium">
                                    {{ viaje.ruta.estacion_origen }} →
                                    {{ viaje.ruta.estacion_destino }}
                                </p>
                                <p class="text-muted-foreground">
                                    {{
                                        formatearFechaHora(
                                            viaje.fecha_hora_salida,
                                        )
                                    }}
                                </p>
                                <p class="text-muted-foreground">
                                    {{ viaje.cupos_libres }} asientos libres
                                </p>
                            </div>
                        </div>
                        <Button
                            v-if="viaje.cupos_libres > 0"
                            size="sm"
                            as-child
                        >
                            <Link :href="comprar(viaje.id_viaje)">
                                Elegir asientos
                            </Link>
                        </Button>
                        <Button v-else size="sm" disabled>Sin cupos</Button>
                    </CardContent>
                </Card>
            </li>
        </ul>
    </div>
</template>
