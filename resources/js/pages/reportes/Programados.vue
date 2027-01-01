<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Pause, Pencil, Play, Send, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { index as reportes } from '@/routes/reportes';
import {
    destroy,
    enviar,
    estado,
    index,
    store,
    update,
} from '@/routes/reportes/programados';
import type { EjecucionReporte, ReporteProgramado } from '@/types';

type Props = {
    programados: ReporteProgramado[];
    historial: EjecucionReporte[];
    elegido: number | null;
    opciones: {
        rutas: { id_ruta: number; nombre: string }[];
        tarifas: { valor: string; etiqueta: string }[];
        canales: string[];
        agrupaciones: Record<string, string>;
    };
    correoPropio: string;
    zonaHoraria: string;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Reportes', href: reportes() },
            { title: 'Envíos programados', href: index() },
        ],
    },
});

const TODOS = 'TODOS';
const DIAS = [
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
    'Domingo',
];
const FRECUENCIAS = {
    diaria: 'Diaria',
    semanal: 'Semanal',
    mensual: 'Mensual',
};
const FORMATOS = { pdf: 'PDF', xlsx: 'Excel (XLSX)', json: 'JSON' };

const inicial = () => ({
    nombre: '',
    frecuencia: 'diaria' as string,
    hora: '07:00',
    dia_semana: '1',
    dia_mes: '1',
    formato: 'pdf' as string,
    destinatarios: props.correoPropio,
    id_ruta: TODOS,
    tarifa: TODOS,
    canal: TODOS,
    agrupar: 'ruta',
});

const formulario = useForm(inicial());
const editando = ref<number | null>(null);

// Los errores de un correo llegan como "destinatarios.0": se muestran juntos.
const errorDestinatarios = computed(
    () =>
        Object.entries(formulario.errors as Record<string, string>).find(
            ([campo]) => campo.startsWith('destinatarios'),
        )?.[1],
);

function guardar(): void {
    const elegidos = (valor: string) => (valor === TODOS ? null : valor);
    const opciones = {
        preserveScroll: true,
        onSuccess: () => cancelarEdicion(),
    };
    const envio = formulario.transform((datos) => ({
        ...datos,
        destinatarios: datos.destinatarios.split(/[\s,;]+/).filter(Boolean),
        id_ruta: elegidos(datos.id_ruta),
        tarifa: elegidos(datos.tarifa),
        canal: elegidos(datos.canal),
    }));

    if (editando.value === null) {
        envio.post(store.url(), opciones);
    } else {
        envio.put(update.url(editando.value), opciones);
    }
}

