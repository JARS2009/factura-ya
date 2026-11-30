<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, useId, useTemplateRef } from 'vue';
import { importe } from '@/lib/importe';

/*
 * Gráfico de área en SVG, adaptado a Vue desde «Admin Dashboard Cards» de 21st.dev
 * (RevenueOverviewCard). Se dibuja al ancho real para que el texto no se encoja.
 */
const props = defineProps<{
    dias: { fecha: string; total: number; anterior: number }[];
}>();

const ALTO = 220;
const MARGEN = { arriba: 12, derecha: 18, abajo: 28, izquierda: 52 };

const contenedor = useTemplateRef<HTMLDivElement>('contenedor');
const { width: ancho } = useElementSize(contenedor);
const degradado = useId();
const activo = ref<number | null>(null);

const anchoUtil = computed(() =>
    Math.max(ancho.value - MARGEN.izquierda - MARGEN.derecha, 0),
);
const altoUtil = ALTO - MARGEN.arriba - MARGEN.abajo;

/** Redondea el paso del eje a 1, 2 o 5 por una potencia de diez. */
const eje = computed(() => {
    const valores = props.dias.flatMap((dia) => [dia.total, dia.anterior]);
    const maximo = Math.max(...valores, 100);
    const minimo = Math.min(...valores, 0);
    const bruto = maximo / 4;
    const potencia = 10 ** Math.floor(Math.log10(bruto));
    const paso = [1, 2, 5, 10].find((n) => n * potencia >= bruto)! * potencia;
    const hasta = Math.ceil(maximo / paso) * paso;

    return {
        // Un día en negativo (solo notas de crédito) baja lo justo, sin otro tramo entero.
        desde: minimo < 0 ? minimo - paso * 0.1 : 0,
        hasta,
        marcas: Array.from(
            { length: Math.round(hasta / paso) + 1 },
            (_, i) => i * paso,
        ),
    };
});

const x = (i: number): number =>
    MARGEN.izquierda +
    (i / Math.max(props.dias.length - 1, 1)) * anchoUtil.value;

const y = (valor: number): number =>
    MARGEN.arriba +
    altoUtil -
    ((valor - eje.value.desde) / (eje.value.hasta - eje.value.desde)) *
        altoUtil;

/** Curva suave que nunca sube ni baja más allá de los datos. */
function trazo(valores: number[]): string {
    return valores
        .map((valor, i) => {
            if (i === 0) {
                return `M ${x(0)} ${y(valor)}`;
            }

            const medio = (x(i - 1) + x(i)) / 2;

            return `C ${medio} ${y(valores[i - 1])}, ${medio} ${y(valor)}, ${x(i)} ${y(valor)}`;
        })
        .join(' ');
}

const linea = computed(() => trazo(props.dias.map((dia) => dia.total)));
const lineaAnterior = computed(() =>
    trazo(props.dias.map((dia) => dia.anterior)),
);
const area = computed(
    () =>
        `${linea.value} L ${x(props.dias.length - 1)} ${y(0)} L ${x(0)} ${y(0)} Z`,
);

const total = computed(() =>
    props.dias.reduce((suma, dia) => suma + dia.total, 0),
);
const totalAnterior = computed(() =>
    props.dias.reduce((suma, dia) => suma + dia.anterior, 0),
);

// En pantallas angostas se rotula un día de cada dos o tres.
const salto = computed(() =>
    Math.max(Math.ceil((props.dias.length * 46) / (anchoUtil.value || 1)), 1),
);

const diaCorto = (fecha: string): string =>
    fecha.slice(5).split('-').reverse().join('/');

