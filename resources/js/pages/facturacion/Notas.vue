<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    FileMinus2,
    FilePlus2,
    FileText,
    Loader2,
    Plus,
    RefreshCw,
    Search,
    Send,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ItemsComprobante from '@/components/facturacion/ItemsComprobante.vue';
import ResultadoEmision from '@/components/facturacion/ResultadoEmision.vue';
import InputError from '@/components/InputError.vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchSelect } from '@/components/ui/select';
import {
    calcularTotales,
    consultarJson,
    dinero,
    nuevaClave,
    numero,
    redondear,
} from '@/lib/facturacion';
import type {
    ComprobanteResumen,
    DocumentoEncontrado,
    LineaComprobante,
    ReferenciaNota,
} from '@/types/models/comprobante';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Nota de crédito o débito', href: '/facturacion/notas' },
        ],
    },
});

const props = defineProps<{
    emision: {
        metodo: 'certificado' | 'pse';
        entorno: 'beta' | 'produccion';
        url: string;
        icbper: number;
        impedimentos: string[];
        hoy: string;
        fecha_minima: string;
    };
    series: {
        id: number;
        tipo_documento: 'NOTA_CREDITO' | 'NOTA_DEBITO';
        codigo_serie: string;
        numero_actual: number;
    }[];
    comprobanteInicial: number | null;
    tipoInicial: '07' | '08';
    pendientes: ComprobanteResumen[];
    resultado: ComprobanteResumen | null;
}>();

const pestanas = [
    { tipo: '07' as const, texto: 'Nota de crédito', icono: FileMinus2 },
    { tipo: '08' as const, texto: 'Nota de débito', icono: FilePlus2 },
];

const form = useForm({
    clave_emision: nuevaClave(),
    tipo_documento: props.tipoInicial,
    comprobante_id: null as number | null,
    serie_id: null as number | null,
    fecha_emision: props.emision.hoy,
    motivo_codigo: '',
    motivo_descripcion: '',
    items: [] as LineaComprobante[],
    cuotas: [] as { monto: number | string; fecha: string }[],
    observaciones: '',
});
const errores = computed(() => form.errors as Partial<Record<string, string>>);

// ── Documento que se modifica ───────────────────────────────────────────────
const referencia = ref<ReferenciaNota | null>(null);
const busqueda = ref('');
const encontrados = ref<DocumentoEncontrado[]>([]);
const listaAbierta = ref(false);
const cargando = ref(false);
const aviso = ref('');
let temporizador: ReturnType<typeof setTimeout> | undefined;

function buscar(inmediato = false): void {
    clearTimeout(temporizador);
    listaAbierta.value = true;
    temporizador = setTimeout(
        async () => {
            encontrados.value = await consultarJson<DocumentoEncontrado[]>(
                `/facturacion/notas/buscar?q=${encodeURIComponent(busqueda.value.trim())}`,
            ).catch(() => []);
        },
        inmediato ? 0 : 250,
    );
}

async function cargar(id: number): Promise<void> {
    cargando.value = true;
    listaAbierta.value = false;
    aviso.value = '';
    form.clearErrors();

    try {
        referencia.value = await consultarJson<ReferenciaNota>(
            `/facturacion/notas/referencia/${id}`,
        );
        form.comprobante_id = id;
        busqueda.value = '';
        form.motivo_codigo = '';
        elegirMotivo(motivos.value[0]?.codigo ?? '');
    } catch {
        referencia.value = null;
        form.comprobante_id = null;
        aviso.value =
            'Ese documento no admite notas: debe estar aceptado, sin anular y ser de esta sucursal.';
    } finally {
        cargando.value = false;
    }
}

function quitarReferencia(): void {
    referencia.value = null;
    form.comprobante_id = null;
    form.items = [];
    form.cuotas = [];
    form.motivo_codigo = '';
    form.motivo_descripcion = '';
}

onMounted(() => {
    if (props.comprobanteInicial) {
        void cargar(props.comprobanteInicial);
    }
});
onBeforeUnmount(() => clearTimeout(temporizador));

// ── Motivo, serie y líneas ──────────────────────────────────────────────────
const motivos = computed(
    () => referencia.value?.motivos[form.tipo_documento] ?? [],
);

const esCredito = computed(() => form.tipo_documento === '07');
const ajustaCuotas = computed(
    () => esCredito.value && form.motivo_codigo === '13',
);
/** Devuelven el documento entero: sus líneas no se editan. */
const bloqueado = computed(
    () =>
        esCredito.value &&
        ['01', '02', '06', '13'].includes(form.motivo_codigo),
);

