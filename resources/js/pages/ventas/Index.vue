<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show as mostrarReserva } from '@/actions/App/Http/Controllers/ReservaController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatearHora } from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import { taquilla } from '@/routes';
import { index } from '@/routes/ventas';

type VentaListada = {
    id_venta: number;
    id_reserva: number;
    canal: string;
    caja: string | null;
    metodo_pago: string | null;
    monto: string;
    estado: string;
    fecha_venta: string;
    reserva: {
        codigo_reserva: string;
        cantidad_pasajeros: number;
        viaje: {
            fecha_hora_salida: string;
            ruta: { estacion_origen: string; estacion_destino: string };
        };
    };
    operador: { name: string } | null;
};

type Props = {
    ventas: VentaListada[];
    filtros: { fecha: string; canal: string | null };
    canales: string[];
    puedeVender: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Ventas', href: index() }],
    },
});

const TODOS = 'todos';

function filtrar(filtros: { fecha?: string; canal?: string | null }): void {
    const nuevos = { ...props.filtros, ...filtros };

    router.get(
        index.url(),
        {
            fecha: nuevos.fecha,
            ...(nuevos.canal && { canal: nuevos.canal }),
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const canal = computed({
    get: () => props.filtros.canal ?? TODOS,
    set: (valor) => filtrar({ canal: valor === TODOS ? null : valor }),
});

// Los totales no cuentan las ventas anuladas.
const vigentes = computed(() =>
    props.ventas.filter((venta) => venta.estado === 'Registrada'),
);

const total = computed(() =>
    (
        vigentes.value.reduce(
            (suma, venta) => suma + Math.round(Number(venta.monto) * 100),
            0,
        ) / 100
    ).toFixed(2),
);
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-6xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head title="Ventas" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading
                title="Ventas"
                description="Ventas del día por todos los canales, con su caja y responsable."
            />
            <Button v-if="puedeVender" size="sm" as-child>
                <Link :href="taquilla()">Vender en taquilla</Link>
            </Button>
        </div>

        <div class="flex flex-wrap items-end gap-4">
            <div class="grid gap-2">
                <Label for="ventas-fecha">Fecha</Label>
                <Input
                    id="ventas-fecha"
                    type="date"
                    :model-value="filtros.fecha"
                    data-test="filtro-fecha-ventas"
                    @update:model-value="
                        (valor) => valor && filtrar({ fecha: String(valor) })
                    "
                />
            </div>
            <div class="grid gap-2">
                <Label for="ventas-canal">Canal</Label>
                <Select v-model="canal">
                    <SelectTrigger id="ventas-canal" class="w-40">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todos</SelectItem>
                        <SelectItem
                            v-for="opcion in canales"
                            :key="opcion"
                            :value="opcion"
                        >
                            {{ opcion }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <p class="ml-auto text-sm" role="status">
                {{ vigentes.length }}
                {{ vigentes.length === 1 ? 'venta' : 'ventas' }} ·
                <span class="text-lg font-semibold" data-test="total-ventas">
                    {{ formatearMoneda(total) }}
                </span>
            </p>
        </div>

        <Card>
            <CardContent class="overflow-x-auto p-0">
                <p
                    v-if="ventas.length === 0"
                    class="px-4 py-10 text-center text-sm text-muted-foreground"
                >
                    No hay ventas con esos filtros.
                </p>
                <table v-else class="w-full text-left text-sm">
                    <caption class="sr-only">
                        Ventas del día
                    </caption>
                    <thead
                        class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th scope="col" class="px-4 py-3">Hora</th>
                            <th scope="col" class="px-4 py-3">Orden</th>
                            <th scope="col" class="px-4 py-3">Viaje</th>
                            <th scope="col" class="px-4 py-3">Canal</th>
                            <th scope="col" class="px-4 py-3">Cobro</th>
                            <th scope="col" class="px-4 py-3">Responsable</th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Monto
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="venta in ventas" :key="venta.id_venta">
                            <td class="px-4 py-3">
                                {{ formatearHora(venta.fecha_venta) }}
                            </td>
                            <td class="px-4 py-3">
                                <Link
                                    :href="mostrarReserva(venta.id_reserva)"
                                    class="font-mono text-xs underline underline-offset-4"
                                >
                                    {{ venta.reserva.codigo_reserva }}
                                </Link>
                                <div class="text-xs text-muted-foreground">
                                    {{ venta.reserva.cantidad_pasajeros }}
                                    {{
                                        venta.reserva.cantidad_pasajeros === 1
                                            ? 'pasajero'
                                            : 'pasajeros'
                                    }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                {{ venta.reserva.viaje.ruta.estacion_origen }}
                                →
                                {{ venta.reserva.viaje.ruta.estacion_destino }}
                            </td>
                            <td class="px-4 py-3">
                                <Badge variant="secondary">
                                    {{ venta.canal }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3">
                                {{ venta.metodo_pago ?? '—' }}
                                <div class="text-xs text-muted-foreground">
                                    {{ venta.caja ?? 'Sin caja' }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                {{ venta.operador?.name ?? 'En línea' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                {{ formatearMoneda(venta.monto) }}
                                <div
                                    v-if="venta.estado !== 'Registrada'"
                                    class="text-xs text-red-600 dark:text-red-400"
                                >
                                    {{ venta.estado }}
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>
    </div>
</template>
