<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Plus, Trash2 } from '@lucide/vue';
import { computed, watch, watchEffect } from 'vue';
import {
    show as vagonesShow,
    update,
} from '@/actions/App/Http/Controllers/CapacidadViajeController';
import {
    index as viajesIndex,
    show as viajeShow,
} from '@/actions/App/Http/Controllers/ViajeController';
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
import type { VagonResumen, ViajeDetalle } from '@/types';

type Props = {
    viaje: ViajeDetalle;
    vagones: VagonResumen[];
    limites: { vagones: number; asientos: number };
};

const props = defineProps<Props>();

watchEffect(() => {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Viajes', href: viajesIndex() },
            { title: 'Vagones', href: vagonesShow(props.viaje.id_viaje) },
        ],
    });
});

const totales = computed(() =>
    props.vagones.reduce(
        (suma, vagon) => ({
            capacidad: suma.capacidad + vagon.capacidad,
            libres: suma.libres + vagon.libres,
            reservados: suma.reservados + vagon.reservados,
            vendidos: suma.vendidos + vagon.vendidos,
        }),
        { capacidad: 0, libres: 0, reservados: 0, vendidos: 0 },
    ),
);

function composicionActual() {
    return props.vagones.map((vagon) => ({
        numero: vagon.numero,
        capacidad: vagon.capacidad,
    }));
}

const formulario = useForm({ vagones: composicionActual() });

// Tras guardar, el formulario refleja la composición que quedó registrada.
watch(
    () => props.vagones,
    () => {
        formulario.vagones = composicionActual();
    },
);

const errores = computed(() => [
    ...new Set(Object.values(formulario.errors as Record<string, string>)),
]);

function agregarVagon(): void {
    const numero = Math.max(0, ...formulario.vagones.map((v) => v.numero)) + 1;

    formulario.vagones.push({ numero, capacidad: 40 });
}

function quitarVagon(posicion: number): void {
    formulario.vagones.splice(posicion, 1);
}

function guardar(): void {
    formulario.submit(update(props.viaje.id_viaje), { preserveScroll: true });
}

const COLORES = {
    Libre: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-300',
    Reservado:
        'border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/20 dark:text-amber-200',
    Vendido: 'border-sky-600 bg-sky-600 text-white',
};

const salida = computed(() =>
    new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(props.viaje.fecha_hora_salida)),
);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Vagones del viaje" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Capacidad por vagón"
                :description="`${viaje.ruta?.nombre ?? 'Viaje'} · salida ${salida} · ${viaje.convoy}`"
            />
            <Button variant="outline" as-child>
                <Link :href="viajeShow(viaje.id_viaje)">
                    <ArrowLeft class="size-4" />
                    <span>Volver al viaje</span>
                </Link>
            </Button>
        </div>

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div class="rounded-xl border p-4">
                <dt class="text-xs text-muted-foreground">Capacidad total</dt>
                <dd class="text-2xl font-bold" data-test="total-capacidad">
                    {{ totales.capacidad }}
                </dd>
            </div>
            <div class="rounded-xl border p-4">
                <dt class="text-xs text-muted-foreground">Libres</dt>
                <dd class="text-2xl font-bold" data-test="total-libres">
                    {{ totales.libres }}
                </dd>
            </div>
            <div class="rounded-xl border p-4">
                <dt class="text-xs text-muted-foreground">Reservados</dt>
                <dd class="text-2xl font-bold" data-test="total-reservados">
                    {{ totales.reservados }}
                </dd>
            </div>
            <div class="rounded-xl border p-4">
                <dt class="text-xs text-muted-foreground">Vendidos</dt>
                <dd class="text-2xl font-bold" data-test="total-vendidos">
                    {{ totales.vendidos }}
                </dd>
            </div>
        </dl>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card
                v-for="vagon in vagones"
                :key="vagon.numero"
                :data-test="`vagon-${vagon.numero}`"
            >
                <CardHeader>
                    <CardTitle class="text-base">
                        Vagón {{ vagon.numero }}
                    </CardTitle>
                    <CardDescription>
                        {{ vagon.capacidad }} asientos ·
                        {{ vagon.libres }} libres ·
                        {{ vagon.reservados }} reservados ·
                        {{ vagon.vendidos }} vendidos
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <ul class="grid grid-cols-8 gap-1 sm:grid-cols-10">
                        <li
                            v-for="asiento in vagon.asientos"
                            :key="asiento.numero"
                            :class="[
                                'rounded border py-1 text-center text-xs',
                                COLORES[asiento.estado],
                            ]"
                            :title="`Asiento ${asiento.numero}: ${asiento.estado}`"
                        >
                            {{ asiento.numero }}
                            <span class="sr-only">{{ asiento.estado }}</span>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Composición del tren</CardTitle>
                <CardDescription>
                    No se puede dejar un vagón con menos asientos que sus cupos
                    con boleto.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-4" @submit.prevent="guardar">
                    <div
                        v-for="(vagon, posicion) in formulario.vagones"
                        :key="vagon.numero"
                        class="flex items-end gap-3"
                    >
                        <div class="grid gap-1">
                            <Label :for="`capacidad-${vagon.numero}`">
                                Asientos del vagón {{ vagon.numero }}
                            </Label>
                            <Input
                                :id="`capacidad-${vagon.numero}`"
                                v-model.number="vagon.capacidad"
                                type="number"
                                min="1"
                                :max="limites.asientos"
                                required
                                class="w-40"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="formulario.vagones.length === 1"
                            :aria-label="`Quitar vagón ${vagon.numero}`"
                            @click="quitarVagon(posicion)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>

                    <InputError
                        v-for="error in errores"
                        :key="error"
                        :message="error"
                    />

                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="
                                formulario.vagones.length >= limites.vagones
                            "
                            data-test="agregar-vagon"
                            @click="agregarVagon"
                        >
                            <Plus class="size-4" />
                            <span>Agregar vagón</span>
                        </Button>
                        <Button
                            type="submit"
                            :disabled="formulario.processing"
                            data-test="guardar-vagones"
                        >
                            Guardar composición
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
