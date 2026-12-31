<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { clasesEstadoBoleto, tieneBoletoDigital } from '@/lib/boletos';
import { etiquetaCategoria, formatearFechaHora } from '@/lib/compra';
import type { Vigencia } from '@/types';

type Props = {
    boleto: {
        codigo_boleto: string;
        uuid: string;
        estado_boleto: string;
        vigencia: Vigencia;
        pasajero: string;
        identificacion: string;
        tipo_pasajero: string;
        vagon: number | null;
        asiento: number | null;
        viaje: {
            ruta: string;
            origen: string;
            destino: string;
            fecha_hora_salida: string;
        };
        qr: string | null;
    };
    urlPdf: string;
    urlVolver: string;
};

const props = defineProps<Props>();

// El estado cambia en la estación: se vuelve a consultar mientras la pantalla está abierta.
usePoll(15000, { only: ['boleto'] });

const asiento = computed(() =>
    props.boleto.asiento === null
        ? 'Sin asiento'
        : `Vagón ${props.boleto.vagon} · asiento ${props.boleto.asiento}`,
);
</script>

<template>
    <main
        class="mx-auto flex min-h-screen w-full max-w-sm flex-col items-center gap-4 p-4"
    >
        <Head :title="`Boleto ${boleto.codigo_boleto}`" />

        <article
            class="flex w-full flex-col gap-3 rounded-xl border p-4 text-center"
        >
            <p class="text-sm font-semibold text-muted-foreground">
                Tren de la Libertad
            </p>
            <h1 class="text-xl font-bold">
                {{ boleto.viaje.origen }} → {{ boleto.viaje.destino }}
            </h1>
            <p class="text-sm">
                {{ formatearFechaHora(boleto.viaje.fecha_hora_salida) }}
            </p>

            <p
                role="status"
                class="rounded-md border px-3 py-2 text-sm font-semibold"
                :class="
                    boleto.vigencia.vigente
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200'
                        : 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200'
                "
                data-test="vigencia"
            >
                {{ boleto.vigencia.mensaje }}
            </p>

            <!-- El SVG lo genera el servidor; el fondo blanco es necesario para leerlo. -->
            <div
                v-if="boleto.qr"
                class="mx-auto w-full max-w-72 rounded-lg bg-white p-1 [&>svg]:h-auto [&>svg]:w-full"
                role="img"
                aria-label="Código QR del boleto"
                data-test="codigo-qr"
                v-html="boleto.qr"
            />

            <dl class="grid grid-cols-2 gap-3 text-left text-sm">
                <div>
                    <dt class="text-xs text-muted-foreground">Pasajero</dt>
                    <dd class="font-medium">{{ boleto.pasajero }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Documento</dt>
                    <dd class="font-medium">{{ boleto.identificacion }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Asiento</dt>
                    <dd class="font-medium">{{ asiento }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Categoría</dt>
                    <dd class="font-medium">
                        {{ etiquetaCategoria(boleto.tipo_pasajero) }}
                    </dd>
                </div>
            </dl>

            <div class="space-y-1 border-t pt-3">
                <p class="font-mono text-sm font-semibold">
                    {{ boleto.codigo_boleto }}
                </p>
                <p class="font-mono text-xs break-all text-muted-foreground">
                    {{ boleto.uuid }}
                </p>
                <Badge
                    variant="outline"
                    :class="clasesEstadoBoleto(boleto.estado_boleto)"
                >
                    {{ boleto.estado_boleto }}
                </Badge>
            </div>
        </article>

        <p
            v-if="boleto.qr"
            class="text-center text-xs text-muted-foreground print:hidden"
        >
            Sube el brillo de la pantalla para que el lector lo reconozca.
        </p>

        <div class="flex w-full gap-2 print:hidden">
            <Button
                v-if="tieneBoletoDigital(boleto.estado_boleto)"
                class="flex-1"
                as-child
            >
                <a :href="urlPdf" download data-test="descargar-pdf">
                    Descargar PDF
                </a>
            </Button>
            <Button variant="outline" class="flex-1" as-child>
                <Link :href="urlVolver">Volver</Link>
            </Button>
        </div>
    </main>
</template>
