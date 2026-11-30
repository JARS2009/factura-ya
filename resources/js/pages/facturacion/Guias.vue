<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Loader2,
    MapPin,
    Plus,
    RefreshCw,
    Search,
    Send,
    Truck,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ClienteComprobante from '@/components/facturacion/ClienteComprobante.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchSelect } from '@/components/ui/select';
import {
    consultarJson,
    esServicio,
    estadosGuia,
    nuevaClave,
    unidadesDe,
} from '@/lib/facturacion';
import type {
    ClienteEmision,
    DocumentoEncontrado,
    ProductoEmision,
} from '@/types/models/comprobante';
import type { GuiaResumen } from '@/types/models/guia';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Guía de remisión', href: '/facturacion/guias' },
        ],
    },
});

interface Bien {
    codigo: string;
    descripcion: string;
    unidad_medida: string;
    cantidad: number | string;
}

const props = defineProps<{
    emision: {
        metodo: 'certificado' | 'pse';
        entorno: 'beta' | 'produccion';
        url: string;
        impedimentos: string[];
        hoy: string;
    };
    origen: { ubigeo: string; direccion: string; cod_local: string };
    series: { id: number; codigo_serie: string; numero_actual: number }[];
    motivos: { codigo: string; nombre: string }[];
    resultado: GuiaResumen | null;
}>();

const unidades = unidadesDe(false).map((u) => u.value);
const destinatarioInicial = (): ClienteEmision => ({
    tipo_documento: '6',
    numero_documento: '',
    nombre: '',
    direccion: '',
});
const puntoInicial = (origen: boolean) => ({
    ubigeo: origen ? props.origen.ubigeo : '',
    direccion: origen ? props.origen.direccion : '',
    cod_local: origen ? props.origen.cod_local : '',
});

const form = useForm({
    clave_emision: nuevaClave(),
    serie_id: props.series[0]?.id ?? (null as number | null),
    comprobante_id: null as number | null,
    motivo_traslado: '01',
    descripcion_motivo: '',
    modalidad: '02',
    fecha_traslado: props.emision.hoy,
    fecha_entrega: props.emision.hoy,
    peso_total: '' as number | string,
    numero_bultos: '' as number | string,
    destinatario: destinatarioInicial(),
    tercero: { tipo_documento: '6', numero_documento: '', nombre: '' },
    partida: puntoInicial(true),
    llegada: puntoInicial(false),
    transportista: { numero_documento: '', nombre: '', numero_mtc: '' },
    vehiculo_m1l: false,
    vehiculo_placa: '',
    conductor: {
        tipo_documento: '1',
        numero_documento: '',
        nombres: '',
        apellidos: '',
        licencia: '',
    },
    items: [] as Bien[],
    observaciones: '',
});
const errores = computed(() => form.errors as Partial<Record<string, string>>);

const serie = computed(() => props.series.find((s) => s.id === form.serie_id));
const destinatarioPropio = computed(() =>
    ['02', '04', '07', '18'].includes(form.motivo_traslado),
);
const etiquetaTercero = computed(() => {
    if (form.motivo_traslado === '03') {
        return 'Comprador';
    }

    return ['02', '07'].includes(form.motivo_traslado) ? 'Proveedor' : null;
});

watch(
    () => form.destinatario.direccion,
    (direccion) => {
        if (direccion && !form.llegada.direccion) {
            form.llegada.direccion = direccion.slice(0, 150);
        }
    },
);

// ── Boleta o factura de referencia ──────────────────────────────────────────
const referencia = ref<string | null>(null);
const busquedaDoc = ref('');
const documentos = ref<DocumentoEncontrado[]>([]);
const listaDocs = ref(false);
let esperaDocs: ReturnType<typeof setTimeout> | undefined;

