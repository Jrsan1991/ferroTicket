<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { ref, watchEffect } from 'vue';
import { show as mostrarBoleto } from '@/actions/App/Http/Controllers/BoletoController';
import {
    index,
    reembolsar,
    show,
} from '@/actions/App/Http/Controllers/IncidenciaOperativaController';
import { show as mostrarViaje } from '@/actions/App/Http/Controllers/ViajeController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { etiquetaContingencia } from '@/lib/incidencias';
import type { BreadcrumbItem, Incidencia, OrdenAfectada } from '@/types';

type Props = {
    incidencia: Incidencia;
    ordenes: OrdenAfectada[];
    permisos: { reembolsar: boolean; verBoletos: boolean };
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

const ordenPorDevolver = ref<OrdenAfectada | null>(null);
const devolucion = useForm({ id_reserva: 0 });

function pedirConfirmacion(orden: OrdenAfectada): void {
    devolucion.clearErrors();
    devolucion.id_reserva = orden.id_reserva;
    ordenPorDevolver.value = orden;
}

function devolver(): void {
    devolucion.submit(reembolsar(props.incidencia.id_incidencia), {
        preserveScroll: true,
        onSuccess: () => {
            ordenPorDevolver.value = null;
        },
    });
}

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
                <CardTitle class="flex flex-wrap items-center gap-2 text-base">
                    Detalle
                    <Badge
                        v-if="etiquetaContingencia(incidencia)"
                        variant="destructive"
                    >
                        {{ etiquetaContingencia(incidencia) }}
                    </Badge>
                </CardTitle>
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
                <p
                    v-if="incidencia.acciones"
                    class="whitespace-pre-line text-muted-foreground"
                >
                    Acciones: {{ incidencia.acciones }}
                </p>
            </CardContent>
        </Card>

        <Card v-if="ordenes.length > 0">
            <CardHeader>
                <CardTitle class="text-base">Pasajeros afectados</CardTitle>
                <CardDescription>
                    {{ ordenes.length }} orden(es) con boletos para este viaje.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3 text-sm">
                <article
                    v-for="orden in ordenes"
                    :key="orden.id_reserva"
                    class="rounded-lg border p-3"
                    :data-test="`orden-${orden.id_reserva}`"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="font-medium">
                            Orden {{ orden.codigo_reserva }}
                            <span class="font-normal text-muted-foreground">
                                {{ orden.contacto ?? 'Sin correo' }}
                                <template v-if="!orden.contacto">
                                    · {{ orden.telefono ?? 'sin teléfono' }}
                                </template>
                            </span>
                        </p>
                        <Button
                            v-if="permisos.reembolsar && orden.por_devolver"
                            variant="outline"
                            size="sm"
                            :data-test="`devolver-${orden.id_reserva}`"
                            @click="pedirConfirmacion(orden)"
                        >
                            Anular y devolver
                        </Button>
                    </div>
                    <ul class="mt-2 space-y-1">
                        <li
                            v-for="boleto in orden.boletos"
                            :key="boleto.id_boleto"
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span>
                                {{ boleto.pasajero }} ·
                                <Link
                                    v-if="permisos.verBoletos"
                                    :href="mostrarBoleto(boleto.id_boleto)"
                                    class="underline underline-offset-4"
                                >
                                    {{ boleto.codigo_boleto }}
                                </Link>
                                <template v-else>
                                    {{ boleto.codigo_boleto }}
                                </template>
                            </span>
                            <Badge variant="secondary">
                                {{ boleto.estado_boleto }}
                            </Badge>
                        </li>
                    </ul>
                </article>
            </CardContent>
        </Card>

        <Dialog
            :open="ordenPorDevolver !== null"
            @update:open="ordenPorDevolver = $event ? ordenPorDevolver : null"
        >
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>
                        ¿Devolver la orden
                        {{ ordenPorDevolver?.codigo_reserva }}?
                    </DialogTitle>
                    <DialogDescription>
                        Se anularán sus boletos de este viaje y la devolución
                        quedará pendiente de autorización en Finanzas. No se
                        puede deshacer.
                    </DialogDescription>
                </DialogHeader>
                <InputError :message="devolucion.errors.id_reserva" />
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancelar</Button
                        >
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="devolucion.processing"
                        data-test="confirmar-devolucion"
                        @click="devolver"
                    >
                        {{
                            devolucion.processing
                                ? 'Anulando...'
                                : 'Anular y devolver'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