const compacto = new Intl.NumberFormat('es-PE', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

function senalar(evento: PointerEvent): void {
    const caja = (evento.currentTarget as SVGElement).getBoundingClientRect();
    const posicion =
        (evento.clientX - caja.left - MARGEN.izquierda) / anchoUtil.value;

    activo.value = Math.min(
        Math.max(Math.round(posicion * (props.dias.length - 1)), 0),
        props.dias.length - 1,
    );
}

function recorrer(sentido: number): void {
    const desde = activo.value ?? props.dias.length - 1;

    activo.value = Math.min(
        Math.max(desde + sentido, 0),
        props.dias.length - 1,
    );
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <div ref="contenedor" class="relative w-full">
            <svg
                :width="ancho"
                :height="ALTO"
                class="block touch-pan-y rounded-md outline-none select-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                tabindex="0"
                role="img"
                aria-label="Ventas por día en soles. Usa las flechas para recorrer los días."
                @pointermove="senalar"
                @pointerdown="senalar"
                @pointerleave="activo = null"
                @blur="activo = null"
                @keydown.left.prevent="recorrer(-1)"
                @keydown.right.prevent="recorrer(1)"
                @keydown.esc="activo = null"
            >
                <defs>
                    <linearGradient :id="degradado" x1="0" y1="0" x2="0" y2="1">
                        <stop
                            offset="0%"
                            stop-color="var(--primary)"
                            stop-opacity="0.3"
                        />
                        <stop
                            offset="100%"
                            stop-color="var(--primary)"
                            stop-opacity="0"
                        />
                    </linearGradient>
                </defs>

                <template v-if="ancho > 0">
                    <g v-for="marca in eje.marcas" :key="marca">
                        <line
                            :x1="MARGEN.izquierda"
                            :x2="ancho - MARGEN.derecha"
                            :y1="y(marca)"
                            :y2="y(marca)"
                            class="stroke-border"
                        />
                        <text
                            :x="MARGEN.izquierda - 8"
                            :y="y(marca) + 3.5"
                            text-anchor="end"
                            class="fill-muted-foreground text-[10px] tabular-nums"
                        >
                            {{ compacto.format(marca) }}
                        </text>
                    </g>

                    <template v-for="(dia, i) in dias" :key="dia.fecha">
                        <text
                            v-if="(dias.length - 1 - i) % salto === 0"
                            :x="x(i)"
                            :y="ALTO - 8"
                            text-anchor="middle"
                            class="fill-muted-foreground text-[10px] tabular-nums"
                        >
                            {{ diaCorto(dia.fecha) }}
                        </text>
                    </template>

                    <path :d="area" :fill="`url(#${degradado})`" />
                    <path
                        :d="lineaAnterior"
                        fill="none"
                        class="stroke-muted-foreground/60"
                        stroke-width="2"
                        stroke-dasharray="4 4"
                    />
                    <path
                        :d="linea"
                        fill="none"
                        stroke="var(--primary)"
                        stroke-width="2"
                        stroke-linecap="round"
                    />

                    <line
                        v-if="activo !== null"
                        :x1="x(activo)"
                        :x2="x(activo)"
                        :y1="MARGEN.arriba"
                        :y2="MARGEN.arriba + altoUtil"
                        class="stroke-muted-foreground"
                        stroke-dasharray="2 2"
                    />
                    <circle
                        :cx="x(activo ?? dias.length - 1)"
                        :cy="y(dias[activo ?? dias.length - 1].total)"
                        r="4.5"
                        fill="var(--primary)"
                        class="stroke-card"
                        stroke-width="2"
                    />
                </template>
            </svg>

            <div
                v-if="activo !== null"
                class="pointer-events-none absolute top-0 rounded-md border bg-popover px-3 py-2 text-xs whitespace-nowrap text-popover-foreground shadow-lg"
                :style="{
                    left: `${x(activo)}px`,
                    transform: `translateX(${activo > dias.length / 2 ? 'calc(-100% - 10px)' : '10px'})`,
                }"
                role="status"
            >
                <p class="font-semibold">{{ diaCorto(dias[activo].fecha) }}</p>
                <p class="tabular-nums">{{ importe(dias[activo].total) }}</p>
                <p class="text-muted-foreground tabular-nums">
                    14 días antes: {{ importe(dias[activo].anterior) }}
                </p>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-3 border-t pt-3 text-xs"
        >
            <div class="flex items-center gap-2">
                <span class="h-0.5 w-5 rounded-full bg-primary" />
                <span>Últimos 14 días</span>
                <strong class="tabular-nums">{{ importe(total) }}</strong>
            </div>
            <div class="flex items-center gap-2 text-muted-foreground">
                <span
                    class="w-5 border-t-2 border-dashed border-muted-foreground/60"
                />
                <span>14 días anteriores</span>
                <span class="tabular-nums">{{ importe(totalAnterior) }}</span>
            </div>
        </div>

        <table class="sr-only">
            <caption>
                Ventas por día en soles
            </caption>
            <thead>
                <tr>
                    <th scope="col">Día</th>
                    <th scope="col">Venta</th>
                    <th scope="col">14 días antes</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="dia in dias" :key="dia.fecha">
                    <th scope="row">{{ diaCorto(dia.fecha) }}</th>
                    <td>{{ importe(dia.total) }}</td>
                    <td>{{ importe(dia.anterior) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