function buscarDocumento(): void {
    clearTimeout(esperaDocs);
    listaDocs.value = true;
    esperaDocs = setTimeout(async () => {
        documentos.value = await consultarJson<DocumentoEncontrado[]>(
            `/facturacion/notas/buscar?q=${encodeURIComponent(busquedaDoc.value.trim())}`,
        ).catch(() => []);
    }, 250);
}

async function usarDocumento(id: number): Promise<void> {
    listaDocs.value = false;
    const datos = await consultarJson<{
        id: number;
        numero: string;
        tipo: string;
        destinatario: ClienteEmision;
        items: Bien[];
    }>(`/facturacion/guias/referencia/${id}`).catch(() => null);

    if (!datos) {
        return;
    }

    form.comprobante_id = datos.id;
    referencia.value = `${datos.tipo} ${datos.numero}`;
    busquedaDoc.value = '';
    form.items = datos.items.map((item) => ({ ...item }));
    aviso.value = datos.items.length
        ? ''
        : 'Ese documento solo tiene servicios: no hay bienes que trasladar.';

    if (datos.destinatario.tipo_documento !== '0') {
        form.destinatario = {
            ...datos.destinatario,
            direccion: datos.destinatario.direccion ?? '',
        };
    }
}

function quitarDocumento(): void {
    form.comprobante_id = null;
    referencia.value = null;
}

// ── Consultas de ayuda (RUC y DNI) ──────────────────────────────────────────
const consultando = ref(false);
const aviso = ref('');

async function consultar(accion: () => Promise<void>): Promise<void> {
    if (consultando.value) {
        return;
    }

    consultando.value = true;
    aviso.value = '';

    try {
        await accion();
    } catch {
        aviso.value = 'No se pudo consultar. Completa los datos a mano.';
    } finally {
        consultando.value = false;
    }
}

interface DatosRuc {
    razon_social: string | null;
    direccion: string | null;
    ubigeo: string | null;
    error: string | null;
}

const llegadaDesdeSunat = () =>
    consultar(async () => {
        const datos = await consultarJson<DatosRuc>(
            `/api/ruc/${form.destinatario.numero_documento}`,
        );
        form.llegada.ubigeo = datos.ubigeo ?? form.llegada.ubigeo;
        form.llegada.direccion =
            datos.direccion?.slice(0, 150) ?? form.llegada.direccion;
        aviso.value = datos.error ?? '';
    });

const buscarTransportista = () =>
    consultar(async () => {
        const datos = await consultarJson<DatosRuc>(
            `/api/ruc/${form.transportista.numero_documento}`,
        );
        form.transportista.nombre = datos.razon_social ?? '';
        aviso.value = datos.error ?? '';
    });

const buscarConductor = () =>
    consultar(async () => {
        const datos = await consultarJson<{
            nombres: string | null;
            apellido_paterno: string | null;
            apellido_materno: string | null;
            error: string | null;
        }>(`/api/dni/${form.conductor.numero_documento}`);
        form.conductor.nombres = datos.nombres ?? '';
        form.conductor.apellidos = [
            datos.apellido_paterno,
            datos.apellido_materno,
        ]
            .filter(Boolean)
            .join(' ');
        aviso.value = datos.error ?? '';
    });

// ── Bienes ──────────────────────────────────────────────────────────────────
const busquedaBien = ref('');
const productos = ref<ProductoEmision[]>([]);
const listaProductos = ref(false);
let esperaProductos: ReturnType<typeof setTimeout> | undefined;

function buscarProducto(): void {
    clearTimeout(esperaProductos);
    listaProductos.value = true;
    esperaProductos = setTimeout(async () => {
        const encontrados = await consultarJson<ProductoEmision[]>(
            `/facturacion/productos?q=${encodeURIComponent(busquedaBien.value.trim())}`,
        ).catch(() => []);
        // Los servicios no se trasladan.
        productos.value = encontrados.filter(
            (p) => !esServicio(p.unidad_medida),
        );
    }, 250);
}

