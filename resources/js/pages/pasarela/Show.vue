<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import TemporizadorBloqueo from '@/components/compra/TemporizadorBloqueo.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatearMoneda } from '@/lib/vigencia';

type Props = {
    cobro: {
        referencia: string;
        monto: string;
        estado: string;
        vigente: boolean;
        segundos: number;
    };
    comercio: string;
    urlResultado: string;
    urlVolver: string;
};

const props = defineProps<Props>();

const form = useForm({ resultado: '' });

function responder(resultado: string): void {
    form.resultado = resultado;
    form.post(props.urlResultado);
}
</script>

<template>
    <main class="flex min-h-screen items-center justify-center bg-muted/30 p-4">
        <Head title="Pasarela de pruebas" />

        <Card class="w-full max-w-md">
            <CardHeader>
                <p
                    class="text-xs font-semibold tracking-wide text-amber-700 uppercase dark:text-amber-300"
                >
                    Entorno de pruebas · no se cobra dinero real
                </p>
                <CardTitle>
                    <h1>Pagar a {{ comercio }}</h1>
                </CardTitle>
                <CardDescription class="font-mono text-xs break-all">
                    {{ cobro.referencia }}
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <p class="text-3xl font-bold" data-test="monto-cobro">
                    {{ formatearMoneda(cobro.monto) }}
                </p>

                <template v-if="cobro.vigente">
                    <TemporizadorBloqueo
                        :segundos="cobro.segundos"
                        texto="Este cobro caduca en"
                        @vencido="router.reload()"
                    />
                    <p class="text-sm text-muted-foreground">
                        Aquí una pasarela real pediría tu tarjeta. Esta no pide
                        ninguna: elige el resultado que quieres probar.
                    </p>
                    <div class="grid gap-2">
                        <Button
                            type="button"
                            :disabled="form.processing"
                            data-test="aprobar-pago"
                            @click="responder('Aprobada')"
                        >
                            Aprobar pago
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            :disabled="form.processing"
                            data-test="rechazar-pago"
                            @click="responder('Rechazada')"
                        >
                            Rechazar pago
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            data-test="abandonar-pago"
                            @click="responder('Abandonada')"
                        >
                            Cancelar y volver
                        </Button>
                    </div>
                </template>
                <template v-else>
                    <p class="text-sm text-muted-foreground" role="status">
                        Este cobro ya no está disponible.
                    </p>
                    <Button as-child>
                        <Link :href="urlVolver">Volver a mi orden</Link>
                    </Button>
                </template>
            </CardContent>
        </Card>
    </main>
</template>
