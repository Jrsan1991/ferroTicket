<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, ClipboardList, Plus } from '@lucide/vue';
import { watchEffect } from 'vue';
import { create } from '@/actions/App/Http/Controllers/ReservaController';
import { show as mostrarRuta } from '@/actions/App/Http/Controllers/RutaFerroviariaController';
import { index, show } from '@/actions/App/Http/Controllers/ViajeController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { manifiesto } from '@/routes/viajes';
import type { BreadcrumbItem, ViajeDetalle } from '@/types';

type Props = {
    viaje: ViajeDetalle;
    puedeReservar: boolean;
    puedeVerManifiesto: boolean;
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el identificador del viaje actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Viajes', href: index() },
            {
                title: `Viaje #${props.viaje.id_viaje}`,
                href: show(props.viaje.id_viaje),
            },
        ],
    });
});

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string | null): string {
    if (!fecha) {
        return 'Sin definir';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Formatea un valor monetario en dólares estadounidenses.
function formatearMoneda(valor: string): string {
    return new Intl.NumberFormat('es-EC', {
        style: 'currency',
        currency: 'USD',
    }).format(Number.parseFloat(valor));
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Viaje #${viaje.id_viaje}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`${viaje.ruta?.estacion_origen} → ${viaje.ruta?.estacion_destino}`"
                :description="`Salida ${formatearFechaHora(viaje.fecha_hora_salida)}`"
            />
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="index()">
                        <ArrowLeft class="size-4" />
                        <span>Volver al listado</span>
                    </Link>
                </Button>
                <Button
                    v-if="puedeVerManifiesto"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="manifiesto(viaje.id_viaje)"
                        data-test="ver-manifiesto"
                    >
                        <ClipboardList class="size-4" />
                        <span>Manifiesto</span>
                    </Link>
                </Button>
                <Button v-if="puedeReservar" size="sm" as-child>
                    <Link :href="create()" data-test="reservar-viaje">
                        <Plus class="size-4" />
                        <span>Reservar</span>
                    </Link>
                </Button>
            </div>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Detalle del viaje</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Estado</span>
                    <Badge variant="secondary">{{ viaje.estado_viaje }}</Badge>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Precio base</span>
                    <span>{{ formatearMoneda(viaje.precio_base) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Salida</span>
                    <span>{{
                        formatearFechaHora(viaje.fecha_hora_salida)
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Llegada</span>
                    <span>{{
                        formatearFechaHora(viaje.fecha_hora_llegada)
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Asientos</span>
                    <span>
                        {{ viaje.asientos_disponibles }} disponibles de
                        {{ viaje.capacidad_total }}
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Reservas</span>
                    <span>{{ viaje.reservas_count ?? 0 }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Convoy</span>
                    <span>{{ viaje.convoy }}</span>
                </div>
                <div
                    v-if="viaje.ruta"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground">Ruta</span>
                    <Link
                        :href="mostrarRuta(viaje.ruta.id_ruta)"
                        class="underline-offset-4 hover:underline"
                    >
                        {{ viaje.ruta.codigo_ruta }} · {{ viaje.ruta.nombre }}
                    </Link>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
