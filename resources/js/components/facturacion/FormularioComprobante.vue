<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2, Plus, Send, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ClienteComprobante from '@/components/facturacion/ClienteComprobante.vue';
import ItemsComprobante from '@/components/facturacion/ItemsComprobante.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchSelect } from '@/components/ui/select';
import {
    calcularTotales,
    dinero,
    nuevaClave,
    numero,
    redondear,
} from '@/lib/facturacion';
import type {
    CatalogoDetraccion,
    ClienteEmision,
    DatosEmision,
    LineaComprobante,
    MetodoPagoEmision,
    SerieEmision,
    TipoDocumentoComprobante,
} from '@/types/models/comprobante';

/** Una pestaña de emisión. Cada tipo conserva lo suyo al cambiar de pestaña. */
const props = defineProps<{
    tipo: TipoDocumentoComprobante;
    emision: DatosEmision;
    series: SerieEmision[];
    metodosPago: MetodoPagoEmision[];
    detraccion: CatalogoDetraccion;
}>();

const esFactura = props.tipo === '01';

const seriesDelTipo = computed(() =>
    props.series.filter(
        (s) => s.tipo_documento === (esFactura ? 'FACTURA' : 'BOLETA'),
    ),
);

function clienteInicial(): ClienteEmision {
    return {
        tipo_documento: esFactura ? '6' : '0',
        numero_documento: '',
        nombre: '',
        direccion: '',
    };
}

function detraccionInicial() {
    return {
        codigo: '037',
        medio_pago: '001',
        cuenta: props.emision.cuenta_detraccion ?? '',
        porcentaje: 12 as number | string,
    };
}

const form = useForm({
    clave_emision: nuevaClave(),
    tipo_documento: props.tipo,
    serie_id: seriesDelTipo.value[0]?.id ?? (null as number | null),
    fecha_emision: props.emision.hoy,
    moneda: 'PEN',
    tipo_cambio: '' as number | string,
    forma_pago: 'contado',
    cuotas: [] as { monto: number | string; fecha: string }[],
    metodo_pago_id: props.metodosPago[0]?.id ?? (null as number | null),
    referencia_pago: '',
    cliente: clienteInicial(),
    items: [] as LineaComprobante[],
    descuento_global: '' as number | string,
    con_detraccion: false,
    detraccion: detraccionInicial(),
    observaciones: '',
    orden_compra: '',
});

const errores = computed(() => form.errors as Partial<Record<string, string>>);

const serie = computed(() =>
    seriesDelTipo.value.find((s) => s.id === form.serie_id),
);

const tipoCambio = computed(() =>
    form.moneda === 'USD' ? numero(form.tipo_cambio) || 1 : 1,
);

const icbper = computed(() =>
    redondear(props.emision.icbper / tipoCambio.value),
);

const totales = computed(() =>
    calcularTotales(
        form.items,
        numero(form.descuento_global),
        props.emision.igv,
        icbper.value,
    ),
);

const totalEnSoles = computed(() =>
    redondear(totales.value.total * tipoCambio.value),
);

// ── Detracción ──────────────────────────────────────────────────────────────
const montoDetraccion = computed(() =>
    form.con_detraccion
        ? redondear(
              (totales.value.total *
                  tipoCambio.value *
                  numero(form.detraccion.porcentaje)) /
                  100,
          )
        : 0,
);

const neto = computed(() =>
    redondear(
        totales.value.total -
            redondear(montoDetraccion.value / tipoCambio.value),
    ),
);

const codigoSugerido = computed(
    () => form.items.find((i) => i.codigo_detraccion)?.codigo_detraccion,
);

const sugerirDetraccion = computed(
    () =>
        !form.con_detraccion &&
        Boolean(codigoSugerido.value) &&
        totalEnSoles.value > props.emision.detraccion_referencia,
);

function usarCodigo(codigo: string): void {
    form.detraccion.codigo = codigo;
    form.detraccion.porcentaje =
        props.detraccion.bienes.find((b) => b.codigo === codigo)?.porcentaje ??
        '';
}

function activarDetraccion(): void {
    if (form.con_detraccion && codigoSugerido.value) {
        usarCodigo(codigoSugerido.value);
    }
}

function aplicarSugerencia(): void {
    form.con_detraccion = true;
    activarDetraccion();
}

// ── Crédito ─────────────────────────────────────────────────────────────────
function enUnMes(meses: number): string {
    const [anio, mes, dia] = form.fecha_emision.split('-').map(Number);
    const fecha = new Date(anio, mes - 1 + meses, dia);

    return new Intl.DateTimeFormat('en-CA').format(fecha);
}

