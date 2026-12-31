<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, Pencil } from '@lucide/vue';
import { ref, watchEffect } from 'vue';
import { show as mostrarBoleto } from '@/actions/App/Http/Controllers/BoletoController';
import {
    index,
    respaldo,
    show,
    update,
} from '@/actions/App/Http/Controllers/PasajeroController';
import { show as mostrarReserva } from '@/actions/App/Http/Controllers/ReservaController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { etiquetaCategoria, etiquetaDocumento } from '@/lib/compra';
import type { BreadcrumbItem, PasajeroDetalle } from '@/types';

type Props = {
    pasajero: PasajeroDetalle;
    puedeEditar: boolean;
};

const props = defineProps<Props>();

const dialogoAbierto = ref(false);

// Actualiza las migas de pan con el nombre del pasajero actual.
watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Pasajeros', href: index() },
            {
                title: `${props.pasajero.nombre} ${props.pasajero.apellido}`,
                href: show(props.pasajero.id_pasajero),
            },
        ],
    });
});

// Toma solo la parte de fecha (AAAA-MM-DD) de un valor ISO.
function soloFecha(fecha: string | null): string {
    return fecha ? fecha.slice(0, 10) : '';
}

// Formatea la fecha de nacimiento en español sin desfase de zona horaria.
function formatearFecha(fecha: string | null): string {
    if (!fecha) {
        return 'No registrada';
    }

    const [anio, mes, dia] = soloFecha(fecha).split('-').map(Number);

    return new Intl.DateTimeFormat('es-EC', { dateStyle: 'long' }).format(
        new Date(anio, mes - 1, dia),
    );
}

// Fecha máxima permitida (ayer) para cumplir la regla before:today.
const fechaMaximaNacimiento = (() => {
    const ayer = new Date();
    ayer.setDate(ayer.getDate() - 1);

    return ayer.toISOString().slice(0, 10);
})();
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`${pasajero.nombre} ${pasajero.apellido}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="`${pasajero.nombre} ${pasajero.apellido}`"
                :description="`Pasajero ${pasajero.tipo_pasajero}`"
            />
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="index()">
                        <ArrowLeft class="size-4" />
                        <span>Volver al listado</span>
                    </Link>
                </Button>
                <Button
                    v-if="puedeEditar"
                    size="sm"
                    data-test="editar-pasajero"
                    @click="dialogoAbierto = true"
                >
                    <Pencil class="size-4" />
                    <span>Corregir datos</span>
                </Button>
            </div>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Datos personales</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">
                        {{
                            etiquetaDocumento(
                                pasajero.tipo_documento ?? 'Cedula',
                            )
                        }}
                    </span>
                    <span>{{ pasajero.identificacion }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Tipo</span>
                    <Badge variant="secondary">{{
                        etiquetaCategoria(pasajero.tipo_pasajero)
                    }}</Badge>
                </div>
                <div
                    v-if="pasajero.tiene_respaldo"
                    class="flex justify-between sm:col-span-2"
                >
                    <span class="text-muted-foreground"
                        >Respaldo del descuento</span
                    >
                    <a
                        :href="respaldo.url(pasajero.id_pasajero)"
                        class="underline underline-offset-4"
                    >
                        Descargar documento
                    </a>
                </div>
                <div class="flex justify-between sm:col-span-2">
                    <span class="text-muted-foreground"
                        >Fecha de nacimiento</span
                    >
                    <span>{{ formatearFecha(pasajero.fecha_nacimiento) }}</span>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Reserva y boleto</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-3 text-sm">
                <div v-if="pasajero.reserva" class="flex justify-between">
                    <span class="text-muted-foreground">Reserva</span>
                    <Link
                        :href="mostrarReserva(pasajero.reserva.id_reserva)"
                        class="font-mono underline-offset-4 hover:underline"
                    >
                        {{ pasajero.reserva.codigo_reserva }}
                    </Link>
                </div>
                <div
                    v-if="pasajero.reserva?.viaje?.ruta"
                    class="flex justify-between"
                >
                    <span class="text-muted-foreground">Viaje</span>
                    <span>
                        {{ pasajero.reserva.viaje.ruta.estacion_origen }} →
                        {{ pasajero.reserva.viaje.ruta.estacion_destino }}
                    </span>
                </div>
                <div v-if="pasajero.boleto" class="flex justify-between">
                    <span class="text-muted-foreground">Boleto</span>
                    <span>
                        <Link
                            :href="mostrarBoleto(pasajero.boleto.id_boleto)"
                            class="font-mono underline-offset-4 hover:underline"
                        >
                            {{ pasajero.boleto.codigo_boleto }}
                        </Link>
                        <span class="ml-2 text-xs text-muted-foreground">{{
                            pasajero.boleto.estado_boleto
                        }}</span>
                    </span>
                </div>
            </CardContent>
        </Card>

        <!-- Diálogo para corregir los datos personales -->
        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="sm:max-w-lg">
                <Form
                    v-bind="update.form.put(pasajero.id_pasajero)"
                    :options="{ preserveScroll: true }"
                    class="space-y-6"
                    @success="dialogoAbierto = false"
                    v-slot="{ errors, processing }"
                >
                    <DialogHeader class="space-y-2">
                        <DialogTitle>Corregir datos del pasajero</DialogTitle>
                        <DialogDescription>
                            El tipo de pasajero no se puede cambiar porque
                            determinó la tarifa cobrada.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="pasajero-nombre">Nombre *</Label>
                            <Input
                                id="pasajero-nombre"
                                name="nombre"
                                :default-value="pasajero.nombre"
                                required
                                maxlength="60"
                            />
                            <InputError :message="errors.nombre" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="pasajero-apellido">Apellido *</Label>
                            <Input
                                id="pasajero-apellido"
                                name="apellido"
                                :default-value="pasajero.apellido"
                                required
                                maxlength="60"
                            />
                            <InputError :message="errors.apellido" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="pasajero-tipo-documento"
                                >Documento *</Label
                            >
                            <Select
                                name="tipo_documento"
                                :default-value="
                                    pasajero.tipo_documento ?? 'Cedula'
                                "
                            >
                                <SelectTrigger
                                    id="pasajero-tipo-documento"
                                    class="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="Cedula">
                                        Cédula
                                    </SelectItem>
                                    <SelectItem value="Pasaporte">
                                        Pasaporte
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="errors.tipo_documento" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="pasajero-identificacion"
                                >Número de documento *</Label
                            >
                            <Input
                                id="pasajero-identificacion"
                                name="identificacion"
                                :default-value="pasajero.identificacion"
                                required
                                maxlength="20"
                            />
                            <InputError :message="errors.identificacion" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="pasajero-nacimiento"
                                >Fecha de nacimiento</Label
                            >
                            <Input
                                id="pasajero-nacimiento"
                                name="fecha_nacimiento"
                                type="date"
                                :max="fechaMaximaNacimiento"
                                :default-value="
                                    soloFecha(pasajero.fecha_nacimiento)
                                "
                            />
                            <InputError :message="errors.fecha_nacimiento" />
                        </div>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cancelar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="processing"
                            data-test="guardar-pasajero"
                        >
                            {{ processing ? 'Guardando...' : 'Guardar' }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
