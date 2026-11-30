<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { FileText, RefreshCw } from '@lucide/vue';
import { ref, watch } from 'vue';
import FormularioComprobante from '@/components/facturacion/FormularioComprobante.vue';
import ResultadoEmision from '@/components/facturacion/ResultadoEmision.vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import { Badge } from '@/components/ui/badge';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { dinero } from '@/lib/facturacion';
import type {
    CatalogoDetraccion,
    ComprobanteResumen,
    DatosEmision,
    MetodoPagoEmision,
    SerieEmision,
    TipoDocumentoComprobante,
} from '@/types/models/comprobante';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Boleta o factura', href: '/facturacion/emitir' },
        ],
    },
});

const props = defineProps<{
    emision: DatosEmision;
    series: SerieEmision[];
    metodosPago: MetodoPagoEmision[];
    detraccion: CatalogoDetraccion;
    pendientes: ComprobanteResumen[];
    resultado: ComprobanteResumen | null;
}>();

const pestanas: { tipo: TipoDocumentoComprobante; texto: string }[] = [
    { tipo: '03', texto: 'Boleta' },
    { tipo: '01', texto: 'Factura' },
];
const pestana = ref<TipoDocumentoComprobante>('03');

const resultadoAbierto = ref(false);
const mostrado = ref<ComprobanteResumen | null>(null);
const reintentando = ref(false);

watch(
    () => props.resultado,
    (resultado) => {
        if (resultado) {
            mostrado.value = resultado;
            resultadoAbierto.value = true;
        }
    },
    { immediate: true },
);

function reintentar(comprobante: ComprobanteResumen): void {
    if (!comprobante.reintentar_url || reintentando.value) {
        return;
    }

    reintentando.value = true;
    router.post(
        comprobante.reintentar_url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            onError: (errores) => {
                if (errores.emision) {
                    mostrado.value = {
                        ...comprobante,
                        mensaje: errores.emision,
                    };
                    resultadoAbierto.value = true;
                }
            },
            onFinish: () => (reintentando.value = false),
        },
    );
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-3 p-2.5 sm:p-3.5 lg:p-4">
        <Head title="Boleta o factura" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div
                role="tablist"
                aria-label="Tipo de comprobante"
                class="grid w-full grid-cols-2 gap-1 rounded-xs border border-border bg-muted/30 p-1 sm:w-96"
            >
                <button
                    v-for="opcion in pestanas"
                    :key="opcion.tipo"
                    type="button"
                    role="tab"
                    :aria-selected="pestana === opcion.tipo"
                    class="flex cursor-pointer items-center justify-center gap-2 rounded-xs py-2 text-sm font-bold transition-colors"
                    :class="
                        pestana === opcion.tipo
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="pestana = opcion.tipo"
                >
                    <FileText class="size-4" /> {{ opcion.texto }}
                </button>
            </div>
            <div class="flex gap-1.5">
                <Badge variant="outline">{{
                    emision.metodo === 'pse'
                        ? 'PSE Facturalo'
                        : 'Certificado propio'
                }}</Badge>
                <Badge
                    :variant="
                        emision.entorno === 'produccion'
                            ? 'default'
                            : 'secondary'
                    "
                    >{{
                        emision.entorno === 'produccion'
                            ? 'Producción'
                            : 'Pruebas'
                    }}</Badge
                >
            </div>
        </div>

        <div
            v-if="emision.impedimentos.length"
            role="alert"
            class="rounded-xs border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
        >
            <p class="font-bold">Todavía no se puede emitir:</p>
            <ul class="list-inside list-disc text-xs">
                <li v-for="falta in emision.impedimentos" :key="falta">
                    {{ falta }}
                </li>
            </ul>
        </div>

        <details
            v-if="pendientes.length"
            class="rounded-xs border border-amber-500/30 bg-amber-500/10 px-3 py-2"
        >
            <summary
                class="cursor-pointer text-xs font-bold text-amber-700 dark:text-amber-300"
            >
                {{ pendientes.length }} envío(s) sin respuesta definitiva
            </summary>
            <ul class="mt-2 divide-y divide-border/60">
                <li
                    v-for="pendiente in pendientes"
                    :key="pendiente.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-1.5 text-xs"
                >
                    <span>
                        <span class="font-mono font-semibold">{{
                            pendiente.numero
                        }}</span>
                        · {{ pendiente.cliente }} ·
                        {{ dinero(pendiente.total, pendiente.moneda) }}
                        <span class="block text-muted-foreground">{{
                            pendiente.mensaje
                        }}</span>
                    </span>
                    <MenuAcciones :nombre="pendiente.numero">
                        <DropdownMenuItem
                            :disabled="reintentando"
                            @select="reintentar(pendiente)"
                        >
                            <RefreshCw class="size-4" /> Reintentar envío
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <a
                                :href="pendiente.pdf_url"
                                target="_blank"
                                rel="noopener"
                            >
                                <FileText class="size-4" /> Ver PDF
                            </a>
                        </DropdownMenuItem>
                    </MenuAcciones>
                </li>
            </ul>
        </details>

        <FormularioComprobante
            v-for="opcion in pestanas"
            v-show="pestana === opcion.tipo"
            :key="opcion.tipo"
            :tipo="opcion.tipo"
            :emision="emision"
            :series="series"
            :metodos-pago="metodosPago"
            :detraccion="detraccion"
        />

        <ResultadoEmision
            v-model:abierto="resultadoAbierto"
            :comprobante="mostrado"
            :reintentando="reintentando"
            @reintentar="reintentar"
        />
    </div>
</template>