const sumaCuotas = computed(() =>
    redondear(form.cuotas.reduce((suma, c) => suma + numero(c.monto), 0)),
);

/** Reparte el neto en partes iguales; los céntimos sobrantes van a la última. */
function repartirCuotas(): void {
    const parte = Math.floor((neto.value / form.cuotas.length) * 100) / 100;

    form.cuotas.forEach((cuota, indice) => {
        cuota.monto =
            indice === form.cuotas.length - 1
                ? redondear(neto.value - parte * indice)
                : redondear(parte);
    });
}

function agregarCuota(): void {
    form.cuotas.push({ monto: '', fecha: enUnMes(form.cuotas.length + 1) });
    repartirCuotas();
}

function quitarCuota(indice: number): void {
    form.cuotas.splice(indice, 1);

    if (form.cuotas.length) {
        repartirCuotas();
    }
}

watch(
    () => form.forma_pago,
    (forma) => {
        if (forma === 'credito' && !form.cuotas.length) {
            agregarCuota();
        }
    },
);

watch(neto, () => {
    if (form.forma_pago === 'credito' && form.cuotas.length) {
        repartirCuotas();
    }
});

watch(seriesDelTipo, (series) => {
    if (!series.some((s) => s.id === form.serie_id)) {
        form.serie_id = series[0]?.id ?? null;
    }
});

const metodo = computed(() =>
    props.metodosPago.find((m) => m.id === form.metodo_pago_id),
);

const necesitaDocumento = computed(
    () =>
        !esFactura &&
        form.cliente.tipo_documento === '0' &&
        totalEnSoles.value > props.emision.maximo_sin_documento,
);

const masOpciones = ref(false);

const puedeEmitir = computed(
    () =>
        !props.emision.impedimentos.length &&
        form.items.length > 0 &&
        form.serie_id !== null &&
        !form.processing,
);

function limpiar(): void {
    form.reset(
        'cliente',
        'items',
        'cuotas',
        'forma_pago',
        'referencia_pago',
        'descuento_global',
        'con_detraccion',
        'detraccion',
        'observaciones',
        'orden_compra',
    );
    form.cliente = clienteInicial();
    form.items = [];
    form.cuotas = [];
    form.clave_emision = nuevaClave();
    form.clearErrors();
}