function agregarProducto(producto: ProductoEmision): void {
    form.items.push({
        codigo: producto.codigo ?? '',
        descripcion: producto.nombre,
        unidad_medida: producto.unidad_medida,
        cantidad: 1,
    });
    busquedaBien.value = '';
    listaProductos.value = false;
}

const erroresDeItems = computed(() =>
    Object.entries(errores.value)
        .filter(([campo]) => campo === 'items' || campo.startsWith('items.'))
        .map(([, mensaje]) => mensaje),
);

onBeforeUnmount(() => {
    clearTimeout(esperaDocs);
    clearTimeout(esperaProductos);
});

// ── Emisión y resultado ─────────────────────────────────────────────────────
const puedeEmitir = computed(
    () =>
        !props.emision.impedimentos.length &&
        form.serie_id !== null &&
        form.items.length > 0 &&
        !form.processing,
);

function emitir(): void {
    if (!puedeEmitir.value) {
        return;
    }

    form.transform((datos) => ({
        ...datos,
        numero_bultos: datos.numero_bultos || null,
    })).post(props.emision.url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            form.reset(
                'comprobante_id',
                'destinatario',
                'tercero',
                'llegada',
                'items',
                'peso_total',
                'numero_bultos',
                'observaciones',
            );
            form.destinatario = destinatarioInicial();
            form.llegada = puntoInicial(false);
            form.items = [];
            form.clave_emision = nuevaClave();
            referencia.value = null;
        },
    });
}

const resultadoAbierto = ref(false);
const mostrada = ref<GuiaResumen | null>(null);
const reintentando = ref(false);

watch(
    () => props.resultado,
    (resultado) => {
        if (resultado) {
            mostrada.value = resultado;
            resultadoAbierto.value = true;
        }
    },
    { immediate: true },
);

