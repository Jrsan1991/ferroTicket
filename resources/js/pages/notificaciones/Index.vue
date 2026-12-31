<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Bell, BellRing, CheckCheck, Send, Trash2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    destroy,
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/NotificacionController';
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
import type { Notificacion, UsuarioOpcion } from '@/types';

type Props = {
    notificaciones: Notificacion[];
    usuarios: UsuarioOpcion[];
    tipos: string[];
    canales: string[];
    puedeEnviar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notificaciones', href: index() }],
    },
});

const filtro = ref<'TODAS' | 'NO_LEIDAS'>('TODAS');
const dialogoEnvioAbierto = ref(false);
const busquedaDestinatario = ref('');
const notificacionParaEliminar = ref<Notificacion | null>(null);
const dialogoEliminarAbierto = ref(false);
const eliminando = ref(false);

const formulario = useForm({
    id_usuario: '',
    titulo: '',
    mensaje: '',
    tipo: 'General',
    canal: 'Sistema',
});

const noLeidas = computed(
    () => props.notificaciones.filter((n) => !n.leida).length,
);

const notificacionesFiltradas = computed(() =>
    filtro.value === 'NO_LEIDAS'
        ? props.notificaciones.filter((n) => !n.leida)
        : props.notificaciones,
);

const destinatarioSeleccionado = computed(
    () =>
        props.usuarios.find(
            (usuario) => String(usuario.id_usuario) === formulario.id_usuario,
        ) ?? null,
);

// Sugiere hasta 8 usuarios cuyo nombre o apellido coincide con lo escrito.
const sugerenciasDestinatario = computed(() => {
    const termino = busquedaDestinatario.value.trim().toLowerCase();

    return props.usuarios
        .filter((usuario) =>
            `${usuario.nombre} ${usuario.apellido}`
                .toLowerCase()
                .includes(termino),
        )
        .slice(0, 8);
});

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Marca la notificación indicada como leída.
function marcarLeida(notificacion: Notificacion): void {
    useForm({}).submit(update(notificacion.id_notificacion), {
        preserveScroll: true,
    });
}

// Abre el formulario vacío para enviar una notificación.
function abrirEnvio(): void {
    formulario.reset();
    formulario.clearErrors();
    busquedaDestinatario.value = '';
    dialogoEnvioAbierto.value = true;
}

// Asigna el usuario elegido como destinatario y limpia la búsqueda.
function seleccionarDestinatario(usuario: UsuarioOpcion): void {
    formulario.id_usuario = String(usuario.id_usuario);
    busquedaDestinatario.value = '';
}

// Envía la notificación al destinatario elegido.
function enviar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoEnvioAbierto.value = false;
        },
    });
}

// Abre el diálogo de confirmación para eliminar la notificación.
function solicitarEliminacion(notificacion: Notificacion): void {
    notificacionParaEliminar.value = notificacion;
    dialogoEliminarAbierto.value = true;
}

