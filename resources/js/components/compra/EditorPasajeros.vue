<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormularioPasajeros from '@/components/compra/FormularioPasajeros.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { PasajeroFormulario, TarifaCategoria } from '@/types';

/**
 * Corrige o quita los pasajeros de una orden que aún no se paga.
 */
const props = defineProps<{
    // Ruta que recibe la corrección con método PUT.
    url: string;
    pasajeros: PasajeroFormulario[];
    // Asiento de cada pasajero, por su identificador.
    asientos: Record<number, string>;
    tarifas: TarifaCategoria[];
    categoriasConRespaldo: string[];
}>();

const emit = defineEmits<{ cerrar: [] }>();

const form = useForm<{ pasajeros: PasajeroFormulario[] }>({
    pasajeros: props.pasajeros.map((pasajero) => ({ ...pasajero })),
});

const errores = computed(() => form.errors as Record<string, string>);

const etiquetas = computed(() =>
    form.pasajeros.map(
        (pasajero) => props.asientos[pasajero.id_pasajero ?? 0] ?? '',
    ),
);

function guardar(): void {
    // Los archivos solo viajan en una petición POST, así que el PUT se simula.
    form.transform((datos) => ({ ...datos, _method: 'put' })).post(props.url, {
        preserveScroll: true,
        onSuccess: () => emit('cerrar'),
    });
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="guardar">
        <FormularioPasajeros
            v-model="form.pasajeros"
            :tarifas="tarifas"
            :errores="errores"
            :categorias-con-respaldo="categoriasConRespaldo"
            :etiquetas="etiquetas"
            permite-quitar
        />
        <InputError :message="errores.pasajeros" />
        <p class="text-sm text-muted-foreground">
            Al quitar un pasajero se libera su asiento y el total se vuelve a
            calcular.
        </p>
        <div class="flex justify-end gap-2">
            <Button type="button" variant="outline" @click="emit('cerrar')">
                Descartar
            </Button>
            <Button
                type="submit"
                :disabled="form.processing"
                data-test="guardar-pasajeros"
            >
                Guardar cambios
            </Button>
        </div>
    </form>
</template>
