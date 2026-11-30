<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Ban, CheckCircle2, Clock, FilePlus2, XCircle } from '@lucide/vue';
import { computed } from 'vue';
import GraficoVentas from '@/components/dashboard/GraficoVentas.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { importe } from '@/lib/importe';
import { dashboard } from '@/routes';
import { emitir } from '@/routes/facturacion';
import { index as listado } from '@/routes/facturacion/comprobantes';

const props = defineProps<{
    resumen: {
        entorno: string;
        hoy: { total: number; anterior: number };
        mes: { total: number; anterior: number; dolares: number };
        emitidos: { total: number; anterior: number };
        porRevisar: { pendientes: number; rechazados: number };
        dias: { fecha: string; total: number; anterior: number }[];
        tipos: { tipo: string; cantidad: number; total: number }[];
        productos: { descripcion: string; cantidad: number; total: number }[];
        recientes: {
            id: number;
            numero: string;
            tipo: string;
            cliente: string;
            total: number;
            moneda: string;
            estado: string;
            fecha: string;
        }[];
    };
    comprobantes: { usados: number; maximo: number | null };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const page = usePage();

/** Cambio en porcentaje; `null` si no hay con qué comparar. */
const variacion = (actual: number, anterior: number): number | null =>
    anterior > 0 ? ((actual - anterior) / anterior) * 100 : null;

const hoy = new Intl.DateTimeFormat('es-PE', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
}).format(new Date());

const porRevisar = computed(
    () =>
        props.resumen.porRevisar.pendientes +
        props.resumen.porRevisar.rechazados,
);

const sinVentas = computed(() =>
    props.resumen.dias.every((dia) => dia.total === 0 && dia.anterior === 0),
);

const maximoTipo = computed(() =>
    Math.max(...props.resumen.tipos.map((tipo) => tipo.cantidad), 1),
);
const maximoProducto = computed(() =>
    Math.max(...props.resumen.productos.map((producto) => producto.total), 1),
);

const indicadores = computed(() => {
    const { hoy: dia, mes, emitidos } = props.resumen;
    const { usados, maximo } = props.comprobantes;

    return [
        {
            etiqueta: 'Ventas de hoy',
            valor: importe(dia.total),
            variacion: variacion(dia.total, dia.anterior),
            pista: `Ayer ${importe(dia.anterior)}`,
        },
        {
            etiqueta: 'Ventas del mes',
            valor: importe(mes.total),
            variacion: variacion(mes.total, mes.anterior),
            pista:
                mes.dolares !== 0
                    ? `Además ${importe(mes.dolares, 'USD')}`
                    : 'Frente al mes anterior',
        },
        {
            etiqueta: 'Aceptados del mes',
            valor: String(emitidos.total),
            variacion: variacion(emitidos.total, emitidos.anterior),
            pista:
                maximo === null
                    ? 'Comprobantes'
                    : `Quedan ${Math.max(maximo - usados, 0)} en tu plan`,
        },
    ];
});

// El listado abre en el día de hoy: se vacían las fechas para ver todo lo pendiente.
const enlaceEstado = (estado: string): string =>
    listado.url({ query: { estado, fecha_desde: '', fecha_hasta: '' } });

const estados: Record<
    string,
    { texto: string; icono: typeof Clock; clase: string }
> = {
    aceptado: {
        texto: 'Aceptado',
        icono: CheckCircle2,
        clase: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    },
    pendiente: {
        texto: 'Pendiente',
        icono: Clock,
        clase: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
    },
    rechazado: {
        texto: 'Rechazado',
        icono: XCircle,
        clase: 'bg-destructive/10 text-destructive',
    },
    anulado: {
        texto: 'Anulado',
        icono: Ban,
        clase: 'bg-muted text-muted-foreground',
    },
};

const capitalizar = (texto: string): string =>
    texto.charAt(0) + texto.slice(1).toLowerCase();
</script>

