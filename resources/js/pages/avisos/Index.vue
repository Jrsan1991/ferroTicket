<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { MailCheck, RefreshCw } from '@lucide/vue';
import { ref } from 'vue';
import {
    index,
    reenviar,
} from '@/actions/App/Http/Controllers/AvisoController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Envio = {
    id_envio: number;
    tipo: string;
    canal: string;
    destinatario: string;
    asunto: string;
    estado: 'Pendiente' | 'Enviado' | 'Fallido';
    intentos: number;
    ultimo_error: string | null;
    id_mensaje: string | null;
    enviado_en: string | null;
    proximo_intento_en: string | null;
    created_at: string;
    reserva: { codigo_reserva: string } | null;
};

defineProps<{
    envios: Envio[];
    estado: string | null;
    resumen: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Envíos de correo', href: index() }] },
});

const reenviando = ref<number | null>(null);

const estados = ['Enviado', 'Pendiente', 'Fallido'] as const;

function clasesEstado(estado: string): string {
    if (estado === 'Enviado') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300';
    }

    return estado === 'Fallido'
        ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300'
        : 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300';
}

function formatearFechaHora(fecha: string | null): string {
    return fecha
        ? new Intl.DateTimeFormat('es-EC', {
              dateStyle: 'short',
              timeStyle: 'medium',
              timeZone: 'America/Guayaquil',
          }).format(new Date(fecha))
        : '—';
}

function filtrar(estado: string | null): void {
    router.get(index(), estado ? { estado } : {}, { preserveScroll: true });
}

function reintentar(envio: Envio): void {
    reenviando.value = envio.id_envio;
    router.post(
        reenviar(envio.id_envio),
        {},
        {
            preserveScroll: true,
            onFinish: () => (reenviando.value = null),
        },
    );
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Envíos de correo" />

        <Heading
            title="Envíos de correo"
            description="Boletos, facturas, cambios y alertas enviados a pasajeros, con su acuse y sus reintentos."
        />

        <div class="flex flex-wrap gap-2">
            <Button
                size="sm"
                :variant="estado === null ? 'default' : 'outline'"
                @click="filtrar(null)"
            >
                Todos
            </Button>
            <Button
                v-for="opcion in estados"
                :key="opcion"
                size="sm"
                :variant="estado === opcion ? 'default' : 'outline'"
                :data-test="`filtro-${opcion}`"
                @click="filtrar(opcion)"
            >
                {{ opcion }} ({{ resumen[opcion] ?? 0 }})
            </Button>
        </div>

        <Card>
            <CardHeader class="border-b pb-4">
                <CardTitle class="text-base">Registro de envíos</CardTitle>
                <CardDescription>
                    «Enviado» significa que el servidor de correo aceptó el
                    mensaje; no confirma que el pasajero lo haya leído.
                </CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <div
                    v-if="envios.length === 0"
                    class="flex flex-col items-center gap-3 px-6 py-14 text-center text-sm text-muted-foreground"
                >
                    <MailCheck class="size-6" />
                    No hay envíos registrados.
                </div>

                <ul v-else class="divide-y">
                    <li
                        v-for="envio in envios"
                        :key="envio.id_envio"
                        class="flex flex-col gap-2 px-4 py-3 text-sm md:flex-row md:items-center md:justify-between"
                        :data-test="`envio-${envio.id_envio}`"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <p class="font-medium">{{ envio.asunto }}</p>
                            <p class="break-all text-muted-foreground">
                                {{ envio.destinatario }}
                                <template v-if="envio.reserva">
                                    · {{ envio.reserva.codigo_reserva }}
                                </template>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ envio.tipo }} · creado
                                {{ formatearFechaHora(envio.created_at) }} ·
                                {{ envio.intentos }}
                                {{
                                    envio.intentos === 1
                                        ? 'intento'
                                        : 'intentos'
                                }}
                                <template v-if="envio.enviado_en">
                                    · acuse
                                    {{ formatearFechaHora(envio.enviado_en) }}
                                </template>
                            </p>
                            <p
                                v-if="envio.ultimo_error"
                                class="text-xs break-words text-red-700 dark:text-red-300"
                            >
                                {{ envio.ultimo_error }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <Badge
                                variant="outline"
                                :class="clasesEstado(envio.estado)"
                            >
                                {{ envio.estado }}
                            </Badge>
                            <Button
                                v-if="envio.estado !== 'Enviado'"
                                variant="outline"
                                size="sm"
                                :disabled="reenviando === envio.id_envio"
                                @click="reintentar(envio)"
                            >
                                <RefreshCw class="size-3.5" />
                                Reintentar
                            </Button>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
