<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Eye, QrCode, ScanLine, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    index,
    show,
    store,
} from '@/actions/App/Http/Controllers/ValidacionAbordajeController';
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
import type { ValidacionDetalle } from '@/types';

type Props = {
    validaciones: ValidacionDetalle[];
    puedeRegistrar: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Validaciones', href: index() }],
    },
});

const busqueda = ref('');
const filtroResultado = ref<'TODOS' | 'Aprobado' | 'Rechazado'>('TODOS');
const dialogoAbierto = ref(false);

const formulario = useForm({
    codigo_boleto: '',
    estacion: '',
    observacion: '',
});

// Filtra las validaciones por boleto, estación, pasajero y resultado.
const validacionesFiltradas = computed(() => {
    const termino = busqueda.value.trim().toLowerCase();

    return props.validaciones.filter((validacion) => {
        if (
            filtroResultado.value !== 'TODOS' &&
            validacion.resultado !== filtroResultado.value
        ) {
            return false;
        }

        if (!termino) {
            return true;
        }

        const pasajero = validacion.boleto?.pasajero;

        return [
            validacion.boleto?.codigo_boleto ?? '',
            validacion.estacion,
            pasajero ? `${pasajero.nombre} ${pasajero.apellido}` : '',
        ].some((campo) => campo.toLowerCase().includes(termino));
    });
});

// Devuelve las clases visuales según el resultado de la validación.
function clasesResultado(resultado: string): string {
    return resultado === 'Aprobado'
        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300'
        : 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300';
}

// Formatea una fecha ISO en formato legible en español.
function formatearFechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(fecha));
}

// Abre el formulario de escaneo conservando la última estación usada.
function abrirValidacion(): void {
    formulario.reset('codigo_boleto', 'observacion');
    formulario.clearErrors();
    dialogoAbierto.value = true;
}

// Envía el código del boleto escaneado y deja listo el campo para el siguiente.
function validar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            codigo_boleto: datos.codigo_boleto.trim(),
            observacion: datos.observacion || null,
        }))
        .submit(store(), {
            preserveScroll: true,
            onSuccess: () => {
                formulario.reset('codigo_boleto', 'observacion');
            },
        });
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Validaciones de abordaje" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <Heading
                title="Validaciones de abordaje"
                description="Control de acceso de los boletos escaneados en cada estación."
            />

            <Button
                v-if="puedeRegistrar"
                data-test="validar-boleto"
                @click="abrirValidacion"
            >
                <ScanLine class="size-4" />
                <span>Validar boleto</span>
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <div
                    class="flex flex-col justify-between gap-4 md:flex-row md:items-center"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Historial de validaciones</CardTitle
                        >
                        <CardDescription>
                            Mostrando {{ validacionesFiltradas.length }} de
                            {{ validaciones.length }} validaciones
                        </CardDescription>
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
                                placeholder="Buscar boleto, estación o pasajero..."
                                class="pl-9"
                                data-test="buscar-validaciones-input"
                            />
                        </div>

                        <Select v-model="filtroResultado">
                            <SelectTrigger
                                class="w-full sm:w-44"
                                aria-label="Filtrar por resultado"
                            >
                                <SelectValue placeholder="Resultado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="TODOS"
                                    >Todos los resultados</SelectItem
                                >
                                <SelectItem value="Aprobado"
                                    >Aprobado</SelectItem
                                >
                                <SelectItem value="Rechazado"
                                    >Rechazado</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-0">
                <div
                    v-if="validacionesFiltradas.length === 0"
                    class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <QrCode class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium text-foreground">
                        {{
                            validaciones.length === 0
                                ? 'Aún no hay validaciones registradas'
                                : 'No se encontraron validaciones con esos filtros'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Boleto</th>
                                <th class="px-4 py-3">Pasajero</th>
                                <th class="px-4 py-3">Estación</th>
                                <th class="px-4 py-3">Resultado</th>
                                <th class="px-4 py-3">Fecha y hora</th>
                                <th class="px-4 py-3 text-right">Detalle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="validacion in validacionesFiltradas"
                                :key="validacion.id_validacion"
                                class="transition-colors hover:bg-muted/30"
                                :data-test="`fila-validacion-${validacion.id_validacion}`"
                            >
                                <td
                                    class="px-4 py-3.5 align-middle font-mono text-xs font-semibold"
                                >
                                    {{ validacion.boleto?.codigo_boleto }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ validacion.boleto?.pasajero?.nombre }}
                                    {{ validacion.boleto?.pasajero?.apellido }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    {{ validacion.estacion }}
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <Badge
                                        variant="outline"
                                        :class="
                                            clasesResultado(
                                                validacion.resultado,
                                            )
                                        "
                                    >
                                        {{ validacion.resultado }}
                                    </Badge>
                                </td>
                                <td
                                    class="px-4 py-3.5 align-middle text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        formatearFechaHora(
                                            validacion.fecha_hora_validacion,
                                        )
                                    }}
                                </td>
                                <td class="px-4 py-3.5 text-right align-middle">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="
                                                show(validacion.id_validacion)
                                            "
                                            prefetch
                                            :data-test="`ver-validacion-${validacion.id_validacion}`"
                                        >
                                            <Eye class="size-3.5" />
                                            <span>Ver</span>
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Diálogo para validar un boleto escaneado -->
        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="sm:max-w-lg">
                <form class="space-y-6" @submit.prevent="validar">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>Validar boleto</DialogTitle>
                        <DialogDescription>
                            Ingresa o escanea el código del boleto. Si es válido
                            se marca como usado; cada intento queda registrado.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4">
                        <div class="grid gap-2">
                            <Label for="validacion-codigo"
                                >Código del boleto *</Label
                            >
                            <Input
                                id="validacion-codigo"
                                v-model="formulario.codigo_boleto"
                                required
                                autofocus
                                autocomplete="off"
                                class="font-mono"
                                data-test="codigo-boleto"
                            />
                            <InputError
                                :message="formulario.errors.codigo_boleto"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="validacion-estacion">Estación *</Label>
                            <Input
                                id="validacion-estacion"
                                v-model="formulario.estacion"
                                required
                                maxlength="80"
                            />
                            <InputError :message="formulario.errors.estacion" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="validacion-observacion"
                                >Observación</Label
                            >
                            <Input
                                id="validacion-observacion"
                                v-model="formulario.observacion"
                            />
                            <InputError
                                :message="formulario.errors.observacion"
                            />
                        </div>
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary"
                                >Cerrar</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="formulario.processing"
                            data-test="confirmar-validacion"
                        >
                            {{
                                formulario.processing
                                    ? 'Validando...'
                                    : 'Validar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
