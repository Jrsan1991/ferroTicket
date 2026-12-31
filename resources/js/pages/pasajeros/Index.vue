<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Search, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import { index, show } from '@/actions/App/Http/Controllers/PasajeroController';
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
import { Input } from '@/components/ui/input';
import type { PasajeroDetalle } from '@/types';

type Props = {
    pasajeros: PasajeroDetalle[];
    puedeVerTodos: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pasajeros', href: index() }],
    },
});

const busqueda = ref('');

// Filtra los pasajeros por nombre, identificación y código de reserva.
const pasajerosFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    if (!termino) {
        return props.pasajeros;
    }

    return props.pasajeros.filter((pasajero) =>
        [
            `${pasajero.nombre} ${pasajero.apellido}`,
            pasajero.identificacion,
            pasajero.reserva?.codigo_reserva ?? '',
        ].some((campo) => campo.toLowerCase().includes(termino)),
    );
});
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Pasajeros" />

        <Heading
            title="Pasajeros"
            :description="
                puedeVerTodos
                    ? 'Pasajeros registrados en todas las reservas.'
                    : 'Pasajeros de tus reservas.'
            "
        />

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de pasajeros</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ pasajerosFiltrados.length }} de
                            {{ pasajeros.length }} pasajeros
                        </CardDescription>
                    </div>

                    <div class="relative w-full md:w-72">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="busqueda"
                            type="search"
                            placeholder="Buscar nombre, identificación o reserva..."
                            class="pl-9"
                            data-test="buscar-pasajeros-input"
                        />
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="pasajerosFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Users class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            pasajeros.length === 0
                                ? 'Aún no hay pasajeros registrados'
                                : 'No se encontraron pasajeros con ese término'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Pasajero</th>
                                <th class="px-4 py-3">Identificación</th>
                                <th class="px-4 py-3">Tipo</th>
                                <th class="px-4 py-3">Reserva</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="pasajero in pasajerosFiltrados"
                                :key="pasajero.id_pasajero"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-pasajero-${pasajero.id_pasajero}`"
                            >
                                <td
                                    class="px-4 py-3.5 align-middle font-medium"
                                >
                                    {{ pasajero.apellido }}
                                    {{ pasajero.nombre }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ pasajero.identificacion }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge variant="secondary">{{
                                        pasajero.tipo_pasajero
                                    }}</Badge>
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle font-mono text-xs"
                                >
                                    {{ pasajero.reserva?.codigo_reserva }}
                                </td>
                                <td class="px-4 py-3.5 text-right align-middle">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="show(pasajero.id_pasajero)"
                                            prefetch
                                            :data-test="`ver-pasajero-${pasajero.id_pasajero}`"
                                        >
                                            <Eye class="size-3.5" />
                                            <span>Ver</span>
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
