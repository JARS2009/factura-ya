<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ClipboardList,
    Loader2,
    Package,
    Plus,
    RefreshCw,
    Route,
    Search,
    Send,
    Trash2,
    Truck,
    UserRound,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ClienteComprobante from '@/components/facturacion/ClienteComprobante.vue';
import PuntoTraslado from '@/components/facturacion/PuntoTraslado.vue';
import SeccionFormulario from '@/components/facturacion/SeccionFormulario.vue';
import InputError from '@/components/InputError.vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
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
import type {
    ConsultaContribuyente,
    ConsultaEstablecimientos,
    ConsultaLicencia,
    ConsultaVehiculo,
    Establecimiento,
    GuiaResumen,
} from '@/types/models/guia';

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
        ruc: string;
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

// Con RUC la llegada se elige entre sus establecimientos.
watch(
    () => form.destinatario.direccion,
    (direccion) => {
        if (
            form.destinatario.tipo_documento !== '6' &&
            direccion &&
            !form.llegada.direccion
        ) {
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
    avisos.bienes = datos.items.length
        ? ''
        : 'Ese documento solo tiene servicios: no hay bienes que trasladar.';

    if (datos.destinatario.tipo_documento !== '0') {
        form.destinatario = {
            ...datos.destinatario,
            direccion: datos.destinatario.direccion ?? '',
        };

        if (
            datos.destinatario.tipo_documento === '6' &&
            !destinatarioPropio.value
        ) {
            await cargarDirecciones('llegada');
        }
    }
}

function quitarDocumento(): void {
    form.comprobante_id = null;
    referencia.value = null;
}

// ── Consultas de ayuda (ApiPeru) ────────────────────────────────────────────
type Extremo = 'partida' | 'llegada';

const consultando = ref(false);
const avisos = reactive({
    partida: '',
    llegada: '',
    tercero: '',
    transportista: '',
    vehiculo: '',
    conductor: '',
    bienes: '',
});

async function consultar(
    area: keyof typeof avisos,
    accion: () => Promise<string>,
): Promise<void> {
    if (consultando.value) {
        return;
    }

    consultando.value = true;
    avisos[area] = '';

    try {
        avisos[area] = await accion();
    } catch {
        avisos[area] = 'No se pudo consultar. Completa los datos a mano.';
    } finally {
        consultando.value = false;
    }
}

const esRuc = (numero: string) => /^\d{11}$/.test(numero);
const sinSignos = (texto: string) =>
    texto.replace(/[^A-Za-z0-9]/g, '').toUpperCase();

// ── Establecimientos de partida y llegada ───────────────────────────────────
const establecimientos = reactive({
    partida: { ruc: '', lista: [] as Establecimiento[] },
    llegada: { ruc: '', lista: [] as Establecimiento[] },
});

const rucDestino = computed(() => {
    if (destinatarioPropio.value) {
        return props.emision.ruc;
    }

    return form.destinatario.tipo_documento === '6'
        ? form.destinatario.numero_documento.trim()
        : '';
});
// En una compra o un recojo se parte del local del proveedor.
const rucOrigen = computed(() =>
    ['02', '07'].includes(form.motivo_traslado) &&
    esRuc(form.tercero.numero_documento)
        ? form.tercero.numero_documento
        : props.emision.ruc,
);

const rucDe = (extremo: Extremo) =>
    extremo === 'llegada' ? rucDestino.value : rucOrigen.value;
const direccionesDe = (extremo: Extremo) =>
    establecimientos[extremo].ruc === rucDe(extremo)
        ? establecimientos[extremo].lista
        : [];

async function traerDirecciones(
    extremo: Extremo,
): Promise<ConsultaEstablecimientos> {
    const ruc = rucDe(extremo);
    const datos = await consultarJson<ConsultaEstablecimientos>(
        `/facturacion/consultas/establecimientos/${ruc}`,
    );

    // El RUC pudo cambiar mientras respondía la consulta.
    if (ruc !== rucDe(extremo)) {
        return datos;
    }

    establecimientos[extremo] = { ruc, lista: datos.direcciones };

    if (datos.direcciones.length === 1) {
        const [unica] = datos.direcciones;
        form[extremo] = {
            ubigeo: unica.ubigeo,
            direccion: unica.direccion,
            cod_local: unica.codigo,
        };
    } else if (
        !datos.direcciones.length &&
        extremo === 'llegada' &&
        !form.llegada.direccion
    ) {
        form.llegada.direccion = form.destinatario.direccion.slice(0, 150);
    }

    return datos;
}

const cargarDirecciones = (extremo: Extremo) =>
    consultar(extremo, async () => {
        const datos = await traerDirecciones(extremo);

        return datos.error ?? datos.aviso ?? '';
    });

async function consultarDestinatario() {
    avisos.llegada = '';
    const datos = await traerDirecciones('llegada');

    return {
        nombre: datos.razon_social,
        direccion: datos.direcciones[0]?.direccion ?? '',
        aviso: datos.error ?? datos.aviso ?? '',
    };
}

// Las direcciones de otro RUC no sirven.
watch(rucDestino, (ruc) => {
    if (establecimientos.llegada.ruc && establecimientos.llegada.ruc !== ruc) {
        establecimientos.llegada = { ruc: '', lista: [] };
        form.llegada = puntoInicial(false);
        avisos.llegada = '';
    }
});

// ── Proveedor, transportista, vehículo y conductor ──────────────────────────
async function nombrePorDni(dni: string) {
    return consultarJson<{
        nombre_completo: string | null;
        nombres: string | null;
        apellido_paterno: string | null;
        apellido_materno: string | null;
        error: string | null;
    }>(`/api/dni/${dni}`);
}

const buscarTercero = () =>
    consultar('tercero', async () => {
        const numero = form.tercero.numero_documento.trim();

        if (/^\d{8}$/.test(numero)) {
            const datos = await nombrePorDni(numero);
            form.tercero.nombre = datos.nombre_completo ?? form.tercero.nombre;

            return datos.error ?? '';
        }

        if (!esRuc(numero)) {
            return 'Escribe un DNI de 8 dígitos o un RUC de 11.';
        }

        const datos = await consultarJson<ConsultaContribuyente>(
            `/facturacion/consultas/contribuyente/${numero}`,
        );
        form.tercero.nombre = datos.razon_social ?? form.tercero.nombre;

        return datos.error ?? datos.aviso ?? '';
    });

const buscarTransportista = () =>
    consultar('transportista', async () => {
        const numero = form.transportista.numero_documento.trim();

        if (!esRuc(numero)) {
            return 'Escribe el RUC de 11 dígitos.';
        }

        const datos = await consultarJson<ConsultaContribuyente>(
            `/facturacion/consultas/contribuyente/${numero}`,
        );
        form.transportista.nombre = datos.razon_social ?? '';

        return datos.error ?? datos.aviso ?? '';
    });

const vehiculo = ref<ConsultaVehiculo | null>(null);
watch(
    () => form.vehiculo_placa,
    () => (vehiculo.value = null),
);

const buscarPlaca = () =>
    consultar('vehiculo', async () => {
        const placa = sinSignos(form.vehiculo_placa);
        form.vehiculo_placa = placa;

        if (!/^[A-Z0-9]{6,7}$/.test(placa)) {
            return 'La placa tiene 6 o 7 letras y números.';
        }

        const datos = await consultarJson<ConsultaVehiculo>(
            `/facturacion/consultas/placa/${placa}`,
        );
        vehiculo.value = datos.error ? null : datos;

        return datos.error ?? '';
    });

const buscarLicencia = () =>
    consultar('conductor', async () => {
        const licencia = sinSignos(form.conductor.licencia);
        form.conductor.licencia = licencia;

        if (!/^[A-Z0-9]{9,10}$/.test(licencia)) {
            return 'La licencia tiene 9 o 10 letras y números.';
        }

        const datos = await consultarJson<ConsultaLicencia>(
            `/facturacion/consultas/licencia/${licencia}`,
        );

        if (!datos.error) {
            form.conductor.tipo_documento =
                datos.tipo_documento ?? form.conductor.tipo_documento;
            form.conductor.numero_documento =
                datos.numero_documento ?? form.conductor.numero_documento;
            form.conductor.nombres = datos.nombres ?? form.conductor.nombres;
            form.conductor.apellidos =
                datos.apellidos ?? form.conductor.apellidos;
        }

        return datos.error ?? '';
    });

const buscarConductor = () =>
    consultar('conductor', async () => {
        const dni = form.conductor.numero_documento.trim();

        if (!/^\d{8}$/.test(dni)) {
            return 'El DNI tiene 8 dígitos.';
        }

        const datos = await nombrePorDni(dni);
        form.conductor.nombres = datos.nombres ?? form.conductor.nombres;
        form.conductor.apellidos =
            [datos.apellido_paterno, datos.apellido_materno]
                .filter(Boolean)
                .join(' ') || form.conductor.apellidos;

        return datos.error ?? '';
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
            <!-- Qué se traslada, a quién y por dónde -->
            <div class="space-y-3">
                <SeccionFormulario
                    titulo="Datos del traslado"
                    :icono="ClipboardList"
                >
                    <div class="space-y-1">
                        <Label class="text-xs"
                            >Cargar desde una boleta o factura (opcional)</Label
                        >
                        <div
                            v-if="referencia"
                            class="flex items-center justify-between rounded-xs border border-primary/30 bg-primary/5 px-3 py-1 text-sm font-semibold"
                        >
                            {{ referencia }}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="quitarDocumento"
                            >
                                <X class="size-4" /> Quitar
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
                                    @mousedown.prevent="
                                        usarDocumento(documento.id)
                                    "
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
                        <div class="col-span-2 space-y-1">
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
                        <div
                            v-if="form.motivo_traslado === '13'"
                            class="col-span-2 space-y-1 sm:col-span-4"
                        >
                            <Label class="text-xs">Describe el motivo *</Label>
                            <Input
                                v-model="form.descripcion_motivo"
                                maxlength="100"
                                class="h-8"
                            />
                            <InputError :message="errores.descripcion_motivo" />
                        </div>
                        <div class="col-span-2 space-y-1">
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
                </SeccionFormulario>

                <SeccionFormulario titulo="Destinatario" :icono="UserRound">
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
                        :buscar-ruc="consultarDestinatario"
                        sin-direccion
                        etiqueta-documento="Documento del destinatario"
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
                        class="grid gap-2 border-t border-border/60 pt-3 sm:grid-cols-12"
                    >
                        <div class="space-y-1 sm:col-span-4">
                            <Label class="text-xs"
                                >RUC o DNI del
                                {{ etiquetaTercero.toLowerCase() }}</Label
                            >
                            <div class="flex gap-1.5">
                                <Input
                                    v-model="form.tercero.numero_documento"
                                    maxlength="11"
                                    class="h-8 font-mono"
                                    @keydown.enter.prevent="buscarTercero"
                                    @input="
                                        form.tercero.tipo_documento =
                                            form.tercero.numero_documento
                                                .length === 8
                                                ? '1'
                                                : '6'
                                    "
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    :disabled="consultando"
                                    :aria-label="`Consultar el documento del ${etiquetaTercero.toLowerCase()}`"
                                    @click="buscarTercero"
                                >
                                    <Search class="size-4" />
                                </Button>
                            </div>
                        </div>
                        <div class="space-y-1 sm:col-span-8">
                            <Label class="text-xs">{{ etiquetaTercero }}</Label>
                            <Input
                                v-model="form.tercero.nombre"
                                maxlength="200"
                                class="h-8"
                            />
                        </div>
                        <p
                            v-if="avisos.tercero"
                            class="text-xs text-amber-700 sm:col-span-12 dark:text-amber-300"
                        >
                            {{ avisos.tercero }}
                        </p>
                        <InputError
                            class="sm:col-span-12"
                            :message="
                                errores.tercero ??
                                errores['tercero.numero_documento'] ??
                                errores['tercero.nombre']
                            "
                        />
                    </div>
                </SeccionFormulario>

                <SeccionFormulario titulo="Ruta" :icono="Route">
                    <PuntoTraslado
                        v-model="form.partida"
                        extremo="partida"
                        :establecimientos="direccionesDe('partida')"
                        :puede-consultar="esRuc(rucDe('partida'))"
                        :consultando="consultando"
                        :pide-codigo="form.motivo_traslado === '04'"
                        :aviso="avisos.partida"
                        :error="
                            errores['partida.ubigeo'] ??
                            errores['partida.direccion'] ??
                            errores['partida.cod_local']
                        "
                        @consultar="cargarDirecciones('partida')"
                    />
                    <PuntoTraslado
                        v-model="form.llegada"
                        extremo="llegada"
                        :establecimientos="direccionesDe('llegada')"
                        :puede-consultar="esRuc(rucDe('llegada'))"
                        :consultando="consultando"
                        :pide-codigo="form.motivo_traslado === '04'"
                        :aviso="avisos.llegada"
                        :error="
                            errores['llegada.ubigeo'] ??
                            errores['llegada.direccion'] ??
                            errores['llegada.cod_local']
                        "
                        @consultar="cargarDirecciones('llegada')"
                    />
                </SeccionFormulario>
            </div>

            <!-- Cómo viaja y qué lleva -->
            <div class="space-y-3">
                <SeccionFormulario titulo="Transporte" :icono="Truck">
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
                            {{ modalidad.texto }}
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
                                    v-model="
                                        form.transportista.numero_documento
                                    "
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
                            <Label class="text-xs"
                                >Entrega al transportista</Label
                            >
                            <Input
                                v-model="form.fecha_entrega"
                                type="date"
                                :min="emision.hoy"
                                class="h-8"
                            />
                        </div>
                        <p
                            v-if="avisos.transportista"
                            class="text-xs text-amber-700 sm:col-span-2 dark:text-amber-300"
                        >
                            {{ avisos.transportista }}
                        </p>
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

                    <template v-else>
                        <label
                            class="flex cursor-pointer items-center gap-2 text-sm"
                        >
                            <input
                                v-model="form.vehiculo_m1l"
                                type="checkbox"
                                class="size-4 accent-primary"
                            />
                            Vehículo M1 o L (auto o moto): sin placa ni
                            conductor
                        </label>

                        <template v-if="!form.vehiculo_m1l">
                            <div
                                class="space-y-2 border-t border-border/60 pt-3"
                            >
                                <p
                                    class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                                >
                                    Vehículo
                                </p>
                                <div
                                    class="grid items-end gap-2 sm:grid-cols-2"
                                >
                                    <div class="space-y-1">
                                        <Label class="text-xs">Placa</Label>
                                        <div class="flex gap-1.5">
                                            <Input
                                                v-model="form.vehiculo_placa"
                                                maxlength="10"
                                                class="h-8 font-mono uppercase"
                                                @keydown.enter.prevent="
                                                    buscarPlaca
                                                "
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                :disabled="consultando"
                                                aria-label="Consultar la placa"
                                                @click="buscarPlaca"
                                            >
                                                <Search class="size-4" />
                                            </Button>
                                        </div>
                                    </div>
                                    <div
                                        v-if="vehiculo"
                                        class="flex min-h-8 flex-wrap items-center gap-2 text-xs"
                                    >
                                        <span class="font-semibold">{{
                                            vehiculo.descripcion
                                        }}</span>
                                        <Badge
                                            v-if="vehiculo.categoria"
                                            variant="outline"
                                            >Categoría
                                            {{ vehiculo.categoria }}</Badge
                                        >
                                    </div>
                                </div>
                                <Button
                                    v-if="vehiculo?.liviano"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="form.vehiculo_m1l = true"
                                >
                                    Es M1 o L: omitir placa y conductor
                                </Button>
                                <p
                                    v-if="avisos.vehiculo"
                                    class="text-xs text-amber-700 dark:text-amber-300"
                                >
                                    {{ avisos.vehiculo }}
                                </p>
                                <InputError :message="errores.vehiculo_placa" />
                            </div>

                            <div
                                class="space-y-2 border-t border-border/60 pt-3"
                            >
                                <p
                                    class="text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                                >
                                    Conductor
                                </p>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div class="space-y-1">
                                        <Label class="text-xs"
                                            >Licencia de conducir</Label
                                        >
                                        <div class="flex gap-1.5">
                                            <Input
                                                v-model="
                                                    form.conductor.licencia
                                                "
                                                maxlength="12"
                                                class="h-8 font-mono uppercase"
                                                @keydown.enter.prevent="
                                                    buscarLicencia
                                                "
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                :disabled="consultando"
                                                aria-label="Consultar la licencia de conducir"
                                                @click="buscarLicencia"
                                            >
                                                <Search class="size-4" />
                                            </Button>
                                        </div>
                                    </div>
                                    <div class="space-y-1">
                                        <Label class="text-xs">Documento</Label>
                                        <div class="flex gap-1.5">
                                            <select
                                                v-model="
                                                    form.conductor
                                                        .tipo_documento
                                                "
                                                class="h-8 shrink-0 rounded-xs border border-input bg-background px-2 text-xs"
                                                aria-label="Tipo de documento del conductor"
                                            >
                                                <option value="1">DNI</option>
                                                <option value="4">
                                                    Carné ext.
                                                </option>
                                                <option value="7">
                                                    Pasaporte
                                                </option>
                                            </select>
                                            <Input
                                                v-model="
                                                    form.conductor
                                                        .numero_documento
                                                "
                                                maxlength="15"
                                                class="h-8 font-mono"
                                                aria-label="Número de documento del conductor"
                                                @keydown.enter.prevent="
                                                    buscarConductor
                                                "
                                            />
                                            <Button
                                                v-if="
                                                    form.conductor
                                                        .tipo_documento === '1'
                                                "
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
                                </div>
                                <p
                                    v-if="avisos.conductor"
                                    class="text-xs text-amber-700 dark:text-amber-300"
                                >
                                    {{ avisos.conductor }}
                                </p>
                                <InputError
                                    :message="
                                        errores.conductor ??
                                        errores['conductor.numero_documento'] ??
                                        errores['conductor.nombres'] ??
                                        errores['conductor.apellidos'] ??
                                        errores['conductor.licencia']
                                    "
                                />
                            </div>
                        </template>
                    </template>
                </SeccionFormulario>

                <SeccionFormulario titulo="Bienes a trasladar" :icono="Package">
                    <div class="flex flex-wrap gap-2">
                        <div class="relative min-w-52 flex-1">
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
                        class="overflow-x-auto rounded-xs border border-border/80"
                    >
                        <table class="w-full text-left text-sm">
                            <thead
                                class="bg-muted/40 text-xs text-muted-foreground"
                            >
                                <tr>
                                    <th class="w-24 px-2 py-2">Cantidad</th>
                                    <th class="w-24 px-2 py-2">Unidad</th>
                                    <th class="px-2 py-2">Descripción</th>
                                    <th class="px-2 py-2 text-right">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr
                                    v-for="(item, indice) in form.items"
                                    :key="indice"
                                >
                                    <td class="px-2 py-1.5">
                                        <Input
                                            v-model="item.cantidad"
                                            type="number"
                                            min="0"
                                            step="any"
                                            class="h-8 text-right font-mono"
                                            :aria-label="`Cantidad del bien ${indice + 1}`"
                                        />
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <select
                                            v-model="item.unidad_medida"
                                            class="h-8 w-full rounded-xs border border-input bg-background px-1 text-xs"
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
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <Input
                                            v-model="item.descripcion"
                                            maxlength="250"
                                            placeholder="Descripción"
                                            class="h-8 min-w-40"
                                            :aria-label="`Descripción del bien ${indice + 1}`"
                                        />
                                    </td>
                                    <td class="px-2 py-1.5 text-right">
                                        <MenuAcciones
                                            :nombre="
                                                item.descripcion ||
                                                `Bien ${indice + 1}`
                                            "
                                        >
                                            <DropdownMenuItem
                                                variant="destructive"
                                                @select="
                                                    form.items.splice(indice, 1)
                                                "
                                            >
                                                <Trash2 class="size-4" /> Quitar
                                            </DropdownMenuItem>
                                        </MenuAcciones>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p
                            v-if="!form.items.length"
                            class="py-6 text-center text-xs text-muted-foreground"
                        >
                            Agrega los bienes que se trasladan.
                        </p>
                    </div>
                    <p
                        v-if="avisos.bienes"
                        class="text-xs text-amber-700 dark:text-amber-300"
                    >
                        {{ avisos.bienes }}
                    </p>
                    <ul
                        v-if="erroresDeItems.length"
                        class="text-xs text-destructive"
                    >
                        <li v-for="mensaje in erroresDeItems" :key="mensaje">
                            {{ mensaje }}
                        </li>
                    </ul>

                    <div class="space-y-1">
                        <Label class="text-xs">Observaciones</Label>
                        <Input
                            v-model="form.observaciones"
                            maxlength="250"
                            class="h-8"
                        />
                    </div>
                </SeccionFormulario>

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
            </div>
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
