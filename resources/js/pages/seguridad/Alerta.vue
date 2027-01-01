<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { watchEffect } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import InsigniaSeveridad from '@/components/seguridad/InsigniaSeveridad.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { index, show, update } from '@/routes/alertas';
import { show as mostrarRegistro } from '@/routes/bitacora';
import type {
    AlertaSeguridad,
    BreadcrumbItem,
    EstadoAlerta,
    RegistroBitacora,
} from '@/types';

type Props = {
    alerta: AlertaSeguridad;
    siguientes: EstadoAlerta[];
    puedeAtender: boolean;
    evidencias: RegistroBitacora[];
};

const props = defineProps<Props>();

watchEffect(() => {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Alertas de seguridad', href: index() },
            {
                title: `Alerta #${props.alerta.id_alerta}`,
                href: show(props.alerta.id_alerta),
            },
        ],
    });
});

const formulario = useForm<{ estado: EstadoAlerta | ''; nota: string }>({
    estado: '',
    nota: '',
});

function atender(estado: EstadoAlerta): void {
    formulario.estado = estado;
    formulario.patch(update.url(props.alerta.id_alerta), {
        preserveScroll: true,
        onSuccess: () => formulario.reset(),
    });
}

function fechaHora(fecha: string): string {
    return new Intl.DateTimeFormat('es-EC', {
        dateStyle: 'medium',
        timeStyle: 'medium',
    }).format(new Date(fecha));
}

function persona(usuario: AlertaSeguridad['usuario']): string {
    return usuario
        ? `${usuario.nombre} ${usuario.apellido}`
        : 'Sin identificar';
}
</script>

<template>
    <div
        class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 rounded-xl p-4 md:p-6"
    >
        <Head :title="`Alerta #${alerta.id_alerta}`" />

        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start"
        >
            <Heading :title="alerta.titulo" :description="alerta.descripcion" />
            <Button variant="outline" size="sm" as-child>
                <Link :href="index()">
                    <ArrowLeft class="size-4" />
                    <span>Volver a las alertas</span>
                </Link>
            </Button>
        </div>

        <Card>
            <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Severidad</span>
                    <InsigniaSeveridad :severidad="alerta.severidad" />
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Estado</span>
                    <Badge
                        :variant="
                            alerta.estado === 'Nueva' ? 'default' : 'secondary'
                        "
                        data-test="estado-alerta"
                    >
                        {{ alerta.estado }}
                    </Badge>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Usuario</span>
                    <span>{{ persona(alerta.usuario) }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Dirección IP</span>
                    <span class="font-mono text-xs">{{
                        alerta.direccion_ip ?? '—'
                    }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground">Detectada</span>
                    <span>{{ fechaHora(alerta.detectada_en) }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-muted-foreground"
                        >Última vez ({{ alerta.ocurrencias }} en total)</span
                    >
                    <span>{{ fechaHora(alerta.ultima_deteccion_en) }}</span>
                </div>
                <div
                    v-if="alerta.resuelta_en"
                    class="flex justify-between gap-4 sm:col-span-2"
                >
                    <span class="text-muted-foreground"
                        >Resuelta por {{ persona(alerta.resolutor) }}</span
                    >
                    <span>{{ fechaHora(alerta.resuelta_en) }}</span>
                </div>
            </CardContent>
        </Card>

        <Card v-if="puedeAtender && siguientes.length > 0">
            <CardHeader>
                <CardTitle class="text-base">Atender</CardTitle>
                <CardDescription
                    >Para resolverla hay que anotar qué se
                    hizo.</CardDescription
                >
            </CardHeader>
            <CardContent class="space-y-3">
                <div class="grid gap-2">
                    <Label for="nota-alerta">Nota de respuesta</Label>
                    <textarea
                        id="nota-alerta"
                        v-model="formulario.nota"
                        rows="3"
                        maxlength="500"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <InputError
                        :message="
                            formulario.errors.nota ?? formulario.errors.estado
                        "
                    />
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="estado in siguientes"
                        :key="estado"
                        :variant="estado === 'Resuelta' ? 'default' : 'outline'"
                        :disabled="formulario.processing"
                        :data-test="`pasar-a-${estado}`"
                        @click="atender(estado)"
                    >
                        {{
                            estado === 'Resuelta'
                                ? 'Resolver'
                                : `Pasar a ${estado}`
                        }}
                    </Button>
                </div>
            </CardContent>
        </Card>

        <Card v-if="alerta.seguimientos && alerta.seguimientos.length > 0">
            <CardHeader>
                <CardTitle class="text-base">Bitácora de respuesta</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <ol class="divide-y text-sm">
                    <li
                        v-for="paso in alerta.seguimientos"
                        :key="paso.id_seguimiento"
                        class="px-6 py-3"
                    >
                        <p class="font-medium">
                            {{ paso.estado_anterior }} → {{ paso.estado_nuevo }}
                        </p>
                        <p v-if="paso.nota" class="whitespace-pre-line">
                            {{ paso.nota }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ persona(paso.usuario) }} ·
                            {{ fechaHora(paso.created_at) }}
                        </p>
                    </li>
                </ol>
            </CardContent>
        </Card>

        <Card v-if="evidencias.length > 0">
            <CardHeader>
                <CardTitle class="text-base"
                    >Evidencias en la bitácora</CardTitle
                >
                <CardDescription
                    >Lo anotado alrededor de la detección, del mismo
                    origen.</CardDescription
                >
            </CardHeader>
            <CardContent class="p-0">
                <ul class="divide-y text-sm">
                    <li
                        v-for="registro in evidencias"
                        :key="registro.id_bitacora"
                        class="flex flex-wrap items-center justify-between gap-2 px-6 py-2"
                    >
                        <span class="flex items-center gap-2">
                            <Badge variant="secondary">{{
                                registro.accion
                            }}</Badge>
                            {{ registro.entidad }}
                        </span>
                        <Link
                            :href="mostrarRegistro(registro.id_bitacora)"
                            class="text-xs text-muted-foreground underline-offset-4 hover:underline"
                        >
                            #{{ registro.id_bitacora }} ·
                            {{ fechaHora(registro.created_at) }}
                        </Link>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
