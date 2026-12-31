<script setup lang="ts">
import { LockKeyhole } from '@lucide/vue';
import { computed } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { useCuentaRegresiva } from '@/composables/useCuentaRegresiva';

const props = defineProps<{
    hasta: string;
}>();

const { segundos, tiempo } = useCuentaRegresiva(() => props.hasta);

const horaDesbloqueo = computed(() =>
    new Date(props.hasta).toLocaleTimeString('es-EC', {
        hour: '2-digit',
        minute: '2-digit',
        // De 24 horas: "a. m." terminaría en punto justo antes del punto de la frase.
        hourCycle: 'h23',
    }),
);
</script>

<template>
    <Alert variant="destructive" data-test="alerta-cuenta-bloqueada">
        <LockKeyhole class="size-4" />
        <AlertTitle>
            {{
                segundos > 0
                    ? 'Cuenta bloqueada temporalmente'
                    : 'Bloqueo finalizado'
            }}
        </AlertTitle>
        <AlertDescription>
            <p v-if="segundos > 0">
                Hubo demasiados intentos fallidos. Podrás intentarlo de nuevo a
                las {{ horaDesbloqueo }}.
                <span aria-hidden="true" class="font-semibold tabular-nums">
                    Faltan {{ tiempo }}.
                </span>
            </p>
            <p v-else>Ya puedes intentar iniciar sesión nuevamente.</p>
        </AlertDescription>
    </Alert>
</template>