function lineasDelDocumento(): LineaComprobante[] {
    return (referencia.value?.lineas ?? []).map((linea, indice) => ({
        ...linea,
        clave: indice + 1,
        codigo: linea.codigo ?? '',
        codigo_detraccion: null,
        descuento_unitario: numero(linea.descuento) / numero(linea.cantidad),
    }));
}

function elegirMotivo(codigo: string): void {
    form.motivo_codigo = codigo;
    form.motivo_descripcion =
        motivos.value.find((m) => m.codigo === codigo)?.nombre ?? '';
    // Una nota de débito suma conceptos nuevos; la de crédito parte de lo emitido.
    form.items = esCredito.value ? lineasDelDocumento() : [];
    form.cuotas = ajustaCuotas.value
        ? [{ monto: referencia.value?.saldo_credito ?? '', fecha: '' }]
        : [];
}

function cambiarTipo(tipo: '07' | '08'): void {
    form.tipo_documento = tipo;
    form.clearErrors();

    if (referencia.value) {
        elegirMotivo(motivos.value[0]?.codigo ?? '');
    }
}

// Al devolver menos unidades, el descuento original baja en proporción.
watch(
    () => form.items.map((linea) => linea.cantidad),
    () => {
        for (const linea of form.items) {
            if (linea.descuento_unitario) {
                linea.descuento = redondear(
                    linea.descuento_unitario * numero(linea.cantidad),
                );
            }
        }
    },
);

const seriesValidas = computed(() =>
    props.series.filter(
        (s) =>
            s.tipo_documento ===
                (esCredito.value ? 'NOTA_CREDITO' : 'NOTA_DEBITO') &&
            (!referencia.value ||
                s.codigo_serie.startsWith(referencia.value.serie[0])),
    ),
);

watch(
    seriesValidas,
    (series) => {
        if (!series.some((s) => s.id === form.serie_id)) {
            form.serie_id = series[0]?.id ?? null;
        }
    },
    { immediate: true },
);

const serie = computed(() =>
    seriesValidas.value.find((s) => s.id === form.serie_id),
);

const totales = computed(() => {
    if (!referencia.value || ajustaCuotas.value) {
        return calcularTotales([], 0, 18, 0);
    }

    return calcularTotales(
        form.items,
        0,
        referencia.value.porcentaje_igv,
        redondear(props.emision.icbper / (referencia.value.tipo_cambio || 1)),
    );
});

const excede = computed(
    () =>
        esCredito.value &&
        referencia.value !== null &&
        totales.value.total > referencia.value.disponible + 0.001,
);

const puedeEmitir = computed(
    () =>
        !props.emision.impedimentos.length &&
        referencia.value !== null &&
        form.serie_id !== null &&
        form.motivo_codigo !== '' &&
        (form.items.length > 0 || bloqueado.value) &&
        !excede.value &&
        !form.processing,
);

function emitir(): void {
    if (!puedeEmitir.value) {
        return;
    }

    form.transform(({ items, ...datos }) => ({
        ...datos,
        items: bloqueado.value
            ? []
            : items.map((item) => ({
                  producto_id: item.producto_id,
                  codigo: item.codigo || null,
                  descripcion: item.descripcion,
                  unidad_medida: item.unidad_medida,
                  cantidad: item.cantidad,
                  precio_unitario: item.precio_unitario,
                  descuento: item.descuento || 0,
                  tipo_afectacion_igv: item.tipo_afectacion_igv,
                  gratuito: item.gratuito,
                  impuesto_bolsa: item.impuesto_bolsa,
              })),
    })).post(props.emision.url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            quitarReferencia();
            form.observaciones = '';
            form.clave_emision = nuevaClave();
        },
    });
}

