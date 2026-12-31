<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import {
    create,
    index,
    store,
} from '@/actions/App/Http/Controllers/ReservaController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ViajeReservable } from '@/types';

type Props = {
    viajes: ViajeReservable[];
    tiposPasajero: string[];
    maxPasajeros: number;
};

const props = defineProps<Props>();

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

type PasajeroFormulario = {
    nombre: string;
    apellido: string;
    identificacion: string;
    fecha_nacimiento: string;
    tipo_pasajero: string;
};

// Crea un pasajero vacío con el primer tipo de tarifa disponible.
function nuevoPasajero(): PasajeroFormulario {
    return {
        nombre: '',
        apellido: '',
        identificacion: '',
        fecha_nacimiento: '',
        tipo_pasajero: props.tiposPasajero[0] ?? 'Adulto',
    };
}

const formulario = useForm({
    id_viaje: '',
    pasajeros: [nuevoPasajero()],
});

const viajeSeleccionado = computed(() =>
    props.viajes.find((v) => String(v.id_viaje) === formulario.id_viaje),
);

// Permite agregar pasajeros mientras no se supere el máximo ni los asientos libres.
const limitePasajeros = computed(() =>
    Math.min(
        props.maxPasajeros,
        viajeSeleccionado.value?.asientos_disponibles ?? props.maxPasajeros,
    ),
);

// Agrega un nuevo pasajero al formulario.
function agregarPasajero(): void {
    if (formulario.pasajeros.length < limitePasajeros.value) {
        formulario.pasajeros.push(nuevoPasajero());
    }
}

// Quita el pasajero indicado conservando al menos uno.
function quitarPasajero(indice: number): void {
    if (formulario.pasajeros.length > 1) {
        formulario.pasajeros.splice(indice, 1);
    }
}

// Devuelve el mensaje de error de un campo anidado de un pasajero.
function errorPasajero(indice: number, campo: string): string | undefined {
    return (formulario.errors as Record<string, string>)[
        `pasajeros.${indice}.${campo}`
    ];
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Envía la reserva al servidor, omitiendo fechas de nacimiento vacías.
function guardar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            pasajeros: datos.pasajeros.map((pasajero) => ({
                ...pasajero,
                fecha_nacimiento: pasajero.fecha_nacimiento || null,
            })),
        }))
        .submit(store());
}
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
                description="Elige un viaje programado e ingresa los datos de cada pasajero."
            />

            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver al listado</span>
                </Link>
            </Button>
        </div>

        <form class="space-y-6" @submit.prevent="guardar">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Viaje</CardTitle>
                    <CardDescription>
                        Solo se muestran viajes programados con asientos
                        disponibles.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-2">
                    <Label for="id_viaje">Viaje *</Label>
                    <Select v-model="formulario.id_viaje">
                        <SelectTrigger id="id_viaje" data-test="select-viaje">
                            <SelectValue placeholder="Selecciona un viaje" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="viaje in viajes"
                                :key="viaje.id_viaje"
                                :value="String(viaje.id_viaje)"
                            >
                                {{ viaje.ruta.estacion_origen }} →
                                {{ viaje.ruta.estacion_destino }} ·
                                {{
                                    formatearFechaHora(viaje.fecha_hora_salida)
                                }}
                                · {{ viaje.asientos_disponibles }} asientos
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="viajes.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No hay viajes disponibles para reservar por ahora.
                    </p>
                    <InputError :message="formulario.errors.id_viaje" />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Pasajeros</CardTitle>
                    <CardDescription>
                        El monto se calcula con la tarifa vigente de cada tipo
                        de pasajero. Máximo {{ limitePasajeros }} por reserva.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div
                        v-for="(pasajero, indice) in formulario.pasajeros"
                        :key="indice"
                        class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
                        :data-test="`pasajero-${indice}`"
                    >
                        <div
                            class="flex items-center justify-between sm:col-span-2"
                        >
                            <span class="text-sm font-medium">
                                Pasajero {{ indice + 1 }}
                            </span>
                            <Button
                                v-if="formulario.pasajeros.length > 1"
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="quitarPasajero(indice)"
                            >
                                <Trash2 class="size-3.5" />
                                <span>Quitar</span>
                            </Button>
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`nombre-${indice}`">Nombre *</Label>
                            <Input
                                :id="`nombre-${indice}`"
                                v-model="pasajero.nombre"
                                required
                                maxlength="60"
                            />
                            <InputError
                                :message="errorPasajero(indice, 'nombre')"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`apellido-${indice}`"
                                >Apellido *</Label
                            >
                            <Input
                                :id="`apellido-${indice}`"
                                v-model="pasajero.apellido"
                                required
                                maxlength="60"
                            />
                            <InputError
                                :message="errorPasajero(indice, 'apellido')"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`identificacion-${indice}`"
                                >Identificación *</Label
                            >
                            <Input
                                :id="`identificacion-${indice}`"
                                v-model="pasajero.identificacion"
                                required
                                maxlength="20"
                            />
                            <InputError
                                :message="
                                    errorPasajero(indice, 'identificacion')
                                "
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`nacimiento-${indice}`"
                                >Fecha de nacimiento</Label
                            >
                            <Input
                                :id="`nacimiento-${indice}`"
                                v-model="pasajero.fecha_nacimiento"
                                type="date"
                            />
                            <InputError
                                :message="
                                    errorPasajero(indice, 'fecha_nacimiento')
                                "
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label>Tipo de pasajero *</Label>
                            <Select v-model="pasajero.tipo_pasajero">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="tipo in tiposPasajero"
                                        :key="tipo"
                                        :value="tipo"
                                    >
                                        {{ tipo }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="
                                    errorPasajero(indice, 'tipo_pasajero')
                                "
                            />
                        </div>
                    </div>

                    <InputError :message="formulario.errors.pasajeros" />

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="
                            formulario.pasajeros.length >= limitePasajeros
                        "
                        data-test="agregar-pasajero"
                        @click="agregarPasajero"
                    >
                        <Plus class="size-4" />
                        <span>Agregar pasajero</span>
                    </Button>
                </CardContent>
            </Card>

            <div class="flex justify-end">
                <Button
                    type="submit"
                    :disabled="formulario.processing || !formulario.id_viaje"
                    data-test="crear-reserva"
                >
                    {{
                        formulario.processing
                            ? 'Reservando...'
                            : 'Crear reserva'
                    }}
                </Button>
            </div>
        </form>
    </div>
</template>