function editar(programado: ReporteProgramado): void {
    editando.value = programado.id_programado;
    formulario.clearErrors();
    Object.assign(formulario, {
        nombre: programado.nombre,
        frecuencia: programado.frecuencia,
        hora: programado.hora,
        dia_semana: String(programado.dia_semana ?? 1),
        dia_mes: String(programado.dia_mes ?? 1),
        formato: programado.formato,
        destinatarios: programado.destinatarios.join(', '),
        id_ruta: programado.filtros?.id_ruta
            ? String(programado.filtros.id_ruta)
            : TODOS,
        tarifa: programado.filtros?.tarifa ?? TODOS,
        canal: programado.filtros?.canal ?? TODOS,
        agrupar: programado.filtros?.agrupar ?? 'ruta',
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cancelarEdicion(): void {
    editando.value = null;
    formulario.clearErrors();
    Object.assign(formulario, inicial());
}

function alternar(programado: ReporteProgramado): void {
    router.patch(
        estado.url(programado.id_programado),
        { activo: !programado.activo },
        { preserveScroll: true },
    );
}

const enviando = ref<number | null>(null);

function enviarAhora(programado: ReporteProgramado): void {
    router.post(
        enviar.url(programado.id_programado),
        {},
        {
            preserveScroll: true,
            onStart: () => (enviando.value = programado.id_programado),
            onFinish: () => (enviando.value = null),
        },
    );
}

const porEliminar = ref<ReporteProgramado | null>(null);

function eliminar(): void {
    if (porEliminar.value === null) {
        return;
    }

    router.delete(destroy.url(porEliminar.value.id_programado), {
        preserveScroll: true,
        onFinish: () => (porEliminar.value = null),
    });
}

function verHistorial(valor: string): void {
    router.get(index.url(), valor === TODOS ? {} : { programado: valor }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['historial', 'elegido'],
    });
}

function cuando(programado: ReporteProgramado): string {
    if (programado.frecuencia === 'semanal') {
        return `Cada ${DIAS[(programado.dia_semana ?? 1) - 1].toLowerCase()} a las ${programado.hora}, con los 7 días anteriores`;
    }

    if (programado.frecuencia === 'mensual') {
        return `El día ${programado.dia_mes} de cada mes a las ${programado.hora}, con el mes anterior`;
    }

    return `Cada día a las ${programado.hora}, con el día anterior`;
}

// Las horas se muestran como se programaron: en la de Ecuador.
function fechaHora(fecha: string | null): string {
    return fecha
        ? new Intl.DateTimeFormat('es-EC', {
              dateStyle: 'short',
              timeStyle: 'short',
              timeZone: props.zonaHoraria,
          }).format(new Date(fecha))
        : '—';
}

function dia(fecha: string): string {
    return fecha.slice(0, 10).split('-').reverse().join('/');
}

function periodo(ejecucion: EjecucionReporte): string {
    const desde = dia(ejecucion.periodo_desde);
    const hasta = dia(ejecucion.periodo_hasta);

    return desde === hasta ? desde : `${desde} al ${hasta}`;
}

function entregados(ejecucion: EjecucionReporte): string {
    const enviados = ejecucion.entregas.filter(
        (entrega) => entrega.enviado_en !== null,
    ).length;

    return `${enviados} de ${ejecucion.entregas.length}`;
}

function variante(valor: string): 'secondary' | 'destructive' | 'outline' {
    return valor === 'Enviado'
        ? 'secondary'
        : valor === 'Fallido'
          ? 'destructive'
          : 'outline';
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
        <Head title="Envíos programados" />

        <div
            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"
        >
            <Heading
                title="Envíos programados"
                description="El sistema genera el reporte y lo manda por correo en el horario que indiques (hora de Ecuador)."
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="reportes()">
                    <ArrowLeft class="size-4" />
                    Volver a reportes
                </Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">
                    {{ editando === null ? 'Nuevo envío' : 'Editar envío' }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    @submit.prevent="guardar"
                >
                    <div class="grid content-start gap-1.5 sm:col-span-2">
                        <Label for="envio-nombre">Nombre</Label>
                        <Input
                            id="envio-nombre"
                            v-model="formulario.nombre"
                            maxlength="120"
                            placeholder="Ventas del día"
                            required
                        />
                        <InputError :message="formulario.errors.nombre" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-frecuencia">Frecuencia</Label>
                        <Select v-model="formulario.frecuencia">
                            <SelectTrigger id="envio-frecuencia" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(nombre, valor) in FRECUENCIAS"
                                    :key="valor"
                                    :value="valor"
                                    >{{ nombre }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <InputError :message="formulario.errors.frecuencia" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-hora">Hora</Label>
                        <Input
                            id="envio-hora"
                            v-model="formulario.hora"
                            type="time"
                            required
                        />
                        <InputError :message="formulario.errors.hora" />
                    </div>
                    <div
                        v-if="formulario.frecuencia === 'semanal'"
                        class="grid content-start gap-1.5"
                    >
                        <Label for="envio-dia-semana">Día de la semana</Label>
                        <Select v-model="formulario.dia_semana">
                            <SelectTrigger id="envio-dia-semana" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(nombre, posicion) in DIAS"
                                    :key="nombre"
                                    :value="String(posicion + 1)"
                                    >{{ nombre }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <InputError :message="formulario.errors.dia_semana" />
                    </div>
                    <div
                        v-if="formulario.frecuencia === 'mensual'"
                        class="grid content-start gap-1.5"
                    >
                        <Label for="envio-dia-mes">Día del mes (1 a 28)</Label>
                        <Input
                            id="envio-dia-mes"
                            v-model="formulario.dia_mes"
                            type="number"
                            min="1"
                            max="28"
                            required
                        />
                        <InputError :message="formulario.errors.dia_mes" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-formato">Formato</Label>
                        <Select v-model="formulario.formato">
                            <SelectTrigger id="envio-formato" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(nombre, valor) in FORMATOS"
                                    :key="valor"
                                    :value="valor"
                                    >{{ nombre }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <InputError :message="formulario.errors.formato" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-ruta">Ruta</Label>
                        <Select v-model="formulario.id_ruta">
                            <SelectTrigger id="envio-ruta" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS">Todas</SelectItem>
                                <SelectItem
                                    v-for="ruta in opciones.rutas"
                                    :key="ruta.id_ruta"
                                    :value="String(ruta.id_ruta)"
                                    >{{ ruta.nombre }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-tarifa">Tarifa</Label>
                        <Select v-model="formulario.tarifa">
                            <SelectTrigger id="envio-tarifa" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS">Todas</SelectItem>
                                <SelectItem
                                    v-for="tarifa in opciones.tarifas"
                                    :key="tarifa.valor"
                                    :value="tarifa.valor"
                                    >{{ tarifa.etiqueta }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-canal">Canal de venta</Label>
                        <Select v-model="formulario.canal">
                            <SelectTrigger id="envio-canal" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="TODOS">Todos</SelectItem>
                                <SelectItem
                                    v-for="canal in opciones.canales"
                                    :key="canal"
                                    :value="canal"
                                    >{{ canal }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="envio-agrupar">Agrupar por</Label>
                        <Select v-model="formulario.agrupar">
                            <SelectTrigger id="envio-agrupar" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(
                                        nombre, valor
                                    ) in opciones.agrupaciones"
                                    :key="valor"
                                    :value="String(valor)"
                                    >{{ nombre }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                    </div>
                    <div
                        class="grid content-start gap-1.5 sm:col-span-2 lg:col-span-4"
                    >
                        <Label for="envio-destinatarios">Destinatarios</Label>
                        <Input
                            id="envio-destinatarios"
                            v-model="formulario.destinatarios"
                            required
                        />
                        <p class="text-xs text-muted-foreground">
                            Hasta 10 correos separados por comas. Reciben cifras
                            de ventas: usa solo direcciones de confianza.
                        </p>
                        <InputError :message="errorDestinatarios" />
                    </div>
                    <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                        <Button
                            type="submit"
                            :disabled="formulario.processing"
                            data-test="guardar-envio"
                        >
                            <Spinner v-if="formulario.processing" />
                            {{
                                editando === null
                                    ? 'Programar envío'
                                    : 'Guardar cambios'
                            }}
                        </Button>
                        <Button
                            v-if="editando !== null"
                            type="button"
                            variant="ghost"
                            @click="cancelarEdicion"
                        >
                            Cancelar
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="border-b pb-4">
                <CardTitle class="text-base">Envíos</CardTitle>
                <CardDescription v-if="programados.length === 0"
                    >Todavía no hay ninguno.</CardDescription
                >
            </CardHeader>
            <CardContent class="p-0">
                <ul class="divide-y">
                    <li
                        v-for="programado in programados"
                        :key="programado.id_programado"
                        class="flex flex-col gap-3 px-6 py-4 lg:flex-row lg:items-center lg:justify-between"
                        :data-test="`envio-${programado.id_programado}`"
                    >
                        <div class="min-w-0 space-y-1 text-sm">
                            <p
                                class="flex flex-wrap items-center gap-2 font-medium"
                            >
                                {{ programado.nombre }}
                                <Badge variant="outline">{{
                                    programado.formato.toUpperCase()
                                }}</Badge>
                                <Badge
                                    v-if="!programado.activo"
                                    variant="secondary"
                                    >Pausado</Badge
                                >
                                <Badge
                                    v-if="programado.ultima_ejecucion"
                                    :variant="
                                        variante(
                                            programado.ultima_ejecucion.estado,
                                        )
                                    "
                                >
                                    Último:
                                    {{ programado.ultima_ejecucion.estado }}
                                </Badge>
                            </p>
                            <p class="text-muted-foreground">
                                {{ cuando(programado) }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                Para {{ programado.destinatarios.join(', ') }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Próximo:
                                {{ fechaHora(programado.proximo_envio_en) }} ·
                                Último:
                                {{ fechaHora(programado.ultimo_envio_en) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    enviando === programado.id_programado
                                "
                                :data-test="`enviar-${programado.id_programado}`"
                                @click="enviarAhora(programado)"
                            >
                                <Spinner
                                    v-if="enviando === programado.id_programado"
                                />
                                <Send v-else class="size-3.5" />
                                Enviar ahora
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                :data-test="`editar-${programado.id_programado}`"
                                @click="editar(programado)"
                            >
                                <Pencil class="size-3.5" />
                                Editar
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                :data-test="`alternar-${programado.id_programado}`"
                                @click="alternar(programado)"
                            >
                                <Pause
                                    v-if="programado.activo"
                                    class="size-3.5"
                                />
                                <Play v-else class="size-3.5" />
                                {{ programado.activo ? 'Pausar' : 'Reanudar' }}
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                :aria-label="`Eliminar ${programado.nombre}`"
                                @click="porEliminar = programado"
                            >
                                <Trash2 class="size-3.5" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card>
            <CardHeader
                class="flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <CardTitle class="text-base"
                        >Historial de despachos</CardTitle
                    >
                    <CardDescription>Los 50 más recientes.</CardDescription>
                </div>
                <Select
                    :model-value="elegido ? String(elegido) : TODOS"
                    @update:model-value="(valor) => verHistorial(String(valor))"
                >
                    <SelectTrigger
                        class="w-full sm:w-64"
                        aria-label="Filtrar el historial por envío"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="TODOS">Todos los envíos</SelectItem>
                        <SelectItem
                            v-for="programado in programados"
                            :key="programado.id_programado"
                            :value="String(programado.id_programado)"
                        >
                            {{ programado.nombre }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </CardHeader>
            <CardContent class="p-0">
                <p
                    v-if="historial.length === 0"
                    class="px-6 py-10 text-center text-sm text-muted-foreground"
                >
                    Aún no se ha despachado ningún reporte.
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/40 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Programado para</th>
                                <th class="px-4 py-3">Envío</th>
                                <th class="px-4 py-3">Periodo</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3">Entregados</th>
                                <th class="px-4 py-3">Archivo</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="ejecucion in historial"
                                :key="ejecucion.id_ejecucion"
                                :data-test="`ejecucion-${ejecucion.id_ejecucion}`"
                            >
                                <td class="px-4 py-3 text-xs whitespace-nowrap">
                                    {{ fechaHora(ejecucion.programada_para) }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ ejecucion.programado?.nombre }}
                                </td>
                                <td class="px-4 py-3 text-xs whitespace-nowrap">
                                    {{ periodo(ejecucion) }}
                                </td>
                                <td class="px-4 py-3">
                                    <Badge
                                        :variant="variante(ejecucion.estado)"
                                        >{{ ejecucion.estado }}</Badge
                                    >
                                    <p
                                        v-if="ejecucion.error"
                                        class="mt-1 max-w-72 text-xs break-words text-muted-foreground"
                                    >
                                        {{ ejecucion.error }}
                                        <template
                                            v-if="ejecucion.proximo_intento_en"
                                        >
                                            Se reintenta a las
                                            {{
                                                fechaHora(
                                                    ejecucion.proximo_intento_en,
                                                )
                                            }}.
                                        </template>
                                    </p>
                                </td>
                                <td class="px-4 py-3 tabular-nums">
                                    {{ entregados(ejecucion) }}
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <template v-if="ejecucion.nombre_archivo">
                                        {{ ejecucion.nombre_archivo }}
                                        <span
                                            class="block text-muted-foreground"
                                            :title="ejecucion.huella ?? ''"
                                        >
                                            {{
                                                Math.ceil(
                                                    (ejecucion.bytes ?? 0) /
                                                        1024,
                                                )
                                            }}
                                            KB · SHA-256
                                            {{
                                                ejecucion.huella?.slice(0, 12)
                                            }}…
                                        </span>
                                    </template>
                                    <template v-else>—</template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <Dialog
            :open="porEliminar !== null"
            @update:open="(abierto) => !abierto && (porEliminar = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>¿Eliminar este envío?</DialogTitle>
                    <DialogDescription>
                        «{{ porEliminar?.nombre }}» dejará de enviarse y se
                        borrará su historial de despachos.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <Button variant="secondary" @click="porEliminar = null"
                        >Cancelar</Button
                    >
                    <Button
                        variant="destructive"
                        data-test="confirmar-eliminar-envio"
                        @click="eliminar"
                        >Eliminar</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