function reintentar(guia: GuiaResumen): void {
    if (!guia.reintentar_url || reintentando.value) {
        return;
    }

    reintentando.value = true;
    router.post(
        guia.reintentar_url,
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
        <Head title="Guía de remisión" />

        <div class="flex justify-end gap-1.5">
            <Badge variant="outline">{{
                emision.metodo === 'pse'
                    ? 'PSE Facturalo'
                    : 'Certificado propio'
            }}</Badge>
            <Badge variant="secondary">{{
                emision.entorno === 'produccion' ? 'Producción' : 'Pruebas'
            }}</Badge>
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
        <p
            v-if="
                emision.entorno === 'beta' && emision.metodo === 'certificado'
            "
            class="rounded-xs border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300"
        >
            SUNAT no tiene entorno de pruebas para guías: en pruebas se envían
            al simulador de Nubefact. No uses datos reales.
        </p>

        <div class="grid grid-cols-1 items-start gap-3 xl:grid-cols-2">
            <!-- Traslado, destinatario y puntos -->
            <section
                class="space-y-3 rounded-xs border border-border/80 bg-card p-3 shadow-xs"
            >
                <div class="space-y-1">
                    <Label class="text-xs"
                        >Cargar desde una boleta o factura (opcional)</Label
                    >
                    <div
                        v-if="referencia"
                        class="flex items-center justify-between rounded-xs border border-primary/30 bg-primary/5 px-3 py-1.5 text-sm font-semibold"
                    >
                        {{ referencia }}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label="Quitar la referencia"
                            @click="quitarDocumento"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <div v-else class="relative">
                        <Search
                            class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="busquedaDoc"
                            placeholder="Número, cliente o documento..."
                            class="h-8 pl-9"
                            autocomplete="off"
                            aria-label="Buscar boleta o factura"
                            @input="buscarDocumento"
                            @focus="buscarDocumento"
                            @blur="listaDocs = false"
                        />
                        <div
                            v-if="listaDocs && documentos.length"
                            class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-xs border border-border bg-popover p-1 shadow-md"
                        >
                            <button
                                v-for="documento in documentos"
                                :key="documento.id"
                                type="button"
                                class="w-full cursor-pointer rounded-xs px-2 py-1.5 text-left text-xs hover:bg-accent"
                                @mousedown.prevent="usarDocumento(documento.id)"
                            >
                                <span class="font-mono font-semibold">{{
                                    documento.numero
                                }}</span>
                                · {{ documento.cliente }} ·
                                {{ documento.fecha }}
                            </button>
                        </div>
                    </div>
                    <InputError :message="errores.comprobante_id" />
                </div>

                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div class="space-y-1">
                        <Label class="text-xs">Serie</Label>
                        <SearchSelect
                            v-model="form.serie_id"
                            :options="
                                series.map((s) => ({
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
                    <div class="space-y-1 sm:col-span-2">
                        <Label class="text-xs">Motivo de traslado</Label>
                        <SearchSelect
                            v-model="form.motivo_traslado"
                            :options="
                                motivos.map((m) => ({
                                    value: m.codigo,
                                    label: `${m.codigo} - ${m.nombre}`,
                                }))
                            "
                        />
                    </div>
                    <div
                        v-if="form.motivo_traslado === '13'"
                        class="space-y-1 sm:col-span-4"
                    >
                        <Label class="text-xs">Describe el motivo *</Label>
                        <Input
                            v-model="form.descripcion_motivo"
                            maxlength="100"
                            class="h-8"
                        />
                        <InputError :message="errores.descripcion_motivo" />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Inicio del traslado</Label>
                        <Input
                            v-model="form.fecha_traslado"
                            type="date"
                            :min="emision.hoy"
                            class="h-8"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Peso bruto (kg) *</Label>
                        <Input
                            v-model="form.peso_total"
                            type="number"
                            min="0"
                            step="0.001"
                            class="h-8 font-mono"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Bultos</Label>
                        <Input
                            v-model="form.numero_bultos"
                            type="number"
                            min="1"
                            class="h-8 font-mono"
                        />
                    </div>
                </div>
                <InputError
                    :message="
                        errores.serie_id ??
                        errores.fecha_traslado ??
                        errores.peso_total
                    "
                />

                <div class="space-y-2 border-t border-border/60 pt-3">
                    <p class="text-xs font-bold">Destinatario</p>
                    <p
                        v-if="destinatarioPropio"
                        class="text-xs text-muted-foreground"
                    >
                        Con este motivo el destinatario es tu propia empresa.
                    </p>
                    <ClienteComprobante
                        v-else
                        v-model="form.destinatario"
                        :es-factura="false"
                        :errores="{
                            'cliente.tipo_documento':
                                errores['destinatario.tipo_documento'],
                            'cliente.numero_documento':
                                errores['destinatario.numero_documento'] ??
                                errores.destinatario,
                            'cliente.nombre': errores['destinatario.nombre'],
                        }"
                    />

                    <div
                        v-if="etiquetaTercero"
                        class="grid gap-2 sm:grid-cols-3"
                    >
                        <div class="space-y-1">
                            <Label class="text-xs"
                                >RUC o DNI del
                                {{ etiquetaTercero.toLowerCase() }}</Label
                            >
                            <Input
                                v-model="form.tercero.numero_documento"
                                maxlength="11"
                                class="h-8 font-mono"
                                @input="
                                    form.tercero.tipo_documento =
                                        form.tercero.numero_documento.length ===
                                        8
                                            ? '1'
                                            : '6'
                                "
                            />
                        </div>
                        <div class="space-y-1 sm:col-span-2">
                            <Label class="text-xs">{{ etiquetaTercero }}</Label>
                            <Input
                                v-model="form.tercero.nombre"
                                maxlength="200"
                                class="h-8"
                            />
                        </div>
                        <InputError
                            class="sm:col-span-3"
                            :message="
                                errores.tercero ??
                                errores['tercero.numero_documento'] ??
                                errores['tercero.nombre']
                            "
                        />
                    </div>
                </div>

                <div class="space-y-2 border-t border-border/60 pt-3">
                    <div
                        v-for="punto in [
                            {
                                clave: 'partida' as const,
                                texto: 'Punto de partida',
                            },
                            {
                                clave: 'llegada' as const,
                                texto: 'Punto de llegada',
                            },
                        ]"
                        :key="punto.clave"
                        class="space-y-1"
                    >
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold">{{ punto.texto }}</p>
                            <Button
                                v-if="
                                    punto.clave === 'llegada' &&
                                    !destinatarioPropio &&
                                    form.destinatario.numero_documento
                                        .length === 11
                                "
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="consultando"
                                @click="llegadaDesdeSunat"
                            >
                                <MapPin class="size-4" /> Domicilio SUNAT
                            </Button>
                        </div>
                        <div class="grid grid-cols-12 gap-2">
                            <Input
                                v-model="form[punto.clave].ubigeo"
                                maxlength="6"
                                placeholder="Ubigeo"
                                inputmode="numeric"
                                class="col-span-4 h-8 font-mono sm:col-span-2"
                                :aria-label="`Ubigeo del ${punto.texto.toLowerCase()}`"
                            />
                            <Input
                                v-model="form[punto.clave].direccion"
                                maxlength="150"
                                placeholder="Dirección"
                                class="col-span-8 h-8"
                                :class="
                                    form.motivo_traslado === '04'
                                        ? 'sm:col-span-8'
                                        : 'sm:col-span-10'
                                "
                                :aria-label="`Dirección del ${punto.texto.toLowerCase()}`"
                            />
                            <Input
                                v-if="form.motivo_traslado === '04'"
                                v-model="form[punto.clave].cod_local"
                                maxlength="4"
                                placeholder="Local"
                                class="col-span-4 h-8 font-mono sm:col-span-2"
                                :aria-label="`Código de establecimiento del ${punto.texto.toLowerCase()}`"
                            />
                        </div>
                        <InputError
                            :message="
                                errores[`${punto.clave}.ubigeo`] ??
                                errores[`${punto.clave}.direccion`] ??
                                errores[`${punto.clave}.cod_local`]
                            "
                        />
                    </div>
                </div>
            </section>

            <!-- Transporte y bienes -->
            <section
                class="space-y-3 rounded-xs border border-border/80 bg-card p-3 shadow-xs"
            >
                <div class="grid grid-cols-2 gap-1.5">
                    <Button
                        v-for="modalidad in [
                            { valor: '02', texto: 'Transporte privado' },
                            { valor: '01', texto: 'Transporte público' },
                        ]"
                        :key="modalidad.valor"
                        type="button"
                        size="sm"
                        :variant="
                            form.modalidad === modalidad.valor
                                ? 'default'
                                : 'outline'
                        "
                        :aria-pressed="form.modalidad === modalidad.valor"
                        @click="form.modalidad = modalidad.valor"
                    >
                        <Truck class="size-4" /> {{ modalidad.texto }}
                    </Button>
                </div>

                <div
                    v-if="form.modalidad === '01'"
                    class="grid gap-2 sm:grid-cols-2"
                >
                    <div class="space-y-1">
                        <Label class="text-xs">RUC del transportista</Label>
                        <div class="flex gap-1.5">
                            <Input
                                v-model="form.transportista.numero_documento"
                                maxlength="11"
                                class="h-8 font-mono"
                                @keydown.enter.prevent="buscarTransportista"
                            />
                            <Button
                                type="button"
                                size="sm"
                                :disabled="consultando"
                                aria-label="Consultar el RUC del transportista"
                                @click="buscarTransportista"
                            >
                                <Search class="size-4" />
                            </Button>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Razón social</Label>
                        <Input
                            v-model="form.transportista.nombre"
                            maxlength="200"
                            class="h-8"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Registro MTC</Label>
                        <Input
                            v-model="form.transportista.numero_mtc"
                            maxlength="20"
                            class="h-8"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label class="text-xs">Entrega al transportista</Label>
                        <Input
                            v-model="form.fecha_entrega"
                            type="date"
                            :min="emision.hoy"
                            class="h-8"
                        />
                    </div>
                    <InputError
                        class="sm:col-span-2"
                        :message="
                            errores.transportista ??
                            errores['transportista.numero_documento'] ??
                            errores['transportista.nombre'] ??
                            errores.fecha_entrega
                        "
                    />
                </div>

                <div v-else class="space-y-2">
                    <label
                        class="flex cursor-pointer items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.vehiculo_m1l"
                            type="checkbox"
                            class="size-4 accent-primary"
                        />
                        Vehículo M1 o L (auto o moto): sin placa ni conductor
                    </label>
                    <div
                        v-if="!form.vehiculo_m1l"
                        class="grid gap-2 sm:grid-cols-2"
                    >
                        <div class="space-y-1">
                            <Label class="text-xs">Placa</Label>
                            <Input
                                v-model="form.vehiculo_placa"
                                maxlength="10"
                                class="h-8 font-mono uppercase"
                            />
                            <InputError :message="errores.vehiculo_placa" />
                        </div>
                        <div class="space-y-1">
                            <Label class="text-xs">DNI del conductor</Label>
                            <div class="flex gap-1.5">
                                <Input
                                    v-model="form.conductor.numero_documento"
                                    maxlength="15"
                                    class="h-8 font-mono"
                                    @keydown.enter.prevent="buscarConductor"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    :disabled="consultando"
                                    aria-label="Consultar el DNI del conductor"
                                    @click="buscarConductor"
                                >
                                    <Search class="size-4" />
                                </Button>
                            </div>
                        </div>
                        <div class="space-y-1">
                            <Label class="text-xs">Nombres</Label>
                            <Input
                                v-model="form.conductor.nombres"
                                maxlength="100"
                                class="h-8"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label class="text-xs">Apellidos</Label>
                            <Input
                                v-model="form.conductor.apellidos"
                                maxlength="100"
                                class="h-8"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label class="text-xs">Licencia de conducir</Label>
                            <Input
                                v-model="form.conductor.licencia"
                                maxlength="12"
                                class="h-8 font-mono uppercase"
                            />
                        </div>
                        <InputError
                            class="sm:col-span-2"
                            :message="
                                errores.conductor ??
                                errores['conductor.numero_documento'] ??
                                errores['conductor.nombres'] ??
                                errores['conductor.apellidos'] ??
                                errores['conductor.licencia']
                            "
                        />
                    </div>
                </div>

                <p
                    v-if="aviso"
                    class="text-xs text-amber-700 dark:text-amber-300"
                >
                    {{ aviso }}
                </p>

                <div class="space-y-2 border-t border-border/60 pt-3">
                    <div class="flex gap-2">
                        <div class="relative flex-1">
                            <Search
                                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="busquedaBien"
                                placeholder="Buscar producto..."
                                class="pl-9"
                                autocomplete="off"
                                aria-label="Buscar producto a trasladar"
                                @input="buscarProducto"
                                @focus="buscarProducto"
                                @blur="listaProductos = false"
                                @keydown.enter.prevent
                            />
                            <div
                                v-if="listaProductos && productos.length"
                                class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-xs border border-border bg-popover p-1 shadow-md"
                            >
                                <button
                                    v-for="producto in productos"
                                    :key="producto.id"
                                    type="button"
                                    class="w-full cursor-pointer rounded-xs px-2 py-1.5 text-left text-xs hover:bg-accent"
                                    @mousedown.prevent="
                                        agregarProducto(producto)
                                    "
                                >
                                    <span
                                        class="mr-1.5 font-mono text-muted-foreground"
                                        >{{ producto.codigo }}</span
                                    >{{ producto.nombre }}
                                </button>
                            </div>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            @click="
                                form.items.push({
                                    codigo: '',
                                    descripcion: '',
                                    unidad_medida: 'NIU',
                                    cantidad: 1,
                                })
                            "
                        >
                            <Plus class="size-4" /> Bien libre
                        </Button>
                    </div>

                    <div
                        v-for="(item, indice) in form.items"
                        :key="indice"
                        class="grid grid-cols-12 items-center gap-1.5"
                    >
                        <Input
                            v-model="item.cantidad"
                            type="number"
                            min="0"
                            step="any"
                            class="col-span-3 h-8 text-right font-mono sm:col-span-2"
                            :aria-label="`Cantidad del bien ${indice + 1}`"
                        />
                        <select
                            v-model="item.unidad_medida"
                            class="col-span-3 h-8 rounded-xs border border-input bg-background px-1 text-xs sm:col-span-2"
                            :aria-label="`Unidad del bien ${indice + 1}`"
                        >
                            <option
                                v-for="unidad in unidades"
                                :key="unidad"
                                :value="unidad"
                            >
                                {{ unidad }}
                            </option>
                        </select>
                        <Input
                            v-model="item.descripcion"
                            maxlength="250"
                            placeholder="Descripción"
                            class="col-span-5 h-8 sm:col-span-7"
                            :aria-label="`Descripción del bien ${indice + 1}`"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="col-span-1"
                            :aria-label="`Quitar el bien ${indice + 1}`"
                            @click="form.items.splice(indice, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <p
                        v-if="!form.items.length"
                        class="py-4 text-center text-xs text-muted-foreground"
                    >
                        Agrega los bienes que se trasladan.
                    </p>
                    <ul
                        v-if="erroresDeItems.length"
                        class="text-xs text-destructive"
                    >
                        <li v-for="mensaje in erroresDeItems" :key="mensaje">
                            {{ mensaje }}
                        </li>
                    </ul>
                </div>

                <div class="space-y-1">
                    <Label class="text-xs">Observaciones</Label>
                    <Input
                        v-model="form.observaciones"
                        maxlength="250"
                        class="h-8"
                    />
                </div>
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
                    {{ form.processing ? 'Enviando…' : 'Emitir guía' }}
                </Button>
            </section>
        </div>

        <Dialog v-model:open="resultadoAbierto">
            <DialogContent v-if="mostrada" class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Guía {{ mostrada.numero }}</DialogTitle>
                    <DialogDescription>
                        <span
                            class="font-semibold"
                            :class="estadosGuia[mostrada.estado].clase"
                            >{{ estadosGuia[mostrada.estado].texto }}</span
                        >
                        · {{ mostrada.destinatario }}
                    </DialogDescription>
                </DialogHeader>
                <p v-if="mostrada.mensaje" class="text-sm">
                    {{ mostrada.mensaje }}
                </p>
                <ul
                    v-if="mostrada.notas.length"
                    class="list-inside list-disc text-xs text-muted-foreground"
                >
                    <li v-for="nota in mostrada.notas" :key="nota">
                        {{ nota }}
                    </li>
                </ul>
                <div class="grid grid-cols-2 gap-2">
                    <Button as-child>
                        <a
                            :href="mostrada.pdf_url"
                            target="_blank"
                            rel="noopener"
                            >PDF</a
                        >
                    </Button>
                    <Button v-if="mostrada.xml_url" as-child variant="outline">
                        <a :href="mostrada.xml_url" download>XML</a>
                    </Button>
                    <Button v-if="mostrada.cdr_url" as-child variant="outline">
                        <a :href="mostrada.cdr_url" download>CDR</a>
                    </Button>
                    <Button
                        v-if="mostrada.reintentar_url"
                        type="button"
                        variant="outline"
                        :disabled="reintentando"
                        @click="reintentar(mostrada)"
                    >
                        <RefreshCw class="size-4" /> Consultar
                    </Button>
                </div>
                <Button
                    type="button"
                    variant="secondary"
                    @click="resultadoAbierto = false"
                    >Cerrar</Button
                >
            </DialogContent>
        </Dialog>
    </div>
</template>