<template>
    <Head title="Dashboard" />

    <div class="@container flex flex-1 flex-col gap-4 p-2.5 sm:p-3.5 lg:p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1
                    class="text-xl font-extrabold tracking-tight text-foreground sm:text-2xl"
                >
                    Resumen de ventas
                </h1>
                <p class="text-xs text-muted-foreground">
                    {{ page.props.contexto?.sucursal_nombre ?? 'Tu sucursal' }}
                    · {{ hoy }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    v-if="resumen.entorno !== 'produccion'"
                    variant="secondary"
                >
                    Pruebas
                </Badge>
                <Button
                    as-child
                    size="sm"
                    class="h-8 gap-1.5 rounded-xs text-xs font-semibold"
                >
                    <Link :href="emitir()">
                        <FilePlus2 class="size-3.5" />
                        Emitir
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Indicadores: una sola franja dividida, sin una tarjeta por cifra -->
        <dl
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xs border border-border/80 bg-border shadow-xs @3xl:grid-cols-4"
        >
            <div
                v-for="indicador in indicadores"
                :key="indicador.etiqueta"
                class="min-w-0 bg-card px-3 py-3 @lg:px-4"
            >
                <dt
                    class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                >
                    {{ indicador.etiqueta }}
                </dt>
                <dd
                    class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-0.5"
                >
                    <span
                        class="font-mono text-lg font-black break-words @lg:text-xl"
                    >
                        {{ indicador.valor }}
                    </span>
                    <span
                        v-if="indicador.variacion !== null"
                        class="text-xs font-semibold tabular-nums"
                        :class="
                            indicador.variacion >= 0
                                ? 'text-emerald-700 dark:text-emerald-400'
                                : 'text-destructive'
                        "
                    >
                        <span class="sr-only">{{
                            indicador.variacion >= 0 ? 'Subió' : 'Bajó'
                        }}</span>
                        <span aria-hidden="true">{{
                            indicador.variacion >= 0 ? '↑' : '↓'
                        }}</span>
                        {{ Math.abs(indicador.variacion).toFixed(0) }}%
                    </span>
                </dd>
                <dd class="mt-0.5 text-xs text-muted-foreground">
                    {{ indicador.pista }}
                </dd>
            </div>

            <div class="min-w-0 bg-card px-3 py-3 @lg:px-4">
                <dt
                    class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                >
                    Por revisar
                </dt>
                <dd
                    class="mt-1 font-mono text-lg font-black @lg:text-xl"
                    :class="{
                        'text-amber-700 dark:text-amber-400': porRevisar > 0,
                    }"
                >
                    {{ porRevisar }}
                </dd>
                <dd class="mt-0.5 text-xs text-muted-foreground">
                    <template v-if="porRevisar === 0">Todo al día</template>
                    <span v-else class="flex flex-wrap gap-x-3">
                        <Link
                            v-if="resumen.porRevisar.pendientes > 0"
                            :href="enlaceEstado('pendiente')"
                            class="text-foreground underline underline-offset-4"
                        >
                            Pendientes: {{ resumen.porRevisar.pendientes }}
                        </Link>
                        <Link
                            v-if="resumen.porRevisar.rechazados > 0"
                            :href="enlaceEstado('rechazado')"
                            class="text-foreground underline underline-offset-4"
                        >
                            Rechazados: {{ resumen.porRevisar.rechazados }}
                        </Link>
                    </span>
                </dd>
            </div>
        </dl>

        <!-- Ventas: el gráfico y sus desgloses comparten un mismo panel -->
        <section
            class="grid rounded-xs border border-border/80 bg-card shadow-xs @4xl:grid-cols-3"
        >
            <div class="min-w-0 p-3 @lg:p-4 @4xl:col-span-2">
                <h2 class="mb-3 text-sm font-bold">
                    Ventas por día
                    <span class="font-normal text-muted-foreground">
                        · soles aceptados
                    </span>
                </h2>
                <p
                    v-if="sinVentas"
                    class="flex min-h-48 items-center justify-center text-center text-sm text-muted-foreground"
                >
                    Aún no hay ventas aceptadas en las últimas cuatro semanas.
                </p>
                <GraficoVentas v-else :dias="resumen.dias" />
            </div>

            <div
                class="grid min-w-0 content-start gap-5 border-t p-3 @lg:p-4 @xl:grid-cols-2 @4xl:grid-cols-1 @4xl:border-t-0 @4xl:border-l"
            >
                <div class="min-w-0">
                    <h2 class="mb-2 text-sm font-bold">Por tipo, este mes</h2>
                    <p
                        v-if="resumen.tipos.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        Sin comprobantes este mes.
                    </p>
                    <ul v-else class="flex flex-col gap-2.5">
                        <li v-for="tipo in resumen.tipos" :key="tipo.tipo">
                            <div class="flex justify-between gap-2 text-xs">
                                <span class="truncate">
                                    {{ capitalizar(tipo.tipo) }}
                                    <span class="text-muted-foreground">
                                        ({{ tipo.cantidad }})
                                    </span>
                                </span>
                                <span class="shrink-0 font-mono">
                                    {{ importe(tipo.total) }}
                                </span>
                            </div>
                            <div class="mt-1 h-1 rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full bg-primary"
                                    :style="{
                                        width: `${(tipo.cantidad / maximoTipo) * 100}%`,
                                    }"
                                />
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="min-w-0">
                    <h2 class="mb-2 text-sm font-bold">Lo más vendido</h2>
                    <p
                        v-if="resumen.productos.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        Sin ventas este mes.
                    </p>
                    <ol v-else class="flex flex-col gap-2.5">
                        <li
                            v-for="producto in resumen.productos"
                            :key="producto.descripcion"
                        >
                            <div class="flex justify-between gap-2 text-xs">
                                <span
                                    class="truncate"
                                    :title="producto.descripcion"
                                >
                                    {{ producto.descripcion }}
                                    <span class="text-muted-foreground">
                                        ({{ producto.cantidad }})
                                    </span>
                                </span>
                                <span class="shrink-0 font-mono">
                                    {{ importe(producto.total) }}
                                </span>
                            </div>
                            <div class="mt-1 h-1 rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full bg-primary"
                                    :style="{
                                        width: `${(producto.total / maximoProducto) * 100}%`,
                                    }"
                                />
                            </div>
                        </li>
                    </ol>
                </div>
            </div>
        </section>

        <section
            class="overflow-hidden rounded-xs border border-border/80 bg-card shadow-xs"
        >
            <div
                class="flex items-center justify-between gap-3 border-b px-3 py-2.5 @lg:px-4"
            >
                <h2 class="text-sm font-bold">Últimos comprobantes</h2>
                <Link
                    :href="listado()"
                    class="text-xs font-semibold text-primary underline-offset-4 hover:underline"
                >
                    Ver todos
                </Link>
            </div>

            <p
                v-if="resumen.recientes.length === 0"
                class="px-4 py-8 text-center text-sm text-muted-foreground"
            >
                Cuando emitas tu primer comprobante aparecerá aquí.
            </p>
            <!-- En angosto cada fila se apila en dos líneas: nunca hay scroll lateral -->
            <ul v-else class="divide-y divide-border/60">
                <li
                    v-for="comprobante in resumen.recientes"
                    :key="comprobante.id"
                    class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-3 py-2.5 text-sm hover:bg-muted/40 @lg:px-4 @2xl:grid-cols-[12rem_minmax(0,1fr)_8rem_7rem]"
                >
                    <div class="min-w-0 @2xl:order-1">
                        <p class="font-mono text-xs font-semibold">
                            {{ comprobante.numero }}
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ capitalizar(comprobante.tipo) }} ·
                            {{ comprobante.fecha }}
                        </p>
                    </div>
                    <p class="text-right font-mono font-semibold @2xl:order-3">
                        {{ importe(comprobante.total, comprobante.moneda) }}
                    </p>
                    <p class="truncate text-xs @2xl:order-2 @2xl:text-sm">
                        {{ comprobante.cliente }}
                    </p>
                    <p class="justify-self-end @2xl:order-4">
                        <span
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                            :class="estados[comprobante.estado]?.clase"
                        >
                            <component
                                :is="estados[comprobante.estado]?.icono"
                                class="size-3"
                            />
                            {{ estados[comprobante.estado]?.texto }}
                        </span>
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
