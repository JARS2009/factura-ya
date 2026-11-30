<script setup lang="ts">
import { Check, CheckCircle2, Loader2, Pause, Play } from '@lucide/vue';
import { usePreferredReducedMotion } from '@vueuse/core';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { dinero } from '@/lib/facturacion';

/*
 * Animación decorativa del panel de acceso. Los datos son ficticios: no consulta
 * ni muestra información de ningún cliente.
 */
const ejemplos = [
    {
        corto: 'Boleta',
        titulo: 'Boleta de venta electrónica',
        numero: 'B001-00000128',
        destino: 'SUNAT',
        lineas: [
            { cantidad: 2, nombre: 'Café molido 250 g', importe: 37 },
            { cantidad: 1, nombre: 'Azúcar rubia 1 kg', importe: 4.5 },
            { cantidad: 3, nombre: 'Galletas de avena', importe: 10.5 },
        ],
    },
    {
        corto: 'Factura',
        titulo: 'Factura electrónica',
        numero: 'F001-00000042',
        destino: 'SUNAT',
        lineas: [
            { cantidad: 10, nombre: 'Papel bond A4', importe: 145 },
            { cantidad: 4, nombre: 'Tóner negro', importe: 356 },
            { cantidad: 2, nombre: 'Archivador de palanca', importe: 17.8 },
        ],
    },
    {
        corto: 'Nota de venta',
        titulo: 'Nota de venta',
        numero: 'NV01-00000017',
        destino: null,
        lineas: [
            { cantidad: 1, nombre: 'Menú del día', importe: 15 },
            { cantidad: 2, nombre: 'Chicha morada', importe: 8 },
            { cantidad: 1, nombre: 'Postre de la casa', importe: 6 },
        ],
    },
];

const FASE_EMITIENDO = 0;
const FASE_ENVIANDO = 1;
const FASE_LISTO = 2;

const indice = ref(0);
const vuelta = ref(0);
const fase = ref(FASE_EMITIENDO);
const pausado = ref(false);
const temporizadores: number[] = [];

const movimiento = usePreferredReducedMotion();
const sinMovimiento = computed(() => movimiento.value === 'reduce');
const animar = computed(() => !pausado.value && !sinMovimiento.value);

const ejemplo = computed(() => ejemplos[indice.value]);
const total = computed(() =>
    ejemplo.value.lineas.reduce((suma, linea) => suma + linea.importe, 0),
);

const pasos = computed(() => [
    'Emitido',
    ejemplo.value.destino ? 'Enviado a SUNAT' : 'Registrado',
    ejemplo.value.destino ? 'Aceptado' : 'Listo para imprimir',
]);

const estado = computed(() => {
    if (fase.value === FASE_LISTO) {
        return ejemplo.value.destino
            ? 'Aceptado por SUNAT'
            : 'Venta registrada';
    }

    if (fase.value === FASE_ENVIANDO) {
        return ejemplo.value.destino ? 'Enviando a SUNAT…' : 'Registrando…';
    }

    return 'Emitiendo…';
});

function limpiar(): void {
    temporizadores.splice(0).forEach((id) => window.clearTimeout(id));
}

function programar(accion: () => void, espera: number): void {
    temporizadores.push(window.setTimeout(accion, espera));
}

function reproducir(): void {
    limpiar();

    if (!animar.value) {
        fase.value = FASE_LISTO;

        return;
    }

    fase.value = FASE_EMITIENDO;
    vuelta.value++;

    programar(() => (fase.value = FASE_ENVIANDO), 1800);
    programar(() => (fase.value = FASE_LISTO), 3400);
    programar(() => {
        indice.value = (indice.value + 1) % ejemplos.length;
        reproducir();
    }, 6800);
}

function elegir(posicion: number): void {
    indice.value = posicion;
    reproducir();
}

function alternarPausa(): void {
    pausado.value = !pausado.value;
    reproducir();
}

onMounted(reproducir);
onBeforeUnmount(limpiar);
</script>

