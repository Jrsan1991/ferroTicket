<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ref } from 'vue';
import { cotizar } from '@/actions/App/Http/Controllers/TarifaController';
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
import { formatearMoneda } from '@/lib/vigencia';
import type { Cotizacion, RutaOpcion } from '@/types';

type Props = {
    rutas: RutaOpcion[];
    tiposPasajero: string[];
    hoy: string;
};

const props = defineProps<Props>();

const consulta = useHttp({
    id_ruta: '',
    fecha: props.hoy,
    cantidades: Object.fromEntries(
        props.tiposPasajero.map((tipo) => [tipo, tipo === 'Adulto' ? 1 : 0]),
    ) as Record<string, number>,
});

const resultado = ref<Cotizacion | null>(null);

function calcular(): void {
    consulta.get(cotizar.url(), {
        onSuccess: (respuesta) => {
            resultado.value = respuesta as Cotizacion;
        },
    });
}
</script>

<template>
    <Card>
        <CardHeader class="border-b pb-4">
            <CardTitle class="text-base">Cotizador</CardTitle>
            <CardDescription>
                Lo que se cobrará en una ruta según la fecha del viaje y la
                categoría de cada pasajero.
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4 pt-4">
            <form class="space-y-4" @submit.prevent="calcular">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Ruta</Label>
                        <Select v-model="consulta.id_ruta">
                            <SelectTrigger
                                class="w-full"
                                data-test="cotizar-ruta"
                            >
                                <SelectValue
                                    placeholder="Selecciona una ruta"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="ruta in rutas"
                                    :key="ruta.id_ruta"
                                    :value="String(ruta.id_ruta)"
                                >
                                    {{ ruta.nombre }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="consulta.errors.id_ruta" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="cotizar-fecha">Fecha del viaje</Label>
                        <Input
                            id="cotizar-fecha"
                            v-model="consulta.fecha"
                            type="date"
                            required
                        />
                        <InputError :message="consulta.errors.fecha" />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <div
                        v-for="tipo in tiposPasajero"
                        :key="tipo"
                        class="grid gap-1"
                    >
                        <Label :for="`cotizar-${tipo}`">{{ tipo }}</Label>
                        <Input
                            :id="`cotizar-${tipo}`"
                            v-model.number="consulta.cantidades[tipo]"
                            type="number"
                            min="0"
                            max="10"
                        />
                    </div>
                </div>

                <Button
                    type="submit"
                    :disabled="consulta.processing || !consulta.id_ruta"
                    data-test="cotizar"
                >
                    Cotizar
                </Button>
            </form>

            <div v-if="resultado" class="overflow-x-auto" aria-live="polite">
                <table class="w-full text-left text-sm" data-test="cotizacion">
                    <thead
                        class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2">Categoría</th>
                            <th class="px-3 py-2 text-right">Tarifa base</th>
                            <th class="px-3 py-2 text-right">Descuento</th>
                            <th class="px-3 py-2 text-right">Precio</th>
                            <th class="px-3 py-2 text-right">Cantidad</th>
                            <th class="px-3 py-2 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="linea in resultado.categorias"
                            :key="linea.tipo_pasajero"
                        >
                            <td class="px-3 py-2">
                                {{ linea.tipo_pasajero }}
                                <div
                                    v-if="linea.requisito"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ linea.requisito }}
                                </div>
                            </td>
                            <template v-if="linea.precio !== null">
                                <td class="px-3 py-2 text-right">
                                    {{ formatearMoneda(linea.precio_base!) }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ Number(linea.porcentaje) }} %
                                </td>
                                <td class="px-3 py-2 text-right font-medium">
                                    {{ formatearMoneda(linea.precio) }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ linea.cantidad }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ formatearMoneda(linea.subtotal!) }}
                                </td>
                            </template>
                            <td
                                v-else
                                colspan="5"
                                class="px-3 py-2 text-muted-foreground"
                            >
                                Sin tarifa vigente para esa fecha.
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t font-semibold">
                        <tr>
                            <td class="px-3 py-2" colspan="5">Total</td>
                            <td
                                class="px-3 py-2 text-right"
                                data-test="cotizacion-total"
                            >
                                {{
                                    resultado.total === null
                                        ? 'No disponible'
                                        : formatearMoneda(resultado.total)
                                }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </CardContent>
    </Card>
</template>
