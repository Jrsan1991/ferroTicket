<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EditorPasajeros from '@/components/compra/EditorPasajeros.vue';
import PanelCompra from '@/components/compra/PanelCompra.vue';
import ResumenImportes from '@/components/compra/ResumenImportes.vue';
import TemporizadorBloqueo from '@/components/compra/TemporizadorBloqueo.vue';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    clasesEstadoReserva,
    etiquetaCategoria,
    etiquetaDocumento,
    formatearFechaHora,
} from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import type {
    EstadoCompra,
    PasajeroFormulario,
    TarifaCategoria,
    TipoDocumento,
} from '@/types';

type PasajeroOrden = {
    id_pasajero: number;
    tipo_documento: TipoDocumento;
    identificacion: string;
    nombre: string;
    apellido: string;
    fecha_nacimiento: string | null;
    tipo_pasajero: string;
    tiene_respaldo: boolean;
    precio: string | null;
    porcentaje_descuento: string | null;
    codigo_boleto: string | null;
    vagon: number | null;
    asiento: number | null;
};

type Props = {
    orden: {
        codigo_reserva: string;
        estado_reserva: string;
        segundos_para_pagar: number | null;
        nombre_contacto: string | null;
        correo_contacto: string | null;
        subtotal: string;
        total_descuento: string;
        porcentaje_impuesto: string;
        monto_impuesto: string;
        monto_total: string;
        viaje: {
            fecha_hora_salida: string;
            ruta: {
                nombre: string;
                estacion_origen: string;
                estacion_destino: string;
            };
        };
        pasajeros: PasajeroOrden[];
    };
    puedeCorregir: boolean;
    compra: EstadoCompra;
    enlaces: { actualizar: string; cancelar: string };
    tarifas: TarifaCategoria[];
    categoriasConRespaldo: string[];
};

const props = defineProps<Props>();

const editando = ref(false);

const textoTemporizador = computed(() =>
    props.compra.cobro && !props.compra.cobro.motivo
        ? 'Paga en línea o en la taquilla antes de que termine este tiempo:'
        : 'Paga en la taquilla antes de que termine este tiempo:',
);

function asientoDe(pasajero: PasajeroOrden): string {
    return pasajero.asiento === null
        ? 'Sin asiento'
        : `Vagón ${pasajero.vagon}, asiento ${pasajero.asiento}`;
}

const asientos = computed(() =>
    Object.fromEntries(
        props.orden.pasajeros.map((pasajero) => [
            pasajero.id_pasajero,
            asientoDe(pasajero),
        ]),
    ),
);

const pasajerosEditables = computed<PasajeroFormulario[]>(() =>
    props.orden.pasajeros.map((pasajero) => ({
        id_pasajero: pasajero.id_pasajero,
        tipo_documento: pasajero.tipo_documento,
        identificacion: pasajero.identificacion,
        nombre: pasajero.nombre,
        apellido: pasajero.apellido,
        fecha_nacimiento: pasajero.fecha_nacimiento ?? '',
        tipo_pasajero: pasajero.tipo_pasajero,
        respaldo: null,
        tiene_respaldo: pasajero.tiene_respaldo,
    })),
);

function cancelar(): void {
    router.delete(props.enlaces.cancelar, { preserveScroll: true });
}

function actualizar(): void {
    router.reload();
}
</script>

<template>
    <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-8">
        <Head :title="`Orden ${orden.codigo_reserva}`" />

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold md:text-3xl">
                    Orden {{ orden.codigo_reserva }}
                </h1>
                <p class="text-muted-foreground">
                    {{ orden.viaje.ruta.estacion_origen }} →
                    {{ orden.viaje.ruta.estacion_destino }} ·
                    {{ formatearFechaHora(orden.viaje.fecha_hora_salida) }}
                </p>
            </div>
            <Badge
                variant="outline"
                :class="clasesEstadoReserva(orden.estado_reserva)"
                data-test="estado-orden"
            >
                {{ orden.estado_reserva }}
            </Badge>
        </div>

        <TemporizadorBloqueo
            v-if="orden.segundos_para_pagar !== null"
            :segundos="orden.segundos_para_pagar"
            :texto="textoTemporizador"
            @vencido="actualizar"
        />

        <p class="text-sm text-muted-foreground">
            Guarda el enlace de esta página: es la forma de volver a tu orden.
            <template v-if="orden.correo_contacto">
                También lo enviamos a {{ orden.correo_contacto }}.
            </template>
        </p>

        <PanelCompra :compra="compra" />

        <Card>
            <CardHeader>
                <CardTitle><h2>Pasajeros</h2></CardTitle>
                <CardDescription>
                    Titular de la compra: {{ orden.nombre_contacto }}
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <EditorPasajeros
                    v-if="editando && puedeCorregir"
                    :url="enlaces.actualizar"
                    :pasajeros="pasajerosEditables"
                    :asientos="asientos"
                    :tarifas="tarifas"
                    :categorias-con-respaldo="categoriasConRespaldo"
                    @cerrar="editando = false"
                />
                <ul v-else class="divide-y">
                    <li
                        v-for="pasajero in orden.pasajeros"
                        :key="pasajero.id_pasajero"
                        class="flex flex-wrap justify-between gap-2 py-3 text-sm"
                    >
                        <div>
                            <p class="font-medium">
                                {{ pasajero.nombre }} {{ pasajero.apellido }}
                            </p>
                            <p class="text-muted-foreground">
                                {{ etiquetaDocumento(pasajero.tipo_documento) }}
                                {{ pasajero.identificacion }} ·
                                {{ etiquetaCategoria(pasajero.tipo_pasajero) }}
                                · {{ asientoDe(pasajero) }}
                            </p>
                            <p
                                v-if="pasajero.codigo_boleto"
                                class="font-mono text-xs"
                            >
                                Boleto {{ pasajero.codigo_boleto }}
                            </p>
                        </div>
                        <div v-if="pasajero.precio" class="text-right">
                            <p class="font-medium">
                                {{ formatearMoneda(pasajero.precio) }}
                            </p>
                            <p
                                v-if="Number(pasajero.porcentaje_descuento) > 0"
                                class="text-muted-foreground"
                            >
                                {{ Number(pasajero.porcentaje_descuento) }} % de
                                descuento
                            </p>
                        </div>
                    </li>
                </ul>

                <ResumenImportes :importes="orden" />
            </CardContent>
        </Card>

        <div v-if="puedeCorregir && !editando" class="flex flex-wrap gap-2">
            <Button
                type="button"
                data-test="corregir-orden"
                @click="editando = true"
            >
                Corregir pasajeros
            </Button>
            <Dialog>
                <DialogTrigger as-child>
                    <Button
                        type="button"
                        variant="destructive"
                        data-test="cancelar-orden"
                    >
                        Cancelar orden
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>¿Cancelar esta orden?</DialogTitle>
                        <DialogDescription>
                            Los asientos volverán a la venta. No se puede
                            deshacer.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Volver
                            </Button>
                        </DialogClose>
                        <DialogClose as-child>
                            <Button
                                type="button"
                                variant="destructive"
                                data-test="confirmar-cancelar-orden"
                                @click="cancelar"
                            >
                                Confirmar cancelación
                            </Button>
                        </DialogClose>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
