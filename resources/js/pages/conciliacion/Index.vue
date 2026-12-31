<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { reintentar } from '@/actions/App/Http/Controllers/FacturaController';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/ReembolsoController';
import { show as mostrarReserva } from '@/actions/App/Http/Controllers/ReservaController';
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
import { formatearMoneda } from '@/lib/vigencia';
import { index as conciliacion } from '@/routes/conciliacion';

type Transaccion = {
    id_transaccion: number;
    referencia: string;
    autorizacion: string | null;
    codigo_reserva: string;
    id_reserva: number;
    monto: string;
    estado: string;
    fecha: string | null;
    factura: string | null;
    cuadre:
        | 'Conciliado'
        | 'Por devolver'
        | 'Devuelto en parte'
        | 'Devuelto'
        | 'Revisar'
        | null;
};

type Devolucion = {
    id_reembolso: number;
    codigo_reserva: string;
    id_reserva: number;
    monto: string;
    motivo: string;
    estado: 'Pendiente' | 'Procesado' | 'Rechazado';
    en_linea: boolean;
    cobro: string | null;
    referencia: string | null;
    resuelto_por: string | null;
    fecha: string | null;
};

type FacturaPendiente = {
    id_factura: number;
    numero: string;
    codigo_reserva: string;
    estado: string;
    intentos: number;
    mensaje: string | null;
    importe_total: string;
    proximo_intento_en: string | null;
};

type Props = {
    filtros: {
        desde?: string;
        hasta?: string;
        cobro?: string;
        devolucion?: string;
        buscar?: string;
    };
    resumen: {
        cobrado_en_linea: string;
        cobrado_en_caja: string;
        devuelto: string;
        por_devolver: string;
    };
    transacciones: Transaccion[];
    reembolsos: Devolucion[];
    facturas: FacturaPendiente[];
    permisos: { solicitar: boolean; autorizar: boolean; reintentar: boolean };
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Conciliación', href: conciliacion() }],
    },
});

const TODOS = 'TODOS';

const filtro = reactive({
    desde: props.filtros.desde ?? '',
    hasta: props.filtros.hasta ?? '',
    cobro: props.filtros.cobro ?? TODOS,
    devolucion: props.filtros.devolucion ?? TODOS,
    buscar: props.filtros.buscar ?? '',
});

function filtrar(): void {
    const activos = Object.fromEntries(
        Object.entries(filtro).filter(
            ([, valor]) => valor !== '' && valor !== TODOS,
        ),
    );

    router.get(conciliacion.url(), activos, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function limpiar(): void {
    Object.assign(filtro, {
        desde: '',
        hasta: '',
        cobro: TODOS,
        devolucion: TODOS,
        buscar: '',
    });
    filtrar();
}

const solicitud = useForm({ codigo_reserva: '', monto: '', motivo: '' });

function solicitar(): void {
    solicitud.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => solicitud.reset(),
    });
}

const porResolver = ref<Devolucion | null>(null);
const resolucion = useForm({
    aprobar: true,
    referencia: '',
    observacion: '',
});

function abrirResolucion(devolucion: Devolucion, aprobar: boolean): void {
    resolucion.reset();
    resolucion.clearErrors();
    resolucion.aprobar = aprobar;
    porResolver.value = devolucion;
}

// Al cerrar el diálogo se olvida la devolución elegida.
const dialogoAbierto = computed({
    get: () => porResolver.value !== null,
    set: (abierto) => {
        if (!abierto) {
            porResolver.value = null;
        }
    },
});

function resolver(): void {
    if (porResolver.value === null) {
        return;
    }

    resolucion.put(update.url(porResolver.value.id_reembolso), {
        preserveScroll: true,
        onSuccess: () => (porResolver.value = null),
    });
}

const reenviando = ref<number | null>(null);

