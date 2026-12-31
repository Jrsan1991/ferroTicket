<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Search, Tag, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    destroy,
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/TarifaController';
import Cotizador from '@/components/Cotizador.vue';
import DescuentosLey from '@/components/DescuentosLey.vue';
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
    formatearMoneda,
    soloFecha,
} from '@/lib/vigencia';
import type {
    PermisosGestion,
    ReglaDescuento,
    RutaOpcion,
    TarifaDetalle,
} from '@/types';

type Props = {
    tarifas: TarifaDetalle[];
    rutas: RutaOpcion[];
    tiposPasajero: string[];
    reglas: ReglaDescuento[];
    categoriasConDescuento: string[];
    hoy: string;
    permisos: PermisosGestion;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tarifas', href: index() }],
    },
});

// Las tarifas vencidas o reemplazadas se consultan solo si se pide el historial.
const conHistorial = ref(false);
const busqueda = ref('');
const filtroRuta = ref<string>('TODAS');
const tarifaEnEdicion = ref<TarifaDetalle | null>(null);
const tarifaParaEliminar = ref<TarifaDetalle | null>(null);
const dialogoFormularioAbierto = ref(false);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    id_ruta: '',
    tipo_pasajero: '',
    precio: '',
    fecha_inicio_vigencia: '',
    fecha_fin_vigencia: '',
    activa: true,
});

// Filtra las tarifas por tipo de pasajero, ruta seleccionada y texto.
const tarifasFiltradas = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.tarifas.filter((tarifa) => {
        if (
            filtroRuta.value !== 'TODAS' &&
            String(tarifa.id_ruta) !== filtroRuta.value
        ) {
            return false;
        }

        if (
            !conHistorial.value &&
            !['Vigente', 'Programada'].includes(
                estadoVigencia(tarifa, props.hoy),
            )
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        return [tarifa.tipo_pasajero, tarifa.ruta?.nombre ?? ''].some((campo) =>
            campo.toLowerCase().includes(termino),
        );
    });
});

// Abre el formulario vacío para registrar una nueva tarifa.
function abrirCreacion(): void {
    tarifaEnEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    dialogoFormularioAbierto.value = true;
}

// Abre el formulario precargado con los datos de la tarifa seleccionada.
function abrirEdicion(tarifa: TarifaDetalle): void {
    tarifaEnEdicion.value = tarifa;
    formulario.clearErrors();
    formulario.id_ruta = String(tarifa.id_ruta);
    formulario.tipo_pasajero = tarifa.tipo_pasajero;
    formulario.precio = tarifa.precio;
    formulario.fecha_inicio_vigencia = soloFecha(tarifa.fecha_inicio_vigencia);
    formulario.fecha_fin_vigencia = soloFecha(tarifa.fecha_fin_vigencia);
    formulario.activa = tarifa.activa;
    dialogoFormularioAbierto.value = true;
}

// Envía el formulario para crear o actualizar la tarifa según corresponda.
function guardar(): void {
    const destino = tarifaEnEdicion.value
        ? update(tarifaEnEdicion.value.id_tarifa)
        : store();

    formulario
        .transform((datos) => ({
            ...datos,
            fecha_fin_vigencia: datos.fecha_fin_vigencia || null,
        }))
        .submit(destino, {
            preserveScroll: true,
            onSuccess: () => {
                dialogoFormularioAbierto.value = false;
            },
        });
}

// Abre el diálogo de confirmación para eliminar la tarifa.
function solicitarEliminacion(tarifa: TarifaDetalle): void {
    tarifaParaEliminar.value = tarifa;
    dialogoEliminarAbierto.value = true;
}

