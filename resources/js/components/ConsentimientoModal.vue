<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PoliticaPrivacidad from '@/components/PoliticaPrivacidad.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { store } from '@/routes/consentimiento';
import { edit as privacidad } from '@/routes/privacidad';

const page = usePage();
const aceptado = ref(false);

// En la pantalla de privacidad no se muestra: quien no acepte puede gestionar allí sus datos.
const abierto = computed(
    () =>
        page.props.privacidad.consentimientoPendiente &&
        page.component !== 'settings/Privacidad',
);
</script>

<template>
    <Dialog :open="abierto">
        <DialogContent
            class="max-h-[90vh] overflow-y-auto"
            :show-close-button="false"
            @escape-key-down.prevent
            @pointer-down-outside.prevent
            @interact-outside.prevent
            data-test="modal-consentimiento"
        >
            <DialogHeader>
                <DialogTitle>Protección de datos personales</DialogTitle>
                <DialogDescription>
                    Para continuar necesitamos tu aceptación de la política
                    vigente (versión {{ page.props.privacidad.version }}).
                </DialogDescription>
            </DialogHeader>

            <PoliticaPrivacidad />

            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="space-y-4"
            >
                <div class="flex items-start gap-3">
                    <Checkbox
                        id="consentimiento-modal"
                        v-model="aceptado"
                        name="consentimiento"
                        class="mt-0.5"
                    />
                    <Label
                        for="consentimiento-modal"
                        class="leading-snug font-normal"
                    >
                        Acepto el tratamiento de mis datos personales según esta
                        política.
                    </Label>
                </div>
                <InputError :message="errors.consentimiento" />

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="processing || !aceptado"
                    data-test="aceptar-consentimiento"
                >
                    <Spinner v-if="processing" />
                    Aceptar y continuar
                </Button>
            </Form>

            <div class="flex justify-between text-sm">
                <TextLink :href="privacidad()">Gestionar mis datos</TextLink>
                <TextLink :href="logout()" as="button">Cerrar sesión</TextLink>
            </div>
        </DialogContent>
    </Dialog>
</template>
