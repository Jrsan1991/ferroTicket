<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { MapPin, Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import {
    destroy,
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/EstacionController';
import { index as rutasIndex } from '@/actions/App/Http/Controllers/RutaFerroviariaController';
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
import type { Estacion, PermisosGestion } from '@/types';

type Props = {
    estaciones: Estacion[];
    permisos: PermisosGestion;
};

defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Rutas', href: rutasIndex() },
            { title: 'Estaciones', href: index() },
        ],
    },
});

const enEdicion = ref<Estacion | null>(null);
const paraEliminar = ref<Estacion | null>(null);
const dialogoFormulario = ref(false);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    nombre: '',
    referencia: '',
    estado: 'Activa',
});

function abrirCreacion(): void {
    enEdicion.value = null;
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function abrirEdicion(estacion: Estacion): void {
    enEdicion.value = estacion;
    formulario.clearErrors();
    formulario.nombre = estacion.nombre;
    formulario.referencia = estacion.referencia ?? '';
    formulario.estado = estacion.estado;
    dialogoFormulario.value = true;
}

function guardar(): void {
    const destino = enEdicion.value
        ? update(enEdicion.value.id_estacion)
        : store();

    formulario
        .transform((datos) => ({
            ...datos,
            referencia: datos.referencia || null,
        }))
        .submit(destino, {
            preserveScroll: true,
            onSuccess: () => {
                dialogoFormulario.value = false;
            },
        });
}

function solicitarEliminacion(estacion: Estacion): void {
    paraEliminar.value = estacion;
    dialogoEliminar.value = true;
}

function confirmarEliminacion(): void {
    if (!paraEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(destroy(paraEliminar.value.id_estacion), {
        preserveScroll: true,
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminar.value = false;
            paraEliminar.value = null;
        },
    });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Estaciones" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Estaciones y paradas"
                description="Catálogo de puntos de parada que componen las rutas."
            />

            <Button
                v-if="permisos.crear"
                data-test="nueva-estacion"
                @click="abrirCreacion"
            >
                <Plus class="size-4" />
                <span>Nueva estación</span>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <CardTitle class="text-base">Listado de estaciones</CardTitle>
                <CardDescription>
                    {{ estaciones.length }} estaciones registradas
                </CardDescription>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="estaciones.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <MapPin class="size-8 text-muted-foreground" />
                    <p class="font-medium text-foreground">
                        Aún no hay estaciones registradas
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Nombre</th>
                                <th class="px-4 py-3">Referencia</th>
                                <th class="px-4 py-3">Rutas</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="estacion in estaciones"
                                :key="estacion.id_estacion"
                                :data-test="`fila-estacion-${estacion.id_estacion}`"
                            >
                                <td class="px-4 py-3.5 font-medium">
                                    {{ estacion.nombre }}
                                </td>
                                <td class="px-4 py-3.5 text-muted-foreground">
                                    {{ estacion.referencia ?? '—' }}
                                </td>
                                <td class="px-4 py-3.5">
                                    {{ estacion.rutas_count ?? 0 }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <Badge variant="outline">{{
                                        estacion.estado
                                    }}</Badge>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <Button
                                            v-if="permisos.editar"
                                            variant="outline"
                                            size="sm"
                                            @click="abrirEdicion(estacion)"
                                        >
                                            <Pencil class="size-3.5" />
                                            <span>Editar</span>
                                        </Button>
                                        <Button
                                            v-if="permisos.eliminar"
                                            variant="destructive"
                                            size="sm"
                                            @click="
                                                solicitarEliminacion(estacion)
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

        <!-- Diálogo para crear o editar una estación -->
        <Dialog v-model:open="dialogoFormulario">
            <DialogContent>
                <form class="space-y-6" @submit.prevent="guardar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{
                                enEdicion ? 'Editar estación' : 'Nueva estación'
                            }}
                        </DialogTitle>
                        <DialogDescription>
                            Una estación inactiva no se puede agregar a rutas.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4">
                        <div class="grid gap-2">
                            <Label for="estacion-nombre">Nombre *</Label>
                            <Input
                                id="estacion-nombre"
                                v-model="formulario.nombre"
                                required
                                maxlength="80"
                            />
                            <InputError :message="formulario.errors.nombre" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="estacion-referencia">Referencia</Label>
                            <Input
                                id="estacion-referencia"
                                v-model="formulario.referencia"
                                maxlength="160"
                                placeholder="Dirección o punto de referencia"
                            />
                            <InputError
                                :message="formulario.errors.referencia"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label>Estado</Label>
                            <Select v-model="formulario.estado">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="Activa"
                                        >Activa</SelectItem
                                    >
                                    <SelectItem value="Inactiva"
                                        >Inactiva</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.estado" />
                        </div>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cancelar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="formulario.processing"
                            data-test="guardar-estacion"
                        >
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoEliminar">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar esta estación?</DialogTitle>
                    <DialogDescription>
                        Se eliminará
                        <strong class="text-foreground">{{
                            paraEliminar?.nombre
                        }}</strong
                        >. No es posible si es parada de alguna ruta.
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
                        @click="confirmarEliminacion"
                    >
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
