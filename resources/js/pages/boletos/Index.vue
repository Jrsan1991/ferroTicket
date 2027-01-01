<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    QrCode,
    Search,
    Ticket,
    TrainFront,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    index,
    show,
    update,
} from '@/actions/App/Http/Controllers/BoletoController';
import {
    pdf as boletoPdf,
    show as boletoDigital,
} from '@/actions/App/Http/Controllers/BoletoDigitalController';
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
import InputError from '@/components/InputError.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    clasesEstadoBoleto,
    franjaEstadoBoleto,
    tieneBoletoDigital,
} from '@/lib/boletos';
import { etiquetaCategoria, formatearFechaHora } from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import type { Boleto, EstadoBoleto } from '@/types';

type Props = {
    boletos: Boleto[];
    buscar: string;
    puedeAnular: boolean;
    puedeVerTodos: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Boletos',
                href: index(),
            },
        ],
    },
});

const busqueda = ref(props.buscar);
const filtroEstado = ref<'TODOS' | EstadoBoleto>('TODOS');
const boletoParaAnular = ref<Boleto | null>(null);
const dialogoAnularAbierto = ref(false);

const boletosFiltrados = computed(() =>
    props.boletos.filter(
        (boleto) =>
            filtroEstado.value === 'TODOS' ||
            boleto.estado_boleto === filtroEstado.value,
    ),
);

