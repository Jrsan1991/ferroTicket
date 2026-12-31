<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { etiquetaCategoria } from '@/lib/compra';
import { formatearMoneda } from '@/lib/vigencia';
import type { PasajeroFormulario, TarifaCategoria } from '@/types';

const props = withDefaults(
    defineProps<{
        tarifas: TarifaCategoria[];
        errores?: Record<string, string>;
        categoriasConRespaldo?: string[];
        // Texto junto a cada pasajero, como el asiento que le corresponde.
        etiquetas?: string[];
        permiteQuitar?: boolean;
    }>(),
    {
        errores: () => ({}),
        categoriasConRespaldo: () => [],
        etiquetas: () => [],
        permiteQuitar: false,
    },
);

const pasajeros = defineModel<PasajeroFormulario[]>({ required: true });

function error(indice: number, campo: string): string | undefined {
    return props.errores[`pasajeros.${indice}.${campo}`];
}

function requisito(tipo: string): string | null | undefined {
    return props.tarifas.find((tarifa) => tarifa.tipo_pasajero === tipo)
        ?.requisito;
}

// El selector no refresca solo el texto elegido cuando cambia la tarifa del viaje.
function etiquetaTarifa(tipo: string): string {
    const tarifa = props.tarifas.find((item) => item.tipo_pasajero === tipo);

    return tarifa
        ? `${etiquetaCategoria(tipo)} · ${formatearMoneda(tarifa.precio)}`
        : etiquetaCategoria(tipo);
}

function necesitaRespaldo(tipo: string): boolean {
    return props.categoriasConRespaldo.includes(tipo);
}

function adjuntar(indice: number, evento: Event): void {
    pasajeros.value[indice].respaldo =
        (evento.target as HTMLInputElement).files?.[0] ?? null;
}

function quitar(indice: number): void {
    pasajeros.value = pasajeros.value.filter((_, i) => i !== indice);
}

const ayer = new Date(Date.now() - 86_400_000).toISOString().slice(0, 10);
</script>

<template>
    <div class="space-y-4">
        <fieldset
            v-for="(pasajero, indice) in pasajeros"
            :key="pasajero.id_pasajero ?? indice"
            class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
            :data-test="`pasajero-${indice}`"
        >
            <legend class="px-1 text-sm font-medium">
                Pasajero {{ indice + 1 }}
                <span
                    v-if="etiquetas[indice]"
                    class="font-normal text-muted-foreground"
                >
                    · {{ etiquetas[indice] }}
                </span>
            </legend>

            <div
                v-if="permiteQuitar && pasajeros.length > 1"
                class="flex justify-end sm:col-span-2"
            >
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :data-test="`quitar-pasajero-${indice}`"
                    @click="quitar(indice)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    Quitar de la orden
                </Button>
            </div>

            <div class="grid gap-2">
                <Label :for="`nombre-${indice}`">Nombre *</Label>
                <Input
                    :id="`nombre-${indice}`"
                    v-model="pasajero.nombre"
                    required
                    maxlength="60"
                    autocomplete="off"
                />
                <InputError :message="error(indice, 'nombre')" />
            </div>

            <div class="grid gap-2">
                <Label :for="`apellido-${indice}`">Apellido *</Label>
                <Input
                    :id="`apellido-${indice}`"
                    v-model="pasajero.apellido"
                    required
                    maxlength="60"
                    autocomplete="off"
                />
                <InputError :message="error(indice, 'apellido')" />
            </div>

            <div class="grid gap-2">
                <Label :for="`tipo-documento-${indice}`">Documento *</Label>
                <Select v-model="pasajero.tipo_documento">
                    <SelectTrigger
                        :id="`tipo-documento-${indice}`"
                        class="w-full"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="Cedula">Cédula</SelectItem>
                        <SelectItem value="Pasaporte">Pasaporte</SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="error(indice, 'tipo_documento')" />
            </div>

            <div class="grid gap-2">
                <Label :for="`identificacion-${indice}`">
                    Número de documento *
                </Label>
                <Input
                    :id="`identificacion-${indice}`"
                    v-model="pasajero.identificacion"
                    required
                    :inputmode="
                        pasajero.tipo_documento === 'Cedula'
                            ? 'numeric'
                            : 'text'
                    "
                    :maxlength="pasajero.tipo_documento === 'Cedula' ? 10 : 20"
                    autocomplete="off"
                />
                <InputError :message="error(indice, 'identificacion')" />
            </div>

            <div class="grid gap-2">
                <Label :for="`categoria-${indice}`">Categoría *</Label>
                <Select v-model="pasajero.tipo_pasajero">
                    <SelectTrigger
                        :id="`categoria-${indice}`"
                        class="w-full"
                        :data-test="`categoria-${indice}`"
                    >
                        <SelectValue>
                            {{ etiquetaTarifa(pasajero.tipo_pasajero) }}
                        </SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="tarifa in tarifas"
                            :key="tarifa.tipo_pasajero"
                            :value="tarifa.tipo_pasajero"
                        >
                            {{ etiquetaTarifa(tarifa.tipo_pasajero) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p
                    v-if="requisito(pasajero.tipo_pasajero)"
                    class="text-xs text-muted-foreground"
                >
                    Requisito: {{ requisito(pasajero.tipo_pasajero) }}
                </p>
                <InputError :message="error(indice, 'tipo_pasajero')" />
            </div>

            <div class="grid gap-2">
                <Label :for="`nacimiento-${indice}`">
                    Fecha de nacimiento
                </Label>
                <Input
                    :id="`nacimiento-${indice}`"
                    v-model="pasajero.fecha_nacimiento"
                    type="date"
                    :max="ayer"
                />
                <InputError :message="error(indice, 'fecha_nacimiento')" />
            </div>

            <div
                v-if="necesitaRespaldo(pasajero.tipo_pasajero)"
                class="grid gap-2 sm:col-span-2"
            >
                <Label :for="`respaldo-${indice}`">
                    Documento de respaldo (JPG, PNG o PDF, máx. 2 MB)
                </Label>
                <Input
                    :id="`respaldo-${indice}`"
                    type="file"
                    accept=".jpg,.jpeg,.png,.pdf"
                    @change="adjuntar(indice, $event)"
                />
                <p
                    v-if="pasajero.respaldo"
                    class="text-xs text-muted-foreground"
                >
                    Archivo elegido: {{ pasajero.respaldo.name }}
                </p>
                <p
                    v-else-if="pasajero.tiene_respaldo"
                    class="text-xs text-muted-foreground"
                >
                    Ya hay un documento guardado; adjunta otro solo para
                    reemplazarlo.
                </p>
                <InputError :message="error(indice, 'respaldo')" />
            </div>
        </fieldset>
    </div>
</template>