function emitir(): void {
    if (!puedeEmitir.value) {
        return;
    }

    form.transform(({ con_detraccion, detraccion, items, ...datos }) => ({
        ...datos,
        tipo_cambio: datos.moneda === 'USD' ? datos.tipo_cambio : null,
        descuento_global: datos.descuento_global || 0,
        detraccion: con_detraccion ? detraccion : null,
        items: items.map((item) => ({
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
        onSuccess: limpiar,
    });
}
</script>

<template>
    <div class="grid grid-cols-1 items-start gap-3 xl:grid-cols-2">
        <!-- Datos del comprobante, cliente, pago y totales -->
        <section
            class="space-y-3 rounded-xs border border-border/80 bg-card p-3 shadow-xs"
        >
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div class="space-y-1">
                    <Label class="text-xs">Serie</Label>
                    <SearchSelect
                        v-model="form.serie_id"
                        :options="
                            seriesDelTipo.map((s) => ({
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
                <div class="space-y-1">
                    <Label class="text-xs">Moneda</Label>
                    <SearchSelect
                        v-model="form.moneda"
                        :options="[
                            { value: 'PEN', label: 'Soles (PEN)' },
                            { value: 'USD', label: 'Dólares (USD)' },
                        ]"
                    />
                </div>
                <div v-if="form.moneda === 'USD'" class="space-y-1">
                    <Label class="text-xs">Tipo de cambio *</Label>
                    <Input
                        v-model="form.tipo_cambio"
                        type="number"
                        min="1"
                        step="0.001"
                        class="h-8 font-mono"
                    />
                </div>
            </div>
            <InputError :message="errores.serie_id ?? errores.fecha_emision" />
            <InputError :message="errores.tipo_cambio" />
            <p v-if="!seriesDelTipo.length" class="text-xs text-destructive">
                Esta sucursal no tiene series activas de
                {{ esFactura ? 'factura' : 'boleta' }}. Créalas en la ficha de
                la empresa.
            </p>

            <div class="border-t border-border/60 pt-3">
                <ClienteComprobante
                    v-model="form.cliente"
                    :es-factura="esFactura"
                    :errores="errores"
                />
                <p
                    v-if="necesitaDocumento"
                    class="mt-1.5 text-xs font-semibold text-destructive"
                >
                    Sobre S/ {{ emision.maximo_sin_documento }} la boleta debe
                    identificar al cliente.
                </p>
            </div>

            <div
                class="grid grid-cols-1 gap-3 border-t border-border/60 pt-3 sm:grid-cols-2"
            >
                <div class="space-y-2.5">
                    <div class="space-y-1">
                        <Label class="text-xs">Forma de pago</Label>
                        <div class="grid grid-cols-2 gap-1.5">
                            <Button
                                v-for="forma in [
                                    { valor: 'contado', texto: 'Contado' },
                                    { valor: 'credito', texto: 'Crédito' },
                                ]"
                                :key="forma.valor"
                                type="button"
                                size="sm"
                                :variant="
                                    form.forma_pago === forma.valor
                                        ? 'default'
                                        : 'outline'
                                "
                                :aria-pressed="form.forma_pago === forma.valor"
                                @click="form.forma_pago = forma.valor"
                            >
                                {{ forma.texto }}
                            </Button>
                        </div>
                    </div>

                    <template v-if="form.forma_pago === 'contado'">
                        <div class="space-y-1">
                            <Label class="text-xs">Método de pago</Label>
                            <SearchSelect
                                v-model="form.metodo_pago_id"
                                :options="
                                    metodosPago.map((m) => ({
                                        value: m.id,
                                        label: m.nombre,
                                    }))
                                "
                            />
                            <InputError :message="errores.metodo_pago_id" />
                        </div>
                        <div
                            v-if="metodo?.requiere_referencia"
                            class="space-y-1"
                        >
                            <Label class="text-xs">N.º de operación *</Label>
                            <Input
                                v-model="form.referencia_pago"
                                maxlength="100"
                                class="h-8"
                            />
                            <InputError :message="errores.referencia_pago" />
                        </div>
                    </template>

                    <div v-else class="space-y-1.5">
                        <div
                            v-for="(cuota, indice) in form.cuotas"
                            :key="indice"
                            class="flex items-center gap-1.5"
                        >
                            <span class="w-5 text-xs text-muted-foreground">{{
                                indice + 1
                            }}</span>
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
                                @click="quitarCuota(indice)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="agregarCuota"
                            >
                                <Plus class="size-4" /> Cuota
                            </Button>
                            <span
                                class="text-xs"
                                :class="
                                    sumaCuotas === neto
                                        ? 'text-muted-foreground'
                                        : 'font-semibold text-destructive'
                                "
                            >
                                {{ dinero(sumaCuotas, form.moneda) }} de
                                {{ dinero(neto, form.moneda) }}
                            </span>
                        </div>
                        <InputError :message="errores.cuotas" />
                    </div>
                </div>

                <dl class="space-y-1.5 text-sm">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-xs">Descuento global</dt>
                        <dd>
                            <Input
                                v-model="form.descuento_global"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0.00"
                                class="h-8 w-28 text-right font-mono"
                                aria-label="Descuento global con IGV"
                            />
                        </dd>
                    </div>
                    <InputError :message="errores.descuento_global" />
                    <template
                        v-for="fila in [
                            ['Op. gravadas', totales.gravadas],
                            ['Op. exoneradas', totales.exoneradas],
                            ['Op. inafectas', totales.inafectas],
                            ['Op. gratuitas', totales.gratuitas],
                            [`IGV (${emision.igv}%)`, totales.igv],
                            ['ICBPER', totales.icbper],
                        ]"
                        :key="fila[0]"
                    >
                        <div
                            v-if="
                                Number(fila[1]) > 0 ||
                                fila[0] === 'Op. gravadas'
                            "
                            class="flex justify-between text-xs text-muted-foreground"
                        >
                            <dt>{{ fila[0] }}</dt>
                            <dd class="font-mono">
                                {{ Number(fila[1]).toFixed(2) }}
                            </dd>
                        </div>
                    </template>
                    <div
                        class="flex items-baseline justify-between border-t border-border pt-1.5"
                    >
                        <dt class="font-bold">Total</dt>
                        <dd class="font-mono text-2xl font-extrabold">
                            {{ dinero(totales.total, form.moneda) }}
                        </dd>
                    </div>
                    <template v-if="form.con_detraccion">
                        <div
                            class="flex justify-between text-xs text-muted-foreground"
                        >
                            <dt>Detracción</dt>
                            <dd class="font-mono">
                                {{ dinero(montoDetraccion) }}
                            </dd>
                        </div>
                        <div class="flex justify-between text-xs font-semibold">
                            <dt>Neto a cobrar</dt>
                            <dd class="font-mono">
                                {{ dinero(neto, form.moneda) }}
                            </dd>
                        </div>
                    </template>
                </dl>
            </div>

            <!-- Detracción -->
            <div class="space-y-2 border-t border-border/60 pt-3">
                <p
                    v-if="sugerirDetraccion"
                    class="flex flex-wrap items-center gap-2 rounded-xs border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300"
                >
                    Hay ítems sujetos a detracción y el total supera S/
                    {{ emision.detraccion_referencia }}.
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="aplicarSugerencia"
                        >Aplicar detracción</Button
                    >
                </p>
                <label class="flex cursor-pointer items-center gap-2 text-sm">
                    <input
                        v-model="form.con_detraccion"
                        type="checkbox"
                        class="size-4 accent-primary"
                        @change="activarDetraccion"
                    />
                    Operación sujeta a detracción
                </label>

                <template v-if="form.con_detraccion">
                    <p
                        v-if="!esFactura"
                        class="text-xs text-amber-700 dark:text-amber-300"
                    >
                        En una boleta la detracción solo corresponde si el
                        comprador es una entidad del Sector Público (RS
                        183-2004/SUNAT). Confírmalo con tu contador.
                    </p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <div class="space-y-1 sm:col-span-2">
                            <Label class="text-xs">Bien o servicio</Label>
                            <SearchSelect
                                :model-value="form.detraccion.codigo"
                                :options="
                                    detraccion.bienes.map((b) => ({
                                        value: b.codigo,
                                        label: `${b.codigo} - ${b.nombre} (${b.porcentaje}%)`,
                                    }))
                                "
                                @update:model-value="usarCodigo(String($event))"
                            />
                            <InputError
                                :message="errores['detraccion.codigo']"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label class="text-xs">Porcentaje</Label>
                            <Input
                                v-model="form.detraccion.porcentaje"
                                type="number"
                                min="0"
                                step="0.01"
                                class="h-8 font-mono"
                            />
                            <InputError
                                :message="errores['detraccion.porcentaje']"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label class="text-xs">Medio de pago</Label>
                            <SearchSelect
                                v-model="form.detraccion.medio_pago"
                                :options="
                                    detraccion.medios_pago.map((m) => ({
                                        value: m.codigo,
                                        label: `${m.codigo} - ${m.nombre}`,
                                    }))
                                "
                            />
                        </div>
                        <div class="space-y-1 sm:col-span-2">
                            <Label class="text-xs"
                                >Cuenta del Banco de la Nación</Label
                            >
                            <Input
                                v-model="form.detraccion.cuenta"
                                maxlength="30"
                                class="h-8 font-mono"
                            />
                            <InputError
                                :message="errores['detraccion.cuenta']"
                            />
                        </div>
                    </div>
                </template>
            </div>

            <div class="space-y-2 border-t border-border/60 pt-3">
                <button
                    type="button"
                    class="cursor-pointer text-xs font-semibold text-primary hover:underline"
                    :aria-expanded="masOpciones"
                    @click="masOpciones = !masOpciones"
                >
                    {{ masOpciones ? 'Ocultar' : 'Agregar' }} observaciones y
                    orden de compra
                </button>
                <div v-if="masOpciones" class="grid gap-2 sm:grid-cols-3">
                    <div class="space-y-1 sm:col-span-2">
                        <Label class="text-xs">Observaciones</Label>
                        <Input
                            v-model="form.observaciones"
                            maxlength="250"
                            class="h-8"
                        />
                        <InputError :message="errores.observaciones" />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Orden de compra</Label>
                        <Input
                            v-model="form.orden_compra"
                            maxlength="20"
                            class="h-8"
                        />
                        <InputError :message="errores.orden_compra" />
                    </div>
                </div>
            </div>

            <InputError :message="errores.emision" />

            <Button
                type="button"
                size="lg"
                class="w-full"
                :disabled="!puedeEmitir"
                @click="emitir"
            >
                <Loader2 v-if="form.processing" class="size-4 animate-spin" />
                <Send v-else class="size-4" />
                {{
                    form.processing
                        ? 'Enviando…'
                        : `Emitir ${esFactura ? 'factura' : 'boleta'}`
                }}
            </Button>
        </section>

        <!-- Ítems -->
        <section
            class="rounded-xs border border-border/80 bg-card p-3 shadow-xs"
        >
            <ItemsComprobante
                v-model="form.items"
                :igv="emision.igv"
                :icbper="icbper"
                :moneda="form.moneda"
                :errores="errores"
            />
        </section>
    </div>
</template>
