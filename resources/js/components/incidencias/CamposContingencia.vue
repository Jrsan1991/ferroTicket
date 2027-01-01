<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { PermisosContingencia, TipoContingencia } from '@/types';

type Props = {
    permisos: PermisosContingencia;
    errores: Partial<Record<string, string>>;
};

const props = defineProps<Props>();

const tipo = defineModel<TipoContingencia>('tipo', { required: true });
const minutos = defineModel<string | number>('minutos', { required: true });
const notificar = defineModel<boolean>('notificar', { required: true });

// Solo se ofrece lo que el operador puede hacer de principio a fin.
const opciones = computed(() => [
    { valor: 'Novedad' as const, nombre: 'La salida no cambia', activa: true },
    {
        valor: 'Retraso' as const,
        nombre: 'Saldrá con retraso',
        activa: props.permisos.notificar,
    },
    {
        valor: 'Cancelacion' as const,
        nombre: 'Se cancela el viaje',
        activa: props.permisos.notificar && props.permisos.cancelar,
    },
]);
</script>

<template>
    <div class="grid gap-2 sm:col-span-2">
        <Label>Qué pasa con la salida</Label>
        <Select v-model="tipo">
            <SelectTrigger class="w-full" data-test="select-contingencia">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="opcion in opciones"
                    :key="opcion.valor"
                    :value="opcion.valor"
                    :disabled="!opcion.activa"
                >
                    {{ opcion.nombre }}
                </SelectItem>
            </SelectContent>
        </Select>
        <InputError :message="errores.tipo_contingencia" />
        <p v-if="tipo === 'Cancelacion'" class="text-sm text-destructive">
            El viaje pasará a Cancelado y cada titular recibirá un correo para
            cambiar de fecha o pedir la devolución.
        </p>
        <p v-else-if="tipo === 'Retraso'" class="text-sm text-muted-foreground">
            Cada titular con boleto para esta salida recibirá un correo.
        </p>
    </div>

    <div v-if="tipo === 'Retraso'" class="grid gap-2 sm:col-span-2">
        <Label for="incidencia-minutos">Minutos de retraso *</Label>
        <Input
            id="incidencia-minutos"
            v-model="minutos"
            type="number"
            min="1"
            max="1440"
            required
            data-test="minutos-retraso"
        />
        <InputError :message="errores.minutos_retraso" />
    </div>

    <label
        v-if="tipo === 'Novedad' && permisos.notificar"
        class="flex items-center gap-2 text-sm sm:col-span-2"
    >
        <Checkbox
            :model-value="notificar"
            data-test="notificar-pasajeros"
            @update:model-value="notificar = $event === true"
        />
        <span>Avisar por correo a los pasajeros del viaje</span>
    </label>
</template>