<template>
    <div class="flex w-full max-w-sm flex-col items-center gap-5">
        <div class="w-full" aria-hidden="true">
            <!-- Ranura de la impresora -->
            <div
                class="relative z-10 h-4 w-full rounded-full bg-black/25 shadow-inner ring-1 ring-primary-foreground/20"
            >
                <div class="absolute inset-x-5 top-1.5 h-1 bg-black/40" />
            </div>

            <div class="-mt-2 h-[21.5rem] overflow-hidden px-5">
                <div
                    :key="`${indice}-${vuelta}`"
                    class="drop-shadow-xl"
                    :class="{ papel: animar }"
                >
                    <div
                        class="flex flex-col gap-4 bg-card px-5 pt-6 pb-4 text-card-foreground"
                    >
                        <div class="text-center">
                            <p class="text-xs text-muted-foreground">
                                {{ ejemplo.titulo }}
                            </p>
                            <p class="font-mono text-base font-semibold">
                                {{ ejemplo.numero }}
                            </p>
                        </div>

                        <ul
                            class="flex flex-col gap-2 border-y border-dashed py-3 text-sm"
                        >
                            <li
                                v-for="(linea, posicion) in ejemplo.lineas"
                                :key="linea.nombre"
                                class="flex justify-between gap-3"
                                :class="{ aparece: animar }"
                                :style="{
                                    animationDelay: `${500 + posicion * 280}ms`,
                                }"
                            >
                                <span class="truncate">
                                    <span class="text-muted-foreground"
                                        >{{ linea.cantidad }} ×</span
                                    >
                                    {{ linea.nombre }}
                                </span>
                                <span class="shrink-0 tabular-nums">
                                    {{ linea.importe.toFixed(2) }}
                                </span>
                            </li>
                        </ul>

                        <div
                            class="flex items-baseline justify-between"
                            :class="{ aparece: animar }"
                            style="animation-delay: 1400ms"
                        >
                            <span class="text-sm font-medium">Total</span>
                            <span class="text-2xl font-semibold tabular-nums">
                                {{ dinero(total) }}
                            </span>
                        </div>

                        <div
                            class="flex h-10 items-center justify-center gap-2 rounded-md text-sm font-semibold transition-colors duration-300"
                            :class="
                                fase === FASE_LISTO
                                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            <CheckCircle2
                                v-if="fase === FASE_LISTO"
                                class="size-4"
                                :class="{ sello: animar }"
                            />
                            <Loader2 v-else class="size-4 animate-spin" />
                            {{ estado }}
                        </div>
                    </div>

                    <!-- Borde troquelado del papel -->
                    <div class="troquel h-2 bg-card" />
                </div>
            </div>
        </div>

        <ol class="flex w-full items-start" aria-hidden="true">
            <li
                v-for="(paso, posicion) in pasos"
                :key="posicion"
                class="relative flex flex-1 flex-col items-center gap-1.5 text-center text-xs"
            >
                <span
                    v-if="posicion > 0"
                    class="absolute top-3 right-1/2 h-px w-full -translate-y-1/2 transition-colors duration-500"
                    :class="
                        fase >= posicion
                            ? 'bg-primary-foreground'
                            : 'bg-primary-foreground/30'
                    "
                />
                <span
                    class="relative flex size-6 items-center justify-center rounded-full border transition-colors duration-500"
                    :class="
                        fase >= posicion
                            ? 'border-primary-foreground bg-primary-foreground text-primary'
                            : 'border-primary-foreground/40 bg-primary'
                    "
                >
                    <Check v-if="fase >= posicion" class="size-3.5" />
                </span>
                <span :class="fase >= posicion ? 'font-medium' : 'opacity-70'">
                    {{ paso }}
                </span>
            </li>
        </ol>

        <div class="flex items-center gap-2">
            <div
                class="flex gap-1 rounded-full bg-black/15 p-1"
                role="group"
                aria-label="Tipo de comprobante de ejemplo"
            >
                <button
                    v-for="(opcion, posicion) in ejemplos"
                    :key="opcion.corto"
                    type="button"
                    class="rounded-full px-3 py-1.5 text-xs font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-primary-foreground"
                    :class="
                        posicion === indice
                            ? 'bg-primary-foreground text-primary'
                            : 'hover:bg-primary-foreground/15'
                    "
                    :aria-pressed="posicion === indice"
                    @click="elegir(posicion)"
                >
                    {{ opcion.corto }}
                </button>
            </div>

            <button
                v-if="!sinMovimiento"
                type="button"
                class="flex size-9 items-center justify-center rounded-full bg-black/15 transition-colors outline-none hover:bg-black/25 focus-visible:ring-2 focus-visible:ring-primary-foreground"
                :aria-label="
                    pausado ? 'Reanudar la animación' : 'Pausar la animación'
                "
                @click="alternarPausa"
            >
                <Play v-if="pausado" class="size-4" />
                <Pause v-else class="size-4" />
            </button>
        </div>
    </div>
</template>

<style scoped>
.troquel {
    mask: conic-gradient(
            from -45deg at bottom,
            #0000,
            #000 1deg 89deg,
            #0000 90deg
        )
        50% / 12px 100%;
}

.papel {
    animation: imprimir 1.1s cubic-bezier(0.16, 1, 0.3, 1) both;
}

.aparece {
    animation: aparecer 0.45s ease-out both;
}

.sello {
    animation: sellar 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

@keyframes imprimir {
    from {
        transform: translateY(-100%);
    }
}

@keyframes aparecer {
    from {
        opacity: 0;
        transform: translateY(-4px);
    }
}

@keyframes sellar {
    from {
        opacity: 0;
        transform: scale(2.4);
    }
}
</style>
