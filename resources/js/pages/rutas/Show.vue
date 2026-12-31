<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, MapPin } from '@lucide/vue';
import { watchEffect } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/RutaFerroviariaController';
import { show as mostrarViaje } from '@/actions/App/Http/Controllers/ViajeController';
import EstadoAtractivoBadge from '@/components/EstadoAtractivoBadge.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { BreadcrumbItem, RutaDetalle } from '@/types';

type Props = {
    ruta: RutaDetalle;
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el nombre de la ruta actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Rutas', href: index() },
            { title: props.ruta.nombre, href: show(props.ruta.id_ruta) },
        ],
    });
});

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-5xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Ruta ${ruta.nombre}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="ruta.nombre"
                :description="`${ruta.codigo_ruta} · ${ruta.estacion_origen} → ${ruta.estacion_destino}`"
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver al listado</span>
                </Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Información</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Estado</span>
                    <Badge variant="secondary">{{ ruta.estado_ruta }}</Badge>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Distancia</span>
                    <span>{{ ruta.distancia_km }} km</span>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Recorrido</CardTitle>
                <CardDescription>
                    Estaciones en el orden en que las visita el tren.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <ol class="grid gap-3 text-sm" data-test="recorrido">
                    <li
                        v-for="(parada, posicion) in ruta.paradas"
                        :key="parada.id_estacion"
                        class="flex items-center gap-3"
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold"
                        >
                            {{ posicion + 1 }}
                        </span>
                        <span>
                            {{ parada.nombre }}
                            <span
                                v-if="parada.referencia"
                                class="block text-xs text-muted-foreground"
                            >
                                {{ parada.referencia }}
                            </span>
                        </span>
                    </li>
                </ol>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Próximos viajes</CardTitle>
            </CardHeader>
            <CardContent>
                <p
                    v-if="!ruta.viajes?.length"
                    class="text-sm text-muted-foreground"
                >
                    No hay viajes próximos programados en esta ruta.
                </p>
                <ul v-else class="divide-y text-sm">
                    <li
                        v-for="viaje in ruta.viajes"
                        :key="viaje.id_viaje"
                        class="flex items-center justify-between py-2"
                    >
                        <Link
                            :href="mostrarViaje(viaje.id_viaje)"
                            class="underline-offset-4 hover:underline"
                        >
                            {{ formatearFechaHora(viaje.fecha_hora_salida) }}
                        </Link>
                        <span class="text-muted-foreground">
                            {{ viaje.asientos_disponibles }} /
                            {{ viaje.capacidad_total }} asientos ·
                            {{ viaje.estado_viaje }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <MapPin class="size-4" />
                    Atractivos turísticos
                </CardTitle>
                <CardDescription>
                    Emprendimientos y puntos de interés a lo largo de la ruta.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <p
                    v-if="!ruta.atractivos?.length"
                    class="text-sm text-muted-foreground"
                >
                    Esta ruta aún no tiene atractivos registrados.
                </p>
                <ul v-else class="divide-y text-sm">
                    <li
                        v-for="atractivo in ruta.atractivos"
                        :key="atractivo.id_atractivo"
                        class="py-2"
                    >
                        <div class="flex items-center gap-2 font-medium">
                            {{ atractivo.nombre_emprendimiento }}
                            <EstadoAtractivoBadge
                                v-if="atractivo.estado !== 'Autorizado'"
                                :estado="atractivo.estado"
                            />
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{ atractivo.categoria }}
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