function reenviar(factura: FacturaPendiente): void {
    router.post(
        reintentar.url(factura.id_factura),
        {},
        {
            preserveScroll: true,
            onStart: () => (reenviando.value = factura.id_factura),
            onFinish: () => (reenviando.value = null),
        },
    );
}

function fecha(valor: string | null): string {
    if (!valor) {
        return '—';
    }

    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: 'America/Guayaquil',
    }).format(new Date(valor));
}

function clasesCuadre(cuadre: Transaccion['cuadre']): string {
    switch (cuadre) {
        case 'Conciliado':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
        case 'Devuelto':
        case 'Devuelto en parte':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'Por devolver':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
        default:
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
    }
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Conciliación" />

        <Heading
            title="Conciliación y devoluciones"
            description="Cobros en línea, su cuadre con los pagos, devoluciones y facturas sin autorizar."
        />

        <form
            class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6"
            @submit.prevent="filtrar"
        >
            <div class="grid gap-1.5">
                <Label for="filtro-desde">Desde</Label>
                <Input id="filtro-desde" v-model="filtro.desde" type="date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="filtro-hasta">Hasta</Label>
                <Input id="filtro-hasta" v-model="filtro.hasta" type="date" />
            </div>
            <div class="grid gap-1.5">
                <Label for="filtro-cobro">Cobro</Label>
                <Select v-model="filtro.cobro">
                    <SelectTrigger id="filtro-cobro" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todos</SelectItem>
                        <SelectItem value="Aprobada">Aprobados</SelectItem>
                        <SelectItem value="Rechazada">Rechazados</SelectItem>
                        <SelectItem value="Iniciada">En curso</SelectItem>
                        <SelectItem value="Abandonada">Abandonados</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-1.5">
                <Label for="filtro-devolucion">Devolución</Label>
                <Select v-model="filtro.devolucion">
                    <SelectTrigger id="filtro-devolucion" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todas</SelectItem>
                        <SelectItem value="Pendiente">Pendientes</SelectItem>
                        <SelectItem value="Procesado">Procesadas</SelectItem>
                        <SelectItem value="Rechazado">Rechazadas</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-1.5">
                <Label for="filtro-buscar">Buscar</Label>
                <Input
                    id="filtro-buscar"
                    v-model="filtro.buscar"
                    placeholder="Reserva o referencia"
                    maxlength="80"
                />
            </div>
            <div class="flex items-end gap-2">
                <Button type="submit">Filtrar</Button>
                <Button type="button" variant="ghost" @click="limpiar">
                    Limpiar
                </Button>
            </div>
        </form>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card
                v-for="total in [
                    ['Cobrado en línea', resumen.cobrado_en_linea],
                    ['Cobrado en caja', resumen.cobrado_en_caja],
                    ['Devuelto', resumen.devuelto],
                    ['Por devolver', resumen.por_devolver],
                ]"
                :key="total[0]"
                class="py-4"
            >
                <CardHeader class="pb-2">
                    <CardDescription>{{ total[0] }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold">
                        {{ formatearMoneda(total[1]) }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Cobros en línea</CardTitle>
                <CardDescription>
                    «Revisar» señala un cobro aprobado que no cuadra con su pago
                    o con el estado de la orden.
                </CardDescription>
            </CardHeader>
            <CardContent class="overflow-x-auto p-0">
                <p
                    v-if="transacciones.length === 0"
                    class="px-6 pb-4 text-sm text-muted-foreground"
                >
                    No hay cobros en línea con estos filtros.
                </p>
                <table v-else class="w-full text-left text-sm">
                    <thead
                        class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Fecha</th>
                            <th class="px-4 py-3">Reserva</th>
                            <th class="px-4 py-3">Referencia</th>
                            <th class="px-4 py-3">Monto</th>
                            <th class="px-4 py-3">Cobro</th>
                            <th class="px-4 py-3">Cuadre</th>
                            <th class="px-4 py-3">Factura</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="transaccion in transacciones"
                            :key="transaccion.id_transaccion"
                        >
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ fecha(transaccion.fecha) }}
                            </td>
                            <td class="px-4 py-3">
                                <Link
                                    :href="
                                        mostrarReserva(transaccion.id_reserva)
                                    "
                                    class="font-mono text-xs underline underline-offset-4"
                                >
                                    {{ transaccion.codigo_reserva }}
                                </Link>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                {{ transaccion.referencia }}
                                <span
                                    v-if="transaccion.autorizacion"
                                    class="block text-muted-foreground"
                                >
                                    {{ transaccion.autorizacion }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ formatearMoneda(transaccion.monto) }}
                            </td>
                            <td class="px-4 py-3">{{ transaccion.estado }}</td>
                            <td class="px-4 py-3">
                                <Badge
                                    v-if="transaccion.cuadre"
                                    variant="outline"
                                    :class="clasesCuadre(transaccion.cuadre)"
                                >
                                    {{ transaccion.cuadre }}
                                </Badge>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-3">
                                {{ transaccion.factura ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Devoluciones</CardTitle>
                <CardDescription>
                    Se piden aquí o al cancelar una orden pagada, y se autorizan
                    una por una.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4 p-0">
                <form
                    v-if="permisos.solicitar"
                    class="grid gap-3 px-6 sm:grid-cols-[1fr_8rem_2fr_auto]"
                    @submit.prevent="solicitar"
                >
                    <div class="grid content-start gap-1.5">
                        <Label for="devolucion-reserva"
                            >Código de reserva</Label
                        >
                        <Input
                            id="devolucion-reserva"
                            v-model="solicitud.codigo_reserva"
                            required
                            class="font-mono"
                            data-test="devolucion-reserva"
                        />
                        <InputError
                            :message="solicitud.errors.codigo_reserva"
                        />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="devolucion-monto">Monto (USD)</Label>
                        <Input
                            id="devolucion-monto"
                            v-model="solicitud.monto"
                            required
                            type="number"
                            min="0.01"
                            step="0.01"
                            inputmode="decimal"
                        />
                        <InputError :message="solicitud.errors.monto" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="devolucion-motivo">Motivo</Label>
                        <Input
                            id="devolucion-motivo"
                            v-model="solicitud.motivo"
                            required
                            maxlength="200"
                        />
                        <InputError :message="solicitud.errors.motivo" />
                    </div>
                    <div class="flex items-start pt-5">
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="solicitud.processing"
                            data-test="pedir-devolucion"
                        >
                            Pedir devolución
                        </Button>
                    </div>
                </form>

                <div class="overflow-x-auto">
                    <p
                        v-if="reembolsos.length === 0"
                        class="px-6 pb-4 text-sm text-muted-foreground"
                    >
                        No hay devoluciones con estos filtros.
                    </p>
                    <table v-else class="w-full text-left text-sm">
                        <thead
                            class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">Reserva</th>
                                <th class="px-4 py-3">Monto</th>
                                <th class="px-4 py-3">Motivo</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="devolucion in reembolsos"
                                :key="devolucion.id_reembolso"
                            >
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ fecha(devolucion.fecha) }}
                                </td>
                                <td class="px-4 py-3">
                                    <Link
                                        :href="
                                            mostrarReserva(
                                                devolucion.id_reserva,
                                            )
                                        "
                                        class="font-mono text-xs underline underline-offset-4"
                                    >
                                        {{ devolucion.codigo_reserva }}
                                    </Link>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ formatearMoneda(devolucion.monto) }}
                                    <span
                                        class="block max-w-44 text-xs break-all whitespace-normal text-muted-foreground"
                                    >
                                        {{
                                            devolucion.en_linea
                                                ? `En línea · ${devolucion.cobro}`
                                                : 'En caja'
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    {{ devolucion.motivo }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ devolucion.estado }}
                                    <span
                                        v-if="devolucion.resuelto_por"
                                        class="block max-w-44 text-xs break-all text-muted-foreground"
                                    >
                                        {{ devolucion.resuelto_por }} ·
                                        {{ devolucion.referencia }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div
                                        v-if="
                                            devolucion.estado === 'Pendiente' &&
                                            permisos.autorizar
                                        "
                                        class="flex justify-end gap-2"
                                    >
                                        <Button
                                            size="sm"
                                            :data-test="`autorizar-${devolucion.id_reembolso}`"
                                            @click="
                                                abrirResolucion(
                                                    devolucion,
                                                    true,
                                                )
                                            "
                                        >
                                            Autorizar
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            @click="
                                                abrirResolucion(
                                                    devolucion,
                                                    false,
                                                )
                                            "
                                        >
                                            Rechazar
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <Card v-if="facturas.length > 0">
            <CardHeader>
                <CardTitle class="text-base">Facturas sin autorizar</CardTitle>
                <CardDescription>
                    Las pendientes se reenvían solas; aquí puedes forzar el
                    envío.
                </CardDescription>
            </CardHeader>
            <CardContent class="overflow-x-auto p-0">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-y bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Factura</th>
                            <th class="px-4 py-3">Reserva</th>
                            <th class="px-4 py-3">Total</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3">Próximo intento</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="factura in facturas"
                            :key="factura.id_factura"
                        >
                            <td class="px-4 py-3 font-mono text-xs">
                                {{ factura.numero }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                {{ factura.codigo_reserva }}
                            </td>
                            <td class="px-4 py-3">
                                {{ formatearMoneda(factura.importe_total) }}
                            </td>
                            <td class="px-4 py-3">
                                {{ factura.estado }} · {{ factura.intentos }}
                                intentos
                                <span
                                    v-if="factura.mensaje"
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ factura.mensaje }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ fecha(factura.proximo_intento_en) }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Button
                                    v-if="permisos.reintentar"
                                    size="sm"
                                    variant="outline"
                                    :disabled="
                                        reenviando === factura.id_factura
                                    "
                                    @click="reenviar(factura)"
                                >
                                    Reintentar ahora
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent>
                <form
                    v-if="porResolver"
                    class="space-y-4"
                    @submit.prevent="resolver"
                >
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                resolucion.aprobar
                                    ? '¿Autorizar la devolución?'
                                    : '¿Rechazar la devolución?'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            {{ formatearMoneda(porResolver.monto) }} de la
                            reserva {{ porResolver.codigo_reserva }}.
                            <template v-if="resolucion.aprobar">
                                {{
                                    porResolver.en_linea
                                        ? 'Se pedirá a la pasarela que la devuelva al medio de pago.'
                                        : 'Entrega el dinero en caja o por banco y anota el comprobante.'
                                }}
                            </template>
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        v-if="resolucion.aprobar && !porResolver.en_linea"
                        class="grid gap-1.5"
                    >
                        <Label for="resolucion-referencia">
                            Comprobante *
                        </Label>
                        <Input
                            id="resolucion-referencia"
                            v-model="resolucion.referencia"
                            required
                            maxlength="80"
                        />
                        <InputError :message="resolucion.errors.referencia" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="resolucion-observacion">Observación</Label>
                        <Input
                            id="resolucion-observacion"
                            v-model="resolucion.observacion"
                            maxlength="200"
                        />
                    </div>
                    <InputError
                        :message="
                            (resolucion.errors as Record<string, string>)
                                .reembolso
                        "
                    />

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="porResolver = null"
                        >
                            Volver
                        </Button>
                        <Button
                            type="submit"
                            :variant="
                                resolucion.aprobar ? 'default' : 'destructive'
                            "
                            :disabled="resolucion.processing"
                            data-test="confirmar-resolucion"
                        >
                            {{ resolucion.aprobar ? 'Autorizar' : 'Rechazar' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
