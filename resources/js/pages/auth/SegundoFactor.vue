<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useCuentaRegresiva } from '@/composables/useCuentaRegresiva';
import { logout } from '@/routes';
import { reenviar, store } from '@/routes/segundo-factor';

defineOptions({
    layout: {
        title: 'Verificación de seguridad',
        description: 'Confirma que eres tú para entrar al panel',
    },
});

const props = defineProps<{
    correo: string;
    expiraEn?: string | null;
    reenvioEn?: string | null;
}>();

const codigo = ref('');

const { segundos: vigencia, tiempo: tiempoVigencia } = useCuentaRegresiva(
    () => props.expiraEn,
);
const { segundos: espera, tiempo: tiempoEspera } = useCuentaRegresiva(
    () => props.reenvioEn,
);
</script>

<template>
    <Head title="Verificación de seguridad" />

    <div class="space-y-6 text-center">
        <p class="text-sm text-muted-foreground">
            Enviamos un código de 6 dígitos a
            <strong class="text-foreground">{{ correo }}</strong>.
        </p>

        <Form
            v-bind="store.form()"
            reset-on-error
            @error="codigo = ''"
            v-slot="{ errors, processing }"
            class="space-y-4"
        >
            <input type="hidden" name="codigo" :value="codigo" />

            <div class="flex justify-center">
                <InputOTP
                    id="codigo"
                    v-model="codigo"
                    :maxlength="6"
                    :disabled="processing"
                    aria-label="Código de verificación"
                    autofocus
                >
                    <InputOTPGroup>
                        <InputOTPSlot
                            v-for="index in 6"
                            :key="index"
                            :index="index - 1"
                        />
                    </InputOTPGroup>
                </InputOTP>
            </div>

            <InputError :message="errors.codigo" />

            <p
                v-if="expiraEn"
                role="timer"
                class="text-sm text-muted-foreground tabular-nums"
                data-test="vigencia-codigo"
            >
                <template v-if="vigencia > 0">
                    El código vence en {{ tiempoVigencia }}.
                </template>
                <template v-else>
                    El código venció. Solicita uno nuevo.
                </template>
            </p>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing || codigo.length < 6"
                data-test="verificar-codigo"
            >
                <Spinner v-if="processing" />
                Verificar
            </Button>
        </Form>

        <Form v-bind="reenviar.form()" v-slot="{ errors, processing }">
            <Button
                type="submit"
                variant="outline"
                class="w-full tabular-nums"
                :disabled="processing || espera > 0"
                data-test="reenviar-codigo"
            >
                <Spinner v-if="processing" />
                {{
                    espera > 0
                        ? `Reenviar código en ${tiempoEspera}`
                        : 'Reenviar código'
                }}
            </Button>
            <InputError class="mt-2" :message="errors.codigo" />
        </Form>

        <p class="text-xs text-muted-foreground">
            ¿Prefieres una aplicación autenticadora? Actívala en Ajustes →
            Seguridad cuando hayas ingresado.
        </p>

        <TextLink :href="logout()" as="button" class="text-sm">
            Cerrar sesión
        </TextLink>
    </div>
</template>
