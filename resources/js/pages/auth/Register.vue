<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import CasillaConsentimiento from '@/components/CasillaConsentimiento.vue';
import InputError from '@/components/InputError.vue';
import MedidorContrasena from '@/components/MedidorContrasena.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Crear cuenta de turista',
        description: 'Completa tus datos para reservar tu viaje',
    },
});

const password = ref('');
const consentimiento = ref(false);
</script>

<template>
    <Head title="Crear cuenta" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-2">
                    <Label for="nombre">Nombre</Label>
                    <Input
                        id="nombre"
                        type="text"
                        required
                        v-focus
                        autocomplete="given-name"
                        name="nombre"
                        :aria-invalid="errors.nombre ? true : undefined"
                    />
                    <InputError :message="errors.nombre" />
                </div>

                <div class="grid content-start gap-2">
                    <Label for="apellido">Apellido</Label>
                    <Input
                        id="apellido"
                        type="text"
                        required
                        autocomplete="family-name"
                        name="apellido"
                        :aria-invalid="errors.apellido ? true : undefined"
                    />
                    <InputError :message="errors.apellido" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="identificacion">Cédula o pasaporte</Label>
                <Input
                    id="identificacion"
                    type="text"
                    required
                    maxlength="10"
                    name="identificacion"
                    :aria-invalid="errors.identificacion ? true : undefined"
                />
                <InputError :message="errors.identificacion" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Correo electrónico</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    autocomplete="email"
                    name="email"
                    placeholder="nombre@ejemplo.com"
                    :aria-invalid="errors.email ? true : undefined"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="username">Nombre de usuario</Label>
                <Input
                    id="username"
                    type="text"
                    required
                    maxlength="60"
                    autocomplete="username"
                    name="username"
                    :aria-invalid="errors.username ? true : undefined"
                />
                <InputError :message="errors.username" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Contraseña</Label>
                <PasswordInput
                    id="password"
                    v-model="password"
                    required
                    autocomplete="new-password"
                    name="password"
                    :passwordrules="passwordRules"
                    :aria-invalid="errors.password ? true : undefined"
                />
                <MedidorContrasena
                    :password="password"
                    :reglas="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirmar contraseña</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    autocomplete="new-password"
                    name="password_confirmation"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <CasillaConsentimiento
                v-model="consentimiento"
                :error="errors.consentimiento"
            />

            <Button
                type="submit"
                class="mt-2 w-full"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Crear cuenta
            </Button>
        </div>

        <p class="text-center text-sm text-muted-foreground">
            ¿Ya tienes cuenta?
            <TextLink :href="login()">Inicia sesión</TextLink>
        </p>
    </Form>
</template>
