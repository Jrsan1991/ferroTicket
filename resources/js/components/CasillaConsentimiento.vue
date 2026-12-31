<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PoliticaPrivacidad from '@/components/PoliticaPrivacidad.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

defineProps<{
    error?: string;
}>();

const aceptado = defineModel<boolean>({ default: false });
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-start gap-3">
            <Checkbox
                id="consentimiento"
                v-model="aceptado"
                name="consentimiento"
                class="mt-0.5"
                :aria-invalid="error ? true : undefined"
            />
            <Label for="consentimiento" class="leading-snug font-normal">
                Acepto el tratamiento de mis datos personales según la política
                de protección de datos (LOPDP).
            </Label>
        </div>

        <Dialog>
            <DialogTrigger as-child>
                <Button
                    type="button"
                    variant="link"
                    class="h-auto justify-start p-0"
                    data-test="leer-politica"
                >
                    Leer la política de protección de datos
                </Button>
            </DialogTrigger>
            <DialogContent class="max-h-[85vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Protección de datos personales</DialogTitle>
                    <DialogDescription>
                        Lee cómo se usan tus datos antes de aceptar.
                    </DialogDescription>
                </DialogHeader>
                <PoliticaPrivacidad />
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cerrar</Button
                        >
                    </DialogClose>
                    <DialogClose as-child>
                        <Button type="button" @click="aceptado = true">
                            Aceptar
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <InputError :message="error" />
    </div>
</template>