// Elimina la tarifa seleccionada y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!tarifaParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(tarifaParaEliminar.value.id_tarifa), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminarAbierto.value = false;
            tarifaParaEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Tarifas" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Tarifas"
                description="Precios por ruta y tipo de pasajero, con su período de vigencia."
            />

            <Button
                v-if="permisos.crear"
                data-test="nueva-tarifa"
                @click="abrirCreacion"
            >
                <Plus class="size-4" />
                <span>Nueva tarifa</span>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Listado de tarifas</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ tarifasFiltradas.length }} de
                            {{ tarifas.length }} tarifas
                        </CardDescription>
                        <label class="mt-2 flex items-center gap-2 text-sm">
                            <Checkbox
                                :model-value="conHistorial"
                                data-test="ver-historial"
                                @update:model-value="
                                    conHistorial = $event === true
                                "
                            />
                            <span>Ver historial (vencidas y reemplazadas)</span>
                        </label>
                    </div>

                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <div class="relative w-full sm:w-64">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busqueda"
                                type="search"
                                placeholder="Buscar tipo o ruta..."
                                class="pl-9"
                                data-test="buscar-tarifas-input"
                            />
                        </div>

                        <Select v-model="filtroRuta">
                            <SelectTrigger
                                class="w-full sm:w-56"
                                aria-label="Filtrar por ruta"
                            >
                                <SelectValue placeholder="Ruta" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="TODAS"
                                    >Todas las rutas</SelectItem
                                >
                                <SelectItem
                                    v-for="ruta in rutas"
                                    :key="ruta.id_ruta"
                                    :value="String(ruta.id_ruta)"
                                >
                                    {{ ruta.nombre }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="tarifasFiltradas.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Tag class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            tarifas.length === 0
                                ? 'Aún no hay tarifas registradas'
                                : 'No se encontraron tarifas con esos filtros'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Ruta</th>
                                <th class="px-4 py-3">Tipo de pasajero</th>
                                <th class="px-4 py-3">Precio</th>
                                <th class="px-4 py-3">Vigencia</th>
                                <th class="px-4 py-3">Estado</th>
                                <th
                                    v-if="permisos.editar || permisos.eliminar"
                                    class="px-4 py-3 text-right"
                                >
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="tarifa in tarifasFiltradas"
                                :key="tarifa.id_tarifa"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-tarifa-${tarifa.id_tarifa}`"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div class="font-medium text-foreground">
                                        {{ tarifa.ruta?.nombre }}
                                    </div>
                                    <div
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ tarifa.ruta?.estacion_origen }} →
                                        {{ tarifa.ruta?.estacion_destino }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ tarifa.tipo_pasajero }}
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle font-medium whitespace-nowrap"
                                >
                                    {{ formatearMoneda(tarifa.precio) }}
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        formatearFecha(
                                            tarifa.fecha_inicio_vigencia,
                                        )
                                    }}
                                    →
                                    {{
                                        formatearFecha(
                                            tarifa.fecha_fin_vigencia,
                                        )
                                    }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesVigencia(
                                                estadoVigencia(tarifa, hoy),
                                            )
                                        "
                                    >
                                        {{ estadoVigencia(tarifa, hoy) }}
                                    </Badge>
                                </td>
                                <td
                                    v-if="permisos.editar || permisos.eliminar"
                                    class="px-4 py-3.5 text-right align-middle"
                                >
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <Button
                                            v-if="permisos.editar"
                                            variant="outline"
                                            size="sm"
                                            :data-test="`editar-tarifa-${tarifa.id_tarifa}`"
                                            @click="abrirEdicion(tarifa)"
                                        >
                                            <Pencil class="size-3.5" />
                                            <span>Editar</span>
                                        </Button>
                                        <Button
                                            v-if="permisos.eliminar"
                                            variant="destructive"
                                            size="sm"
                                            :data-test="`eliminar-tarifa-${tarifa.id_tarifa}`"
                                            @click="
                                                solicitarEliminacion(tarifa)
                                            "
                                        >
                                            <Trash2 class="size-3.5" />
                                            <span>Eliminar</span>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <DescuentosLey
            :reglas="reglas"
            :categorias="categoriasConDescuento"
            :hoy="hoy"
            :permisos="permisos"
            :con-historial="conHistorial"
        />

        <Cotizador :rutas="rutas" :tipos-pasajero="tiposPasajero" :hoy="hoy" />

        <!-- Diálogo para crear o editar una tarifa -->
        <Dialog v-model:open="dialogoFormularioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                tarifaEnEdicion
                                    ? 'Editar tarifa'
                                    : 'Nueva tarifa'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            La tarifa Adulto es la base de los descuentos.
                            Cambiar el precio de una tarifa que ya rigió guarda
                            una versión nueva y conserva la anterior.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label>Ruta *</Label>
                            <Select v-model="formulario.id_ruta">
                                <SelectTrigger data-test="select-ruta">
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
                                        {{ ruta.codigo_ruta }} ·
                                        {{ ruta.nombre }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.id_ruta" />
                        </div>

                        <div class="grid gap-2">
                            <Label>Tipo de pasajero *</Label>
                            <Select v-model="formulario.tipo_pasajero">
                                <SelectTrigger data-test="select-tipo">
                                    <SelectValue
                                        placeholder="Selecciona un tipo"
                                    />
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
                                :message="formulario.errors.tipo_pasajero"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="tarifa-precio">Precio (USD) *</Label>
                            <Input
                                id="tarifa-precio"
                                v-model="formulario.precio"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                            />
                            <InputError :message="formulario.errors.precio" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="tarifa-inicio">Vigente desde *</Label>
                            <Input
                                id="tarifa-inicio"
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
                            <Label for="tarifa-fin">Vigente hasta</Label>
                            <Input
                                id="tarifa-fin"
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
                                data-test="tarifa-activa"
                                @update:model-value="
                                    formulario.activa = $event === true
                                "
                            />
                            <span>Tarifa activa</span>
                        </label>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cancelar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="
                                formulario.processing ||
                                !formulario.id_ruta ||
                                !formulario.tipo_pasajero
                            "
                            data-test="guardar-tarifa"
                        >
                            {{
                                formulario.processing
                                    ? 'Guardando...'
                                    : 'Guardar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Diálogo de confirmación para eliminar una tarifa -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar esta tarifa?</DialogTitle>
                    <DialogDescription>
                        Se eliminará la tarifa
                        <strong class="text-foreground">{{
                            tarifaParaEliminar?.tipo_pasajero
                        }}</strong>
                        de
                        <strong class="text-foreground">{{
                            tarifaParaEliminar?.ruta?.nombre
                        }}</strong
                        >. Si ya tiene boletos vendidos, desactívala en su
                        lugar.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancelar</Button
                        >
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="eliminando"
                        data-test="confirmar-eliminar-tarifa"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
