<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import { update } from '@/routes/alertas/reglas';
import type { ReglaAlerta } from '@/types';

const props = defineProps<{ regla: ReglaAlerta; severidades: string[] }>();

const formulario = useForm({
    umbral: props.regla.umbral,
    ventana_minutos: props.regla.ventana_minutos,
    severidad: props.regla.severidad as string,
    activa: props.regla.activa,
});

function guardar(): void {
    formulario.put(update.url(props.regla.id_regla), { preserveScroll: true });
}
</script>

<template>
    <form
        class="grid gap-3 px-6 py-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_6rem_7rem_9rem_auto_auto] lg:items-end"
        :data-test="`regla-${regla.clave}`"
        @submit.prevent="guardar"
    >
        <div class="sm:col-span-2 lg:col-span-1">
            <p class="text-sm font-medium">{{ regla.nombre }}</p>
            <p class="text-xs text-muted-foreground">{{ regla.descripcion }}</p>
        </div>
        <div class="grid gap-1.5">
            <Label :for="`umbral-${regla.id_regla}`">Veces</Label>
            <Input
                :id="`umbral-${regla.id_regla}`"
                v-model.number="formulario.umbral"
                type="number"
                min="1"
                max="1000"
                required
            />
            <InputError :message="formulario.errors.umbral" />
        </div>
        <div class="grid gap-1.5">
            <Label :for="`ventana-${regla.id_regla}`">En minutos</Label>
            <Input
                :id="`ventana-${regla.id_regla}`"
                v-model.number="formulario.ventana_minutos"
                type="number"
                min="1"
                max="1440"
                required
            />
            <InputError :message="formulario.errors.ventana_minutos" />
        </div>
        <div class="grid gap-1.5">
            <Label :for="`severidad-${regla.id_regla}`">Severidad</Label>
            <Select v-model="formulario.severidad">
                <SelectTrigger
                    :id="`severidad-${regla.id_regla}`"
                    class="w-full"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="severidad in severidades"
                        :key="severidad"
                        :value="severidad"
                    >
                        {{ severidad }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>
        <Label class="flex h-9 items-center gap-2 text-sm">
            <Checkbox
                :model-value="formulario.activa"
                @update:model-value="
                    (valor) => (formulario.activa = valor === true)
                "
            />
            Activa
        </Label>
        <Button
            type="submit"
            size="sm"
            variant="outline"
            :disabled="formulario.processing || !formulario.isDirty"
        >
            Guardar
        </Button>
    </form>
</template>
