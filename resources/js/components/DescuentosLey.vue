<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/ReglaDescuentoController';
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
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    clasesVigencia,
    estadoVigencia,
    formatearFecha,
    soloFecha,
} from '@/lib/vigencia';
import type { PermisosGestion, ReglaDescuento } from '@/types';

type Props = {
    reglas: ReglaDescuento[];
    categorias: string[];
    hoy: string;
    permisos: PermisosGestion;
    conHistorial: boolean;
};

const props = defineProps<Props>();

const visibles = computed(() =>
    props.reglas.filter(
        (regla) =>
            props.conHistorial ||
            ['Vigente', 'Programada'].includes(
                estadoVigencia(regla, props.hoy),
            ),
    ),
);

const enEdicion = ref<ReglaDescuento | null>(null);
const abierto = ref(false);

const formulario = useForm({
    tipo_pasajero: '',
    porcentaje: '',
    requisito: '',
    fecha_inicio_vigencia: '',
    fecha_fin_vigencia: '',
    activa: true,
});

function abrirCreacion(): void {
    enEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    formulario.fecha_inicio_vigencia = props.hoy;
    abierto.value = true;
}

function abrirEdicion(regla: ReglaDescuento): void {
    enEdicion.value = regla;
    formulario.clearErrors();
    formulario.tipo_pasajero = regla.tipo_pasajero;
    formulario.porcentaje = regla.porcentaje;
    formulario.requisito = regla.requisito ?? '';
    formulario.fecha_inicio_vigencia = soloFecha(regla.fecha_inicio_vigencia);
    formulario.fecha_fin_vigencia = soloFecha(regla.fecha_fin_vigencia);
    formulario.activa = regla.activa;
    abierto.value = true;
}

function guardar(): void {
    const destino = enEdicion.value
        ? update(enEdicion.value.id_regla)
        : store();

    formulario
        .transform((datos) => ({
            ...datos,
            requisito: datos.requisito || null,
            fecha_fin_vigencia: datos.fecha_fin_vigencia || null,
        }))
        .submit(destino, {
            preserveScroll: true,
            onSuccess: () => {
                abierto.value = false;
            },
        });
}
</script>

<template>
    <Card>
        <CardHeader
            class="flex flex-row items-start justify-between gap-4 border-b pb-4"
        >
            <div>
                <CardTitle class="text-base">Descuentos de ley</CardTitle>
                <CardDescription>
                    Porcentaje que se descuenta de la tarifa Adulto de cada ruta
                    y requisito que debe acreditar el pasajero.
                </CardDescription>
            </div>
            <Button
                v-if="permisos.crear"
                size="sm"
                variant="outline"
                data-test="nuevo-descuento"
                @click="abrirCreacion"
            >
                <Plus class="size-3.5" />
                <span>Nuevo</span>
            </Button>
        </CardHeader>

        <CardContent class="p-0">
            <p
                v-if="visibles.length === 0"
                class="px-6 py-10 text-center text-sm text-muted-foreground"
            >
                No hay descuentos vigentes. Cada categoría pagará solo su tarifa
                propia.
            </p>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Categoría</th>
                            <th class="px-4 py-3">Descuento</th>
                            <th class="px-4 py-3">Requisito</th>
                            <th class="px-4 py-3">Vigencia</th>
                            <th class="px-4 py-3">Estado</th>
                            <th
                                v-if="permisos.editar"
                                class="px-4 py-3 text-right"
                            >
                                Acciones
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="regla in visibles"
                            :key="regla.id_regla"
                            :data-test="`fila-descuento-${regla.id_regla}`"
                        >
                            <td class="px-4 py-3.5 font-medium">
                                {{ regla.tipo_pasajero }}
                            </td>
                            <td class="px-4 py-3.5">
                                {{ Number(regla.porcentaje) }} %
                            </td>
                            <td class="px-4 py-3.5 text-muted-foreground">
                                {{ regla.requisito ?? '—' }}
                            </td>
                            <td
                                class="px-4 py-3.5 text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{
                                    formatearFecha(regla.fecha_inicio_vigencia)
                                }}
                                →
                                {{ formatearFecha(regla.fecha_fin_vigencia) }}
                            </td>
                            <td class="px-4 py-3.5">
                                <Badge
                                    variant="outline"
                                    :class="
                                        clasesVigencia(
                                            estadoVigencia(regla, hoy),
                                        )
                                    "
                                >
                                    {{ estadoVigencia(regla, hoy) }}
                                </Badge>
                            </td>
                            <td
                                v-if="permisos.editar"
                                class="px-4 py-3.5 text-right"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :data-test="`editar-descuento-${regla.id_regla}`"
                                    @click="abrirEdicion(regla)"
                                >
                                    <Pencil class="size-3.5" />
                                    <span>Editar</span>
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </CardContent>

        <Dialog v-model:open="abierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                enEdicion
                                    ? 'Editar descuento'
                                    : 'Nuevo descuento'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            Cambiar el porcentaje de un descuento que ya rigió
                            guarda una versión nueva y conserva la anterior.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label>Categoría *</Label>
                            <Select v-model="formulario.tipo_pasajero">
                                <SelectTrigger
                                    class="w-full"
                                    data-test="descuento-categoria"
                                >
                                    <SelectValue placeholder="Selecciona" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="categoria in categorias"
                                        :key="categoria"
                                        :value="categoria"
                                    >
                                        {{ categoria }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="formulario.errors.tipo_pasajero"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="descuento-porcentaje">
                                Porcentaje *
                            </Label>
                            <Input
                                id="descuento-porcentaje"
                                v-model="formulario.porcentaje"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                required
                            />
                            <InputError
                                :message="formulario.errors.porcentaje"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="descuento-requisito">
                                Requisito para acreditarlo
                            </Label>
                            <Input
                                id="descuento-requisito"
                                v-model="formulario.requisito"
                                maxlength="255"
                            />
                            <InputError
                                :message="formulario.errors.requisito"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="descuento-inicio">
                                Vigente desde *
                            </Label>
                            <Input
                                id="descuento-inicio"
                                v-model="formulario.fecha_inicio_vigencia"
                                type="date"
                                required
                            />
                            <InputError
                                :message="
                                    formulario.errors.fecha_inicio_vigencia
                                "
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="descuento-fin">Vigente hasta</Label>
                            <Input
                                id="descuento-fin"
                                v-model="formulario.fecha_fin_vigencia"
                                type="date"
                            />
                            <InputError
                                :message="formulario.errors.fecha_fin_vigencia"
                            />
                        </div>

                        <label
                            class="flex items-center gap-2 text-sm sm:col-span-2"
                        >
                            <Checkbox
                                :model-value="formulario.activa"
                                @update:model-value="
                                    formulario.activa = $event === true
                                "
                            />
                            <span>Descuento activo</span>
                        </label>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="
                                formulario.processing ||
                                !formulario.tipo_pasajero
                            "
                            data-test="guardar-descuento"
                        >
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </Card>
</template>
