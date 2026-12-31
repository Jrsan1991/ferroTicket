<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { watchEffect } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/IncidenciaOperativaController';
import { show as mostrarViaje } from '@/actions/App/Http/Controllers/ViajeController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { BreadcrumbItem, Incidencia } from '@/types';

type Props = {
    incidencia: Incidencia;
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el identificador de la incidencia actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Incidencias', href: index() },
            {
                title: `Incidencia #${props.incidencia.id_incidencia}`,
                href: show(props.incidencia.id_incidencia),
            },
        ],
    });
});

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string | null): string {
    if (!fecha) {
        return 'Pendiente';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Incidencia #${incidencia.id_incidencia}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`Incidencia de tipo ${incidencia.tipo_incidencia}`"
                :description="`Reportada el ${formatearFechaHora(incidencia.fecha_reporte)}`"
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
                <CardTitle class="text-base">Detalle</CardTitle>
            </CardHeader>
            <CardContent class="space-y-4 text-sm">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">Estado</span>
                        <Badge variant="secondary">{{
                            incidencia.estado_incidencia
                        }}</Badge>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">Gravedad</span>
                        <Badge variant="secondary">{{
                            incidencia.nivel_gravedad
                        }}</Badge>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">Reportada por</span>
                        <span>{{ incidencia.usuario?.name ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">Resolución</span>
                        <span>{{
                            formatearFechaHora(incidencia.fecha_resolucion)
                        }}</span>
                    </div>
                    <div
                        v-if="incidencia.viaje?.ruta"
                        class="flex justify-between sm:col-span-2"
                    >
                        <span class="text-muted-foreground">Viaje</span>
                        <Link
                            :href="mostrarViaje(incidencia.viaje.id_viaje)"
                            class="underline-offset-4 hover:underline"
                        >
                            {{ incidencia.viaje.ruta.estacion_origen }} →
                            {{ incidencia.viaje.ruta.estacion_destino }} ·
                            {{
                                formatearFechaHora(
                                    incidencia.viaje.fecha_hora_salida,
                                )
                            }}
                        </Link>
                    </div>
                </div>
                <p class="border-t pt-4 whitespace-pre-line">
                    {{ incidencia.descripcion }}
                </p>
            </CardContent>
        </Card>
    </div>
</template>
