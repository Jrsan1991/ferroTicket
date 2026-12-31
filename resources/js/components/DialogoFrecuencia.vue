<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { store } from '@/actions/App/Http/Controllers/FrecuenciaController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import type { RutaOpcion } from '@/types';

type Props = {
    rutas: RutaOpcion[];
};

defineProps<Props>();

const abierto = defineModel<boolean>('open', { required: true });

const DIAS = [
    { numero: 1, nombre: 'Lun' },
    { numero: 2, nombre: 'Mar' },
    { numero: 3, nombre: 'Mié' },
    { numero: 4, nombre: 'Jue' },
    { numero: 5, nombre: 'Vie' },
    { numero: 6, nombre: 'Sáb' },
    { numero: 7, nombre: 'Dom' },
];

const formulario = useForm({
    id_ruta: '',
    convoy: '',
    hora_salida: '',
    duracion_minutos: '120',
    dias_semana: [] as number[],
    fecha_inicio: '',
    fecha_fin: '',
    capacidad_total: '40',
    precio_base: '',
});

const errorDeDias = computed(
    () =>
        Object.entries(formulario.errors).find(([campo]) =>
            campo.startsWith('dias_semana'),
        )?.[1],
);

function alternarDia(numero: number): void {
    formulario.dias_semana = formulario.dias_semana.includes(numero)
        ? formulario.dias_semana.filter((dia) => dia !== numero)
        : [...formulario.dias_semana, numero];
}

function guardar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            abierto.value = false;
            formulario.reset();
        },
    });
}
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <form class="space-y-6" @submit.prevent="guardar">
                <DialogHeader class="space-y-2">
                    <DialogTitle>Programar una frecuencia</DialogTitle>
                    <DialogDescription>
                        Crea de una vez un viaje por cada día elegido dentro del
                        rango. Las horas son de Ecuador y no pueden cruzarse con
                        otro viaje del mismo convoy.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Ruta *</Label>
                        <Select v-model="formulario.id_ruta">
                            <SelectTrigger data-test="frecuencia-ruta">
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
                                    {{ ruta.estacion_origen }} →
                                    {{ ruta.estacion_destino }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="formulario.errors.id_ruta" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-convoy">Convoy</Label>
                        <Input
                            id="frecuencia-convoy"
                            v-model="formulario.convoy"
                            list="convoyes-registrados"
                            maxlength="60"
                            placeholder="Convoy 1"
                        />
                        <InputError :message="formulario.errors.convoy" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-hora">Hora de salida *</Label>
                        <Input
                            id="frecuencia-hora"
                            v-model="formulario.hora_salida"
                            type="time"
                            required
                        />
                        <InputError :message="formulario.errors.hora_salida" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-duracion">
                            Duración (minutos) *
                        </Label>
                        <Input
                            id="frecuencia-duracion"
                            v-model="formulario.duracion_minutos"
                            type="number"
                            min="1"
                            max="1440"
                            required
                        />
                        <InputError
                            :message="formulario.errors.duracion_minutos"
                        />
                    </div>

                    <div class="grid gap-2 sm:col-span-2">
                        <Label>Días de la semana *</Label>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="dia in DIAS"
                                :key="dia.numero"
                                type="button"
                                size="sm"
                                :variant="
                                    formulario.dias_semana.includes(dia.numero)
                                        ? 'default'
                                        : 'outline'
                                "
                                :aria-pressed="
                                    formulario.dias_semana.includes(dia.numero)
                                "
                                :data-test="`dia-${dia.numero}`"
                                @click="alternarDia(dia.numero)"
                            >
                                {{ dia.nombre }}
                            </Button>
                        </div>
                        <InputError :message="errorDeDias" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-inicio">Desde *</Label>
                        <Input
                            id="frecuencia-inicio"
                            v-model="formulario.fecha_inicio"
                            type="date"
                            required
                        />
                        <InputError :message="formulario.errors.fecha_inicio" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-fin">Hasta *</Label>
                        <Input
                            id="frecuencia-fin"
                            v-model="formulario.fecha_fin"
                            type="date"
                            required
                        />
                        <InputError :message="formulario.errors.fecha_fin" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-capacidad">
                            Capacidad por viaje *
                        </Label>
                        <Input
                            id="frecuencia-capacidad"
                            v-model="formulario.capacidad_total"
                            type="number"
                            min="1"
                            required
                        />
                        <InputError
                            :message="formulario.errors.capacidad_total"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="frecuencia-precio">
                            Precio base (USD) *
                        </Label>
                        <Input
                            id="frecuencia-precio"
                            v-model="formulario.precio_base"
                            type="number"
                            step="0.01"
                            min="0"
                            required
                        />
                        <InputError :message="formulario.errors.precio_base" />
                    </div>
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
                            !formulario.id_ruta ||
                            formulario.dias_semana.length === 0
                        "
                        data-test="guardar-frecuencia"
                    >
                        {{
                            formulario.processing
                                ? 'Programando...'
                                : 'Programar viajes'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