// Elimina la notificación seleccionada y cierra el diálogo al terminar.
function confirmarEliminacion(): void {
    if (!notificacionParaEliminar.value) {
        return;
    }

    eliminando.value = true;

    useForm({}).submit(
        destroy(notificacionParaEliminar.value.id_notificacion),
        {
            preserveScroll: true,
            onFinish: () => {
                eliminando.value = false;
                dialogoEliminarAbierto.value = false;
                notificacionParaEliminar.value = null;
            },
        },
    );
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head title="Notificaciones" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Notificaciones"
                :description="
                    noLeidas > 0
                        ? `Tienes ${noLeidas} notificaciones sin leer.`
                        : 'Estás al día con tus notificaciones.'
                "
            />

            <Button
                v-if="puedeEnviar"
                data-test="enviar-notificacion"
                @click="abrirEnvio"
            >
                <Send class="size-4" />
                <span>Enviar notificación</span>
            </Button>
        </div>

        <div class="flex gap-2">
            <Button
                size="sm"
                :variant="filtro === 'TODAS' ? 'default' : 'outline'"
                @click="filtro = 'TODAS'"
            >
                Todas ({{ notificaciones.length }})
            </Button>
            <Button
                size="sm"
                :variant="filtro === 'NO_LEIDAS' ? 'default' : 'outline'"
                data-test="filtro-no-leidas"
                @click="filtro = 'NO_LEIDAS'"
            >
                Sin leer ({{ noLeidas }})
            </Button>
        </div>

        <div
            v-if="notificacionesFiltradas.length === 0"
            class="flex flex-col items-center justify-center gap-3 rounded-xl border px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted"
            >
                <Bell class="size-6 text-muted-foreground" />
            </div>
            <p class="font-medium text-foreground">
                {{
                    notificaciones.length === 0
                        ? 'No tienes notificaciones'
                        : 'No tienes notificaciones sin leer'
                }}
            </p>
        </div>

        <div v-else class="space-y-3">
            <Card
                v-for="notificacion in notificacionesFiltradas"
                :key="notificacion.id_notificacion"
                class="py-4"
                :class="notificacion.leida ? 'opacity-75' : 'border-primary/40'"
                :data-test="`notificacion-${notificacion.id_notificacion}`"
            >
                <CardHeader class="pb-2">
                    <div class="flex items-start justify-between gap-3">
                        <CardTitle class="flex items-center gap-2 text-base">
                            <BellRing
                                v-if="!notificacion.leida"
                                class="size-4 text-primary"
                            />
                            {{ notificacion.titulo }}
                        </CardTitle>
                        <div class="flex shrink-0 gap-1">
                            <Badge variant="secondary">{{
                                notificacion.tipo
                            }}</Badge>
                            <Badge variant="outline">{{
                                notificacion.canal
                            }}</Badge>
                        </div>
                    </div>
                    <CardDescription>
                        {{ formatearFechaHora(notificacion.created_at) }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <p class="text-sm whitespace-pre-line">
                        {{ notificacion.mensaje }}
                    </p>
                    <div class="flex justify-end gap-2">
                        <Button
                            v-if="!notificacion.leida"
                            variant="outline"
                            size="sm"
                            :data-test="`marcar-leida-${notificacion.id_notificacion}`"
                            @click="marcarLeida(notificacion)"
                        >
                            <CheckCheck class="size-3.5" />
                            <span>Marcar como leída</span>
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            :data-test="`eliminar-notificacion-${notificacion.id_notificacion}`"
                            @click="solicitarEliminacion(notificacion)"
                        >
                            <Trash2 class="size-3.5" />
                            <span>Eliminar</span>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Diálogo para enviar una notificación -->
        <Dialog v-model:open="dialogoEnvioAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <form class="space-y-6" @submit.prevent="enviar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>Enviar notificación</DialogTitle>
                        <DialogDescription>
                            El destinatario la verá en su bandeja de
                            notificaciones.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="notificacion-destinatario"
                                >Destinatario *</Label
                            >

                            <div
                                v-if="destinatarioSeleccionado"
                                class="flex items-center justify-between rounded-md border px-3 py-2 text-sm"
                                data-test="destinatario-seleccionado"
                            >
                                <span>
                                    {{ destinatarioSeleccionado.apellido }}
                                    {{ destinatarioSeleccionado.nombre }}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    aria-label="Quitar destinatario"
                                    @click="formulario.id_usuario = ''"
                                >
                                    <X class="size-3.5" />
                                </Button>
                            </div>

                            <template v-else>
                                <Input
                                    id="notificacion-destinatario"
                                    v-model="busquedaDestinatario"
                                    type="search"
                                    autocomplete="off"
                                    placeholder="Escribe un nombre o apellido"
                                    data-test="buscar-destinatario"
                                />
                                <ul
                                    v-if="busquedaDestinatario.trim()"
                                    class="max-h-44 divide-y overflow-y-auto rounded-md border text-sm"
                                >
                                    <li
                                        v-for="usuario in sugerenciasDestinatario"
                                        :key="usuario.id_usuario"
                                    >
                                        <button
                                            type="button"
                                            class="w-full px-3 py-2 text-left hover:bg-muted"
                                            @click="
                                                seleccionarDestinatario(usuario)
                                            "
                                        >
                                            {{ usuario.apellido }}
                                            {{ usuario.nombre }}
                                        </button>
                                    </li>
                                    <li
                                        v-if="
                                            sugerenciasDestinatario.length === 0
                                        "
                                        class="px-3 py-2 text-muted-foreground"
                                    >
                                        Sin coincidencias
                                    </li>
                                </ul>
                            </template>
                            <InputError
                                :message="formulario.errors.id_usuario"
                            />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="notificacion-titulo">Título *</Label>
                            <Input
                                id="notificacion-titulo"
                                v-model="formulario.titulo"
                                required
                                maxlength="120"
                            />
                            <InputError :message="formulario.errors.titulo" />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="notificacion-mensaje">Mensaje *</Label>
                            <textarea
                                id="notificacion-mensaje"
                                v-model="formulario.mensaje"
                                required
                                rows="4"
                                class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError :message="formulario.errors.mensaje" />
                        </div>

                        <div class="grid gap-2">
                            <Label>Tipo</Label>
                            <Select v-model="formulario.tipo">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="tipo in tipos"
                                        :key="tipo"
                                        :value="tipo"
                                    >
                                        {{ tipo }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.tipo" />
                        </div>

                        <div class="grid gap-2">
                            <Label>Canal</Label>
                            <Select v-model="formulario.canal">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="canal in canales"
                                        :key="canal"
                                        :value="canal"
                                    >
                                        {{ canal }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="formulario.errors.canal" />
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
                            :disabled="
                                formulario.processing || !formulario.id_usuario
                            "
                            data-test="guardar-notificacion"
                        >
                            {{
                                formulario.processing ? 'Enviando...' : 'Enviar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Diálogo de confirmación para eliminar una notificación -->
        <Dialog v-model:open="dialogoEliminarAbierto">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>¿Eliminar esta notificación?</DialogTitle>
                    <DialogDescription>
                        Se eliminará
                        <strong class="text-foreground">{{
                            notificacionParaEliminar?.titulo
                        }}</strong
                        >. Esta acción no se puede deshacer.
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
                        data-test="confirmar-eliminar-notificacion"
                        @click="confirmarEliminacion"
                    >
                        {{ eliminando ? 'Eliminando...' : 'Eliminar' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