// ── Resultado y envíos pendientes ───────────────────────────────────────────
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
            onFinish: () => (reintentando.value = false),
        },
    );
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-3 p-2.5 sm:p-3.5 lg:p-4">
        <Head title="Nota de crédito o débito" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div
                role="tablist"
                aria-label="Tipo de nota"
                class="grid w-full grid-cols-2 gap-1 rounded-xs border border-border bg-muted/30 p-1 sm:w-[28rem]"
            >
                <button
                    v-for="opcion in pestanas"
                    :key="opcion.tipo"
                    type="button"
                    role="tab"
                    :aria-selected="form.tipo_documento === opcion.tipo"
                    class="flex cursor-pointer items-center justify-center gap-2 rounded-xs py-2 text-sm font-bold transition-colors"
                    :class="
                        form.tipo_documento === opcion.tipo
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="cambiarTipo(opcion.tipo)"
                >
                    <component :is="opcion.icono" class="size-4" />
                    {{ opcion.texto }}
                </button>
            </div>
            <div class="flex gap-1.5">
                <Badge variant="outline">{{
                    emision.metodo === 'pse'
                        ? 'PSE Facturalo'
                        : 'Certificado propio'
                }}</Badge>
                <Badge variant="secondary">{{
                    emision.entorno === 'produccion' ? 'Producción' : 'Pruebas'
                }}</Badge>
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
                {{ pendientes.length }} nota(s) sin respuesta definitiva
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
                        · {{ pendiente.cliente }}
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

        <div class="grid grid-cols-1 items-start gap-3 xl:grid-cols-2">
            <section
                class="space-y-3 rounded-xs border border-border/80 bg-card p-3 shadow-xs"
            >
                <!-- 1. Documento que se modifica -->
                <div v-if="!referencia" class="space-y-1">
                    <Label class="text-xs" for="n_buscar"
                        >Boleta o factura que se modifica</Label
                    >
                    <div class="relative">
                        <Search
                            class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="n_buscar"
                            v-model="busqueda"
                            placeholder="Número (F001-12), cliente o documento..."
                            class="pl-9"
                            autocomplete="off"
                            @input="buscar()"
                            @focus="buscar(true)"
                            @blur="listaAbierta = false"
                            @keydown.escape="listaAbierta = false"
                        />
                        <div
                            v-if="listaAbierta"
                            class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-xs border border-border bg-popover p-1 shadow-md"
                        >
                            <p
                                v-if="!encontrados.length"
                                class="px-2 py-3 text-center text-xs text-muted-foreground"
                            >
                                Sin comprobantes aceptados que coincidan.
                            </p>
                            <button
                                v-for="documento in encontrados"
                                :key="documento.id"
                                type="button"
                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xs px-2 py-1.5 text-left text-xs hover:bg-accent"
                                @mousedown.prevent="cargar(documento.id)"
                            >
                                <span>
                                    <span class="font-mono font-semibold">{{
                                        documento.numero
                                    }}</span>
                                    · {{ documento.cliente }}
                                    <span class="block text-muted-foreground"
                                        >{{ documento.tipo }} ·
                                        {{ documento.fecha }}</span
                                    >
                                </span>
                                <span class="shrink-0 font-mono">{{
                                    dinero(documento.total, documento.moneda)
                                }}</span>
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="cargando"
                        class="flex items-center gap-2 text-xs text-muted-foreground"
                    >
                        <Loader2 class="size-3.5 animate-spin" /> Cargando…
                    </p>
                    <p v-if="aviso" class="text-xs text-destructive">
                        {{ aviso }}
                    </p>
                    <InputError :message="errores.comprobante_id" />
                </div>

                <div
                    v-else
                    class="rounded-xs border border-primary/30 bg-primary/5 p-3 text-sm"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="font-bold">
                                {{ referencia.tipo }} {{ referencia.numero }}
                            </p>
                            <p class="text-xs">
                                {{ referencia.cliente.nombre }} ·
                                {{ referencia.cliente.numero_documento }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Emitida el {{ referencia.fecha_emision }} ·
                                Total
                                {{
                                    dinero(referencia.total, referencia.moneda)
                                }}
                                · Por acreditar
                                {{
                                    dinero(
                                        referencia.disponible,
                                        referencia.moneda,
                                    )
                                }}
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label="Elegir otro documento"
                            @click="quitarReferencia"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <InputError :message="errores.comprobante_id" />
                </div>

                <!-- 2. Datos de la nota -->
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                    <div class="space-y-1">
                        <Label class="text-xs">Serie</Label>
                        <SearchSelect
                            v-model="form.serie_id"
                            :options="
                                seriesValidas.map((s) => ({
                                    value: s.id,
                                    label: s.codigo_serie,
                                }))
                            "
                            placeholder="Sin series"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Correlativo</Label>
                        <Input
                            :model-value="serie?.numero_actual ?? '—'"
                            readonly
                            tabindex="-1"
                            class="h-8 bg-muted/40 font-mono"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Fecha de emisión</Label>
                        <Input
                            v-model="form.fecha_emision"
                            type="date"
                            :min="emision.fecha_minima"
                            :max="emision.hoy"
                            class="h-8"
                        />
                    </div>
                </div>
                <InputError
                    :message="errores.serie_id ?? errores.fecha_emision"
                />
                <p
                    v-if="!seriesValidas.length"
                    class="text-xs text-destructive"
                >
                    No hay series de
                    {{ esCredito ? 'nota de crédito' : 'nota de débito' }}
                    <template v-if="referencia">
                        que empiecen con {{ referencia.serie[0] }}</template
                    >. Créalas en la ficha de la empresa (por ejemplo
                    {{ referencia?.serie[0] ?? 'F'
                    }}{{ esCredito ? 'C' : 'D' }}01).
                </p>

                <div class="grid gap-2.5 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label class="text-xs">Motivo</Label>
                        <SearchSelect
                            :model-value="form.motivo_codigo"
                            :options="
                                motivos.map((m) => ({
                                    value: m.codigo,
                                    label: `${m.codigo} - ${m.nombre}`,
                                }))
                            "
                            :disabled="!referencia"
                            placeholder="Elige primero el documento"
                            @update:model-value="elegirMotivo(String($event))"
                        />
                        <InputError :message="errores.motivo_codigo" />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Sustento</Label>
                        <Input
                            v-model="form.motivo_descripcion"
                            maxlength="250"
                            class="h-8"
                        />
                        <InputError :message="errores.motivo_descripcion" />
                    </div>
                </div>

                <div v-if="ajustaCuotas" class="space-y-1.5">
                    <Label class="text-xs">Nuevo cronograma de cuotas</Label>
                    <div
                        v-for="(cuota, indice) in form.cuotas"
                        :key="indice"
                        class="flex items-center gap-1.5"
                    >
                        <Input
                            v-model="cuota.monto"
                            type="number"
                            min="0"
                            step="0.01"
                            class="h-8 font-mono"
                            :aria-label="`Monto de la cuota ${indice + 1}`"
                        />
                        <Input
                            v-model="cuota.fecha"
                            type="date"
                            class="h-8"
                            :aria-label="`Vencimiento de la cuota ${indice + 1}`"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Quitar la cuota ${indice + 1}`"
                            @click="form.cuotas.splice(indice, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="form.cuotas.push({ monto: '', fecha: '' })"
                    >
                        <Plus class="size-4" /> Cuota
                    </Button>
                    <InputError :message="errores.cuotas" />
                </div>

                <div class="space-y-1">
                    <Label class="text-xs">Observaciones</Label>
                    <Input
                        v-model="form.observaciones"
                        maxlength="250"
                        class="h-8"
                    />
                </div>

                <div
                    class="flex items-baseline justify-between border-t border-border pt-2"
                >
                    <span class="font-bold">Total de la nota</span>
                    <span class="font-mono text-2xl font-extrabold">{{
                        dinero(totales.total, referencia?.moneda ?? 'PEN')
                    }}</span>
                </div>
                <p v-if="excede" class="text-xs font-semibold text-destructive">
                    La nota supera lo que queda por acreditar.
                </p>
                <InputError :message="errores.emision" />

                <Button
                    type="button"
                    size="lg"
                    class="w-full"
                    :disabled="!puedeEmitir"
                    @click="emitir"
                >
                    <Loader2
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />
                    <Send v-else class="size-4" />
                    {{
                        form.processing
                            ? 'Enviando…'
                            : `Emitir nota de ${esCredito ? 'crédito' : 'débito'}`
                    }}
                </Button>
            </section>

            <section
                class="space-y-2 rounded-xs border border-border/80 bg-card p-3 shadow-xs"
            >
                <p
                    v-if="ajustaCuotas"
                    class="px-2 py-8 text-center text-xs text-muted-foreground"
                >
                    Este motivo solo cambia las cuotas: la nota va en cero.
                </p>
                <template v-else>
                    <p
                        v-if="bloqueado && referencia"
                        class="text-xs text-muted-foreground"
                    >
                        Se devuelve el documento completo, tal como se cobró.
                    </p>
                    <ItemsComprobante
                        v-model="form.items"
                        :igv="referencia?.porcentaje_igv ?? 18"
                        :icbper="emision.icbper"
                        :moneda="referencia?.moneda ?? 'PEN'"
                        :errores="errores"
                        :bloqueado="bloqueado"
                    />
                </template>
            </section>
        </div>

        <ResultadoEmision
            v-model:abierto="resultadoAbierto"
            :comprobante="mostrado"
            :reintentando="reintentando"
            @reintentar="reintentar"
        />
    </div>
</template>
