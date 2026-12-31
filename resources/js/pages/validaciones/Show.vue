<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { watchEffect } from 'vue';
import { show as mostrarBoleto } from '@/actions/App/Http/Controllers/BoletoController';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/ValidacionAbordajeController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { BreadcrumbItem, ValidacionDetalle } from '@/types';

type Props = {
    validacion: ValidacionDetalle;
};

const props = defineProps<Props>();

// Actualiza las migas de pan con el identificador de la validación actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Validaciones', href: index() },
            {
                title: `Validación #${props.validacion.id_validacion}`,
                href: show(props.validacion.id_validacion),
            },
        ],
    });
});

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'medium',
    }).format(new Date(fecha));
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Validación #${validacion.id_validacion}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`Validación ${validacion.resultado.toLowerCase()}`"
                :description="`${validacion.estacion} · ${formatearFechaHora(validacion.fecha_hora_validacion)}`"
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
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Resultado</span>
                    <Badge variant="secondary">{{
                        validacion.resultado
                    }}</Badge>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Validado por</span>
                    <span>{{ validacion.usuario?.name ?? '—' }}</span>
                </div>
                <div
                    v-if="validacion.boleto"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground">Boleto</span>
                    <Link
                        :href="mostrarBoleto(validacion.boleto.id_boleto)"
                        class="font-mono underline-offset-4 hover:underline"
                    >
                        {{ validacion.boleto.codigo_boleto }}
                    </Link>
                </div>
                <div
                    v-if="validacion.boleto?.pasajero"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground">Pasajero</span>
                    <span>
                        {{ validacion.boleto.pasajero.nombre }}
                        {{ validacion.boleto.pasajero.apellido }}
                    </span>
                </div>
                <div
                    v-if="validacion.boleto?.reserva?.viaje?.ruta"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground">Viaje</span>
                    <span>
                        {{
                            validacion.boleto.reserva.viaje.ruta.estacion_origen
                        }}
                        →
                        {{
                            validacion.boleto.reserva.viaje.ruta
                                .estacion_destino
                        }}
                    </span>
                </div>
                <div v-if="validacion.observacion" class="sm:col-span-2">
                    <span class="text-muted-foreground">Observación</span>
                    <p class="mt-1">{{ validacion.observacion }}</p>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