// El servidor busca por código, UUID, documento, reserva o el contenido del QR.
function consultar(): void {
    const texto = busqueda.value.trim();

    router.get(index.url(), texto === '' ? {} : { buscar: texto }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Calcula métricas rápidas por estado sobre el total de boletos recibidos.
const resumen = computed(() => ({
    total: props.boletos.length,
    emitidos: props.boletos.filter((b) => b.estado_boleto === 'Emitido').length,
    pendientes: props.boletos.filter((b) => b.estado_boleto === 'Pendiente')
        .length,
    usados: props.boletos.filter((b) => b.estado_boleto === 'Usado').length,
    anulados: props.boletos.filter((b) => b.estado_boleto === 'Anulado').length,
}));

// Determina si el boleto aún ocupa asiento y puede ser anulado.
function puedeAnularseBoleto(boleto: Boleto): boolean {
    return (
        props.puedeAnular &&
        (boleto.estado_boleto === 'Pendiente' ||
            boleto.estado_boleto === 'Emitido')
    );
}

// Abre el diálogo de confirmación para anular el boleto seleccionado.
function solicitarAnulacion(boleto: Boleto): void {
    boletoParaAnular.value = boleto;
    dialogoAnularAbierto.value = true;
}

// Cierra el diálogo tras completar o cancelar la anulación.
function cerrarDialogoAnulacion(): void {
    dialogoAnularAbierto.value = false;
    boletoParaAnular.value = null;
}

// Limpia los filtros activos de búsqueda y estado.
function limpiarFiltros(): void {
    filtroEstado.value = 'TODOS';
    busqueda.value = '';

    if (props.buscar !== '') {
        consultar();
    }
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head :title="puedeVerTodos ? 'Boletos' : 'Mis boletos'" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                :title="puedeVerTodos ? 'Boletos ferroviarios' : 'Mis boletos'"
                :description="
                    puedeVerTodos
                        ? 'Consulta, verifica y gestiona todos los boletos emitidos en el sistema.'
                        : 'Consulta el estado y los detalles de los boletos asociados a tus reservas.'
                "
            />
        </div>

        <!-- Tarjetas de resumen por estado. En el teléfono, a un viajero le estorban:
             lo que busca son sus boletos. -->
        <div
            class="gap-4 sm:grid sm:grid-cols-2 lg:grid-cols-4"
            :class="puedeVerTodos ? 'grid' : 'hidden'"
        >
            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Total de boletos</CardDescription>
                    <Ticket class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.total }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Registrados en la vista actual
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Emitidos (vigentes)</CardDescription>
                    <CheckCircle2
                        class="size-4 text-emerald-600 dark:text-emerald-400"
                    />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.emitidos }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Habilitados para abordaje
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Pendientes de pago</CardDescription>
                    <Clock class="size-4 text-amber-600 dark:text-amber-400" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.pendientes }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        A la espera de confirmación
                    </p>
                </CardContent>
            </Card>

            <Card class="py-4">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardDescription>Usados / Anulados</CardDescription>
                    <XCircle class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-semibold">
                        {{ resumen.usados }} / {{ resumen.anulados }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Abordados o liberados
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Filtros y tabla principal de boletos -->
        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 xl:flex-row xl:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de boletos</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ boletosFiltrados.length }} de
                            {{ boletos.length }} boletos
                        </CardDescription>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <form
                            class="flex w-full gap-2 sm:w-auto"
                            role="search"
                            @submit.prevent="consultar"
                        >
                            <div class="relative w-full sm:w-72">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    v-model="busqueda"
                                    type="search"
                                    placeholder="Código, UUID, cédula o reserva"
                                    aria-label="Buscar boletos"
                                    class="pl-9"
                                    data-test="buscar-boletos-input"
                                />
                            </div>
                            <Button type="submit" variant="outline">
                                Buscar
                            </Button>
                        </form>

                        <Select v-model="filtroEstado">
                            <SelectTrigger
                                class="w-full sm:w-44"
                                aria-label="Filtrar por estado"
                            >
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="TODOS"
                                    >Todos los estados</SelectItem
                                >
                                <SelectItem value="Emitido">Emitido</SelectItem>
                                <SelectItem value="Pendiente"
                                    >Pendiente</SelectItem
                                >
                                <SelectItem value="Usado">Usado</SelectItem>
                                <SelectItem value="Anulado">Anulado</SelectItem>
                                <SelectItem value="Reprogramado"
                                    >Reprogramado</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <!-- Estado vacío sin boletos o sin coincidencias -->
                <div
                    v-if="boletosFiltrados.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                    data-test="sin-boletos"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Ticket class="size-6 text-muted-foreground" />
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium text-foreground">
                            {{
                                boletos.length === 0 && buscar === ''
                                    ? 'Aún no hay boletos registrados'
                                    : 'No se encontraron boletos con esos filtros'
                            }}
                        </p>
                        <p class="max-w-md text-sm text-muted-foreground">
                            {{
                                boletos.length === 0 && buscar === ''
                                    ? 'Los boletos se generan automáticamente cuando se crea y confirma una reserva de viaje.'
                                    : 'La búsqueda es exacta: copia el código, el UUID o el documento completo.'
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="boletos.length > 0 || buscar !== ''"
                        variant="outline"
                        size="sm"
                        @click="limpiarFiltros"
                    >
                        Limpiar filtros
                    </Button>
                </div>

                <!-- Una tarjeta por boleto, con la franja del color de su estado -->
                <ul v-else class="grid gap-4 p-4 md:grid-cols-2 xl:grid-cols-3">
                    <li
                        v-for="boleto in boletosFiltrados"
                        :key="boleto.id_boleto"
                        class="flex flex-col gap-3 rounded-lg border border-l-4 p-4 text-sm"
                        :class="franjaEstadoBoleto(boleto.estado_boleto)"
                        :data-test="`fila-boleto-${boleto.id_boleto}`"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p
                                    v-if="boleto.pasajero"
                                    class="font-semibold text-foreground"
                                >
                                    {{ boleto.pasajero.nombre }}
                                    {{ boleto.pasajero.apellido }}
                                </p>
                                <p
                                    v-if="boleto.pasajero"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ boleto.pasajero.identificacion }} ·
                                    {{
                                        etiquetaCategoria(
                                            boleto.pasajero.tipo_pasajero,
                                        )
                                    }}
                                </p>
                            </div>
                            <Badge
                                variant="outline"
                                :class="
                                    clasesEstadoBoleto(boleto.estado_boleto)
                                "
                            >
                                {{ boleto.estado_boleto }}
                            </Badge>
                        </div>

                        <div v-if="boleto.viaje?.ruta">
                            <p class="flex items-center gap-1.5 font-medium">
                                <TrainFront
                                    class="size-3.5 shrink-0 text-muted-foreground"
                                />
                                {{ boleto.viaje.ruta.estacion_origen }}
                                →
                                {{ boleto.viaje.ruta.estacion_destino }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    formatearFechaHora(
                                        boleto.viaje.fecha_hora_salida,
                                    )
                                }}
                                <template v-if="boleto.asiento">
                                    · Vagón {{ boleto.asiento.vagon?.numero }},
                                    asiento {{ boleto.asiento.numero }}
                                </template>
                            </p>
                        </div>

                        <p
                            v-if="boleto.vigencia"
                            class="text-xs"
                            :class="
                                boleto.vigencia.vigente
                                    ? 'text-emerald-700 dark:text-emerald-300'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ boleto.vigencia.mensaje }}
                        </p>

                        <p class="flex items-center justify-between gap-2">
                            <span class="font-mono text-xs">
                                {{ boleto.codigo_boleto }}
                                <span
                                    v-if="boleto.reserva"
                                    class="block text-muted-foreground"
                                >
                                    {{ boleto.reserva.codigo_reserva }}
                                </span>
                            </span>
                            <span class="font-medium">
                                {{ formatearMoneda(boleto.precio) }}
                            </span>
                        </p>

                        <div class="mt-auto flex flex-wrap gap-2 border-t pt-3">
                            <template
                                v-if="tieneBoletoDigital(boleto.estado_boleto)"
                            >
                                <Button size="sm" as-child>
                                    <Link
                                        :href="boletoDigital(boleto.id_boleto)"
                                        :data-test="`qr-boleto-${boleto.id_boleto}`"
                                    >
                                        <QrCode class="size-3.5" />
                                        <span>QR móvil</span>
                                    </Link>
                                </Button>
                                <Button variant="outline" size="sm" as-child>
                                    <a
                                        :href="boletoPdf.url(boleto.id_boleto)"
                                        download
                                        :data-test="`pdf-boleto-${boleto.id_boleto}`"
                                    >
                                        <Download class="size-3.5" />
                                        <span>PDF</span>
                                    </a>
                                </Button>
                            </template>
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="show(boleto.id_boleto)"
                                    prefetch
                                    :data-test="`ver-boleto-${boleto.id_boleto}`"
                                >
                                    <Eye class="size-3.5" />
                                    <span>Ver</span>
                                </Link>
                            </Button>
                            <Button
                                v-if="puedeAnularseBoleto(boleto)"
                                variant="destructive"
                                size="sm"
                                :data-test="`anular-boleto-${boleto.id_boleto}`"
                                @click="solicitarAnulacion(boleto)"
                            >
                                <Ban class="size-3.5" />
                                <span>Anular</span>
                            </Button>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <!-- Diálogo de confirmación para anular un boleto -->
        <Dialog v-model:open="dialogoAnularAbierto">
            <DialogContent>
                <Form
                    v-if="boletoParaAnular"
                    v-bind="update.form.patch(boletoParaAnular.id_boleto)"
                    :options="{ preserveScroll: true }"
                    class="space-y-6"
                    @success="cerrarDialogoAnulacion"
                    v-slot="{ errors, processing }"
                >
                    <input type="hidden" name="estado_boleto" value="Anulado" />

                    <DialogHeader class="space-y-3">
                        <DialogTitle>¿Anular este boleto?</DialogTitle>
                        <DialogDescription>
                            Estás por anular el boleto
                            <span
                                class="font-mono font-semibold text-foreground"
                            >
                                {{ boletoParaAnular.codigo_boleto }}
                            </span>
                            <template v-if="boletoParaAnular.pasajero">
                                de
                                <strong class="text-foreground">
                                    {{ boletoParaAnular.pasajero.nombre }}
                                    {{ boletoParaAnular.pasajero.apellido }}
                                </strong>
                            </template>
                            . Esta acción liberará el asiento en el viaje y
                            quedará registrada en la bitácora de auditoría.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="motivo-anulacion"
                            >Motivo de la anulación *</Label
                        >
                        <textarea
                            id="motivo-anulacion"
                            name="motivo"
                            required
                            minlength="5"
                            maxlength="255"
                            rows="3"
                            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError :message="errors.motivo" />
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                @click="cerrarDialogoAnulacion"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>

                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                            data-test="confirmar-anular-boleto"
                        >
                            {{
                                processing
                                    ? 'Anulando...'
                                    : 'Confirmar anulación'
                            }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
