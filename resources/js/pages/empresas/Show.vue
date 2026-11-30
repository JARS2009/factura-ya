<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    Check,
    FileCheck,
    FileText,
    Hash,
    KeyRound,
    Loader2,
    MapPin,
    Pencil,
    Phone,
    Printer,
    Plus,
    RefreshCw,
    Search,
    Shield,
    Star,
    Store,
    Trash2,
    Upload,
    CheckCircle2,
    AlertCircle,
    Truck,
    Calculator,
    ReceiptText,
    Sparkles,
    Lock,
    MessageCircle,
    ShieldAlert,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { SearchSelect } from '@/components/ui/select';
import type { Empresa } from '@/types/models/empresa';
import type { Serie } from '@/types/models/serie';
import type { Sucursal } from '@/types/models/sucursal';

const props = defineProps<{
    empresa: Empresa;
    sucursales: Sucursal[];
    /** Pestaña con la que abre la ficha (cada una tiene su propia URL) */
    tab?: 'configuracion' | 'sucursales';
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: '/dashboard' },
            { title: 'Empresas', href: '/empresas' },
            { title: 'Detalles de Empresa', href: '#' },
        ],
    },
});

// Pestaña activa. Vive en la URL (/empresas/1 y /empresas/1/sucursales): al recargar o compartir el enlace se conserva.
type TabEmpresa = 'configuracion' | 'sucursales';
const activeTab = ref<TabEmpresa>(props.tab ?? 'configuracion');

function cambiarTab(tab: TabEmpresa) {
    if (activeTab.value === tab) return;
    activeTab.value = tab;

    // Cambio de URL sin pedir nada al servidor: no se pierde lo que se está editando
    router.replace({
        url:
            tab === 'sucursales'
                ? `/empresas/${props.empresa.id}/sucursales`
                : `/empresas/${props.empresa.id}`,
        props: (actuales) => ({ ...actuales, tab }),
        preserveScroll: true,
        preserveState: true,
    });
}

// Botón atrás/adelante del navegador
watch(
    () => props.tab,
    (tab) => {
        activeTab.value = tab ?? 'configuracion';
    },
);

// ── Logo de la empresa ──────────────────────────────────────────────────────
const logoInput = ref<HTMLInputElement | null>(null);
const subiendoLogo = ref(false);

function seleccionarLogo(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    if (!file.type.startsWith('image/')) {
        toast.error('El archivo debe ser una imagen (PNG, JPG o WEBP).');

        return;
    }

    if (file.size > 2 * 1024 * 1024) {
        toast.error('El logo no debe superar los 2 MB.');

        return;
    }

    router.post(
        `/empresas/${props.empresa.id}/update-logo`,
        { logo: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => {
                subiendoLogo.value = true;
            },
            onSuccess: () => toast.success('Logo actualizado correctamente.'),
            onError: (errors) =>
                toast.error(
                    String(
                        Object.values(errors)[0] ?? 'No se pudo subir el logo.',
                    ),
                ),
            onFinish: () => {
                subiendoLogo.value = false;
            },
        },
    );
}

// ── PESTAÑA 1: FORMULARIO CONFIGURACIÓN DE EMPRESA Y SUNAT ──────────────────
const archivoCertificadoNombre = ref('');

const formConfig = useForm({
    // Datos Empresa
    nombre: props.empresa.nombre,
    razon_social: props.empresa.razon_social || '',
    ruc: props.empresa.ruc,
    direccion: props.empresa.direccion || '',
    telefono: props.empresa.telefono || '',
    email: props.empresa.email || '',
    is_active: props.empresa.is_active,

    // Configuración SUNAT
    sol_usuario: props.empresa.configuracion?.sol_usuario || '',
    sol_clave: '',
    client_id: props.empresa.configuracion?.client_id || '',
    client_secret: '',
    client_id_gre: props.empresa.configuracion?.client_id_gre || '',
    client_secret_gre: props.empresa.configuracion?.client_secret_gre || '',
    certificado: null as File | null,
    certificado_password: '',
    tipo_envio: props.empresa.configuracion?.tipo_envio || 'beta',
    fe_activo: props.empresa.configuracion
        ? props.empresa.configuracion.fe_activo
        : true,
    guia_activo: props.empresa.configuracion
        ? props.empresa.configuracion.guia_activo
        : false,
    igv: props.empresa.configuracion?.igv || '18.00',
    tipo_documento_emisor:
        props.empresa.configuracion?.tipo_documento_emisor || '6',
});

// ── Consulta Online RUC (SUNAT) en Configuración de Empresa ─────────────────
const consultandoRuc = ref(false);
const errorRuc = ref('');
const sunatData = ref<{
    razon_social?: string | null;
    direccion?: string | null;
    estado?: string | null;
    condicion?: string | null;
    ubigeo?: string | null;
} | null>(null);
let rucTimeout: ReturnType<typeof setTimeout>;

async function consultarRucOnline(rucParam?: string) {
    const cleanVal = (rucParam || formConfig.ruc || '').trim();

    if (cleanVal.length !== 11 || !/^\d+$/.test(cleanVal)) {
        if (cleanVal.length > 0 && cleanVal.length !== 11) {
            errorRuc.value = 'El RUC debe tener 11 dígitos numéricos.';
        }

        return;
    }

    consultandoRuc.value = true;
    errorRuc.value = '';

    try {
        const resp = await fetch(`/api/ruc/${cleanVal}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await resp.json();

        if (!data.success && data.error) {
            errorRuc.value =
                data.error || 'No se encontraron datos para el RUC.';
            sunatData.value = null;

            return;
        }

        sunatData.value = {
            razon_social: data.razon_social,
            direccion: data.direccion,
            estado: data.estado,
            condicion: data.condicion,
            ubigeo: data.ubigeo,
        };

        if (data.razon_social) {
            formConfig.razon_social = data.razon_social;

            if (
                !formConfig.nombre ||
                formConfig.nombre.trim() === '' ||
                formConfig.nombre === props.empresa.razon_social
            ) {
                formConfig.nombre = data.razon_social;
            }
        }

        if (data.direccion) {
            formConfig.direccion = data.direccion;
        }
    } catch {
        errorRuc.value = 'Error de conexión al consultar el RUC en SUNAT.';
    } finally {
        consultandoRuc.value = false;
    }
}

watch(
    () => formConfig.ruc,
    (val) => {
        clearTimeout(rucTimeout);
        errorRuc.value = '';
        const cleanVal = (val || '').trim();

        if (cleanVal.length === 11 && /^\d+$/.test(cleanVal)) {
            rucTimeout = setTimeout(() => {
                consultarRucOnline(cleanVal);
            }, 350);
        }
    },
);

function onFileChange(event: Event) {
    const target = event.target as HTMLInputElement;

    if (target.files && target.files[0]) {
        formConfig.certificado = target.files[0];
        archivoCertificadoNombre.value = target.files[0].name;
    }
}

function guardarConfiguracionCompleta() {
    formConfig.post(`/empresas/${props.empresa.id}/configuracion`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            // Limpiar contraseñas de memoria tras guardar exitosamente
            formConfig.sol_clave = '';
            formConfig.client_secret = '';
            formConfig.client_secret_gre = '';
            formConfig.certificado_password = '';
            formConfig.certificado = null;
            archivoCertificadoNombre.value = '';
        },
    });
}

// Mantener el formulario sincronizado con los datos de la empresa cuando Inertia refresca los props
watch(
    () => props.empresa,
    (newEmpresa) => {
        if (!newEmpresa) {
            return;
        }

        formConfig.nombre = newEmpresa.nombre;
        formConfig.razon_social = newEmpresa.razon_social || '';
        formConfig.ruc = newEmpresa.ruc;
        formConfig.direccion = newEmpresa.direccion || '';
        formConfig.telefono = newEmpresa.telefono || '';
        formConfig.email = newEmpresa.email || '';
        formConfig.is_active = newEmpresa.is_active;

        if (newEmpresa.configuracion) {
            formConfig.sol_usuario = newEmpresa.configuracion.sol_usuario || '';
            formConfig.client_id = newEmpresa.configuracion.client_id || '';
            formConfig.client_id_gre =
                newEmpresa.configuracion.client_id_gre || '';
            formConfig.tipo_envio =
                newEmpresa.configuracion.tipo_envio || 'beta';
            formConfig.fe_activo = newEmpresa.configuracion.fe_activo ?? true;
            formConfig.guia_activo =
                newEmpresa.configuracion.guia_activo ?? false;
            formConfig.igv = newEmpresa.configuracion.igv || '18.00';
            formConfig.tipo_documento_emisor =
                newEmpresa.configuracion.tipo_documento_emisor || '6';
        }
    },
    { deep: true },
);

// ── PESTAÑA 2: GESTIÓN DE SUCURSALES ─────────────────────────────────────────
const searchSucursal = ref('');
// Siempre las de la página: al guardar, el servidor devuelve la lista nueva y se refleja sola
const sucursalesList = computed<Sucursal[]>(() => props.sucursales);

const filteredSucursales = computed(() => {
    if (!searchSucursal.value.trim()) {
        return sucursalesList.value;
    }

    const q = searchSucursal.value.toLowerCase().trim();

    return sucursalesList.value.filter(
        (s) =>
            s.nombre.toLowerCase().includes(q) ||
            (s.codigo && s.codigo.toLowerCase().includes(q)) ||
            (s.direccion && s.direccion.toLowerCase().includes(q)),
    );
});

// Modal Crear / Editar Sucursal
const modalSucursalOpen = ref(false);
const editandoSucursal = ref<Sucursal | null>(null);
const sucursalInactivaDetectada = ref<{
    id: number;
    empresa_id: number;
    codigo: string;
    nombre: string;
    direccion?: string | null;
    telefono?: string | null;
    email?: string | null;
    es_principal: boolean;
    is_active: boolean;
    is_deleted: boolean;
    estado: string;
} | null>(null);
const consultandoSucursal = ref(false);
let sucursalTimeout: ReturnType<typeof setTimeout>;

const formSucursal = useForm({
    empresa_id: props.empresa.id,
    codigo: '',
    nombre: '',
    direccion: '',
    // Ubicación del emisor que viaja a SUNAT en cada comprobante (por sucursal)
    ubigeo: '',
    departamento: '',
    provincia: '',
    distrito: '',
    urbanizacion: '',
    cod_local: '0000',
    telefono: '',
    email: '',
    es_principal: false,
    is_active: true,
});

const formRestaurarSucursal = useForm({
    id: null as number | null,
    empresa_id: props.empresa.id,
    codigo: '',
    nombre: '',
    direccion: '',
    telefono: '',
    email: '',
    es_principal: false,
});

async function verificarCodigoSucursal() {
    if (!formSucursal.codigo || editandoSucursal.value) {
        sucursalInactivaDetectada.value = null;

        return;
    }

    const cleanCode = formSucursal.codigo.trim();

    if (!cleanCode) {
        return;
    }

    consultandoSucursal.value = true;

    try {
        const res = await fetch(
            `/api/sucursales/verificar?empresa_id=${props.empresa.id}&codigo=${encodeURIComponent(cleanCode)}`,
        );
        const data = await res.json();

        if (data.existe && data.sucursal) {
            if (data.sucursal.is_deleted || !data.sucursal.is_active) {
                sucursalInactivaDetectada.value = data.sucursal;

                if (!formSucursal.nombre && data.sucursal.nombre) {
                    formSucursal.nombre = data.sucursal.nombre;
                }

                if (!formSucursal.direccion && data.sucursal.direccion) {
                    formSucursal.direccion = data.sucursal.direccion;
                }
            } else {
                sucursalInactivaDetectada.value = null;
            }
        } else {
            sucursalInactivaDetectada.value = null;
        }
    } catch {
        sucursalInactivaDetectada.value = null;
    } finally {
        consultandoSucursal.value = false;
    }
}

watch(
    () => formSucursal.codigo,
    () => {
        clearTimeout(sucursalTimeout);
        sucursalInactivaDetectada.value = null;
        sucursalTimeout = setTimeout(verificarCodigoSucursal, 300);
    },
);

function openCreateSucursal() {
    editandoSucursal.value = null;
    sucursalInactivaDetectada.value = null;
    formSucursal.reset();
    formSucursal.clearErrors();
    formSucursal.empresa_id = props.empresa.id;
    formSucursal.es_principal = sucursalesList.value.length === 0;
    formSucursal.is_active = true;
    modalSucursalOpen.value = true;
}

function openEditSucursal(sucursal: Sucursal) {
    editandoSucursal.value = sucursal;
    sucursalInactivaDetectada.value = null;
    formSucursal.clearErrors();
    formSucursal.empresa_id = sucursal.empresa_id ?? props.empresa.id;
    formSucursal.codigo = sucursal.codigo || '';
    formSucursal.nombre = sucursal.nombre;
    formSucursal.direccion = sucursal.direccion || '';
    formSucursal.ubigeo = sucursal.ubigeo || '';
    formSucursal.departamento = sucursal.departamento || '';
    formSucursal.provincia = sucursal.provincia || '';
    formSucursal.distrito = sucursal.distrito || '';
    formSucursal.urbanizacion = sucursal.urbanizacion || '';
    formSucursal.cod_local = sucursal.cod_local || '0000';
    formSucursal.telefono = sucursal.telefono || '';
    formSucursal.email = sucursal.email || '';
    formSucursal.es_principal = sucursal.es_principal;
    formSucursal.is_active = sucursal.is_active;
    modalSucursalOpen.value = true;
}

// ── Ubicación SUNAT de la sede ───────────────────────────────────────────────
const consultandoUbicacion = ref(false);
const errorUbicacion = ref('');

/** Trae ubigeo, departamento, provincia, distrito y dirección del domicilio fiscal registrado en SUNAT para el RUC de la empresa. */
async function autocompletarDesdeSunat() {
    const ruc = (props.empresa.ruc || '').trim();
    if (ruc.length !== 11) {
        errorUbicacion.value =
            'La empresa no tiene un RUC válido de 11 dígitos.';

        return;
    }

    consultandoUbicacion.value = true;
    errorUbicacion.value = '';

    try {
        const resp = await fetch(`/api/ruc/${ruc}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await resp.json();

        if (!data.success && data.error) {
            errorUbicacion.value = data.error;

            return;
        }

        formSucursal.ubigeo = data.ubigeo || formSucursal.ubigeo;
        formSucursal.departamento =
            data.departamento || formSucursal.departamento;
        formSucursal.provincia = data.provincia || formSucursal.provincia;
        formSucursal.distrito = data.distrito || formSucursal.distrito;
        if (!formSucursal.direccion && data.direccion)
            formSucursal.direccion = data.direccion;
        // El domicilio fiscal siempre es el establecimiento 0000
        formSucursal.cod_local = '0000';
    } catch {
        errorUbicacion.value =
            'No se pudo consultar SUNAT. Completa los datos manualmente.';
    } finally {
        consultandoUbicacion.value = false;
    }
}

/** La sede no tiene los datos que SUNAT recibe del emisor: los comprobantes saldrían con Lima por defecto. */
function sinUbicacionSunat(sucursal: Sucursal): boolean {
    return !/^\d{6}$/.test(String(sucursal.ubigeo ?? ''));
}

function restablecerSucursal() {
    if (!sucursalInactivaDetectada.value && !formSucursal.codigo) {
        return;
    }

    formRestaurarSucursal.id = sucursalInactivaDetectada.value?.id || null;
    formRestaurarSucursal.empresa_id = props.empresa.id;
    formRestaurarSucursal.codigo = formSucursal.codigo;
    formRestaurarSucursal.nombre = formSucursal.nombre;
    formRestaurarSucursal.direccion = formSucursal.direccion;
    formRestaurarSucursal.telefono = formSucursal.telefono;
    formRestaurarSucursal.email = formSucursal.email;
    formRestaurarSucursal.es_principal = formSucursal.es_principal;

    formRestaurarSucursal.post('/sucursales/restaurar', {
        preserveScroll: true,
        onSuccess: () => {
            modalSucursalOpen.value = false;
            sucursalInactivaDetectada.value = null;
            formSucursal.reset();
            recargarDatos();
        },
    });
}

function submitSucursal() {
    if (editandoSucursal.value) {
        formSucursal.put(`/sucursales/${editandoSucursal.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                modalSucursalOpen.value = false;
                recargarDatos();
            },
        });
    } else {
        formSucursal.post('/sucursales', {
            preserveScroll: true,
            onSuccess: () => {
                modalSucursalOpen.value = false;
                sucursalInactivaDetectada.value = null;
                recargarDatos();
            },
        });
    }
}

// Modal Eliminar Sucursal
const showDeleteSucursalDialog = ref(false);
const sucursalAEliminar = ref<Sucursal | null>(null);

function confirmDeleteSucursal(sucursal: Sucursal) {
    sucursalAEliminar.value = sucursal;
    showDeleteSucursalDialog.value = true;
}

function executeDeleteSucursal() {
    if (!sucursalAEliminar.value) {
        return;
    }

    router.delete(`/sucursales/${sucursalAEliminar.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteSucursalDialog.value = false;
            sucursalAEliminar.value = null;
            recargarDatos();
        },
    });
}

function recargarDatos() {
    router.reload({ only: ['sucursales', 'empresa'] });
}

// ── MODAL: GESTIÓN DE SERIES DE COMPROBANTES POR SUCURSAL ───────────────────
const modalSeriesOpen = ref(false);
const sucursalSeleccionadaParaSeries = ref<Sucursal | null>(null);
const seriesDeSucursal = ref<Serie[]>([]);
const cargandoSeries = ref(false);

const tiposDocumento = [
    { value: 'NOTA_VENTA', label: 'Nota de Venta', prefijo: 'NV' },
    { value: 'BOLETA', label: 'Boleta de Venta', prefijo: 'B' },
    { value: 'FACTURA', label: 'Factura Electrónica', prefijo: 'F' },
];

const modalFormSerieOpen = ref(false);
const editandoSerie = ref<Serie | null>(null);

const formSerie = useForm({
    id: null as number | null,
    tipo_documento: 'BOLETA',
    codigo_serie: '',
    numero_actual: 1,
    estado: 'activo',
    imprimir_automatico: true,
});

async function openSeriesModal(sucursal: Sucursal) {
    sucursalSeleccionadaParaSeries.value = sucursal;
    modalSeriesOpen.value = true;
    await fetchSeries(sucursal.id);
}

async function fetchSeries(sucursalId: number) {
    cargandoSeries.value = true;

    try {
        const res = await fetch(`/sucursales/${sucursalId}/series`);
        seriesDeSucursal.value = await res.json();
    } catch {
        seriesDeSucursal.value = [];
    } finally {
        cargandoSeries.value = false;
    }
}

function autoGenerarCodigoSerie() {
    const tipo = tiposDocumento.find(
        (t) => t.value === formSerie.tipo_documento,
    );

    if (!tipo) {
        return;
    }

    const existentes = seriesDeSucursal.value.filter(
        (s) => s.tipo_documento === formSerie.tipo_documento,
    );
    const nextNum = existentes.length + 1;
    const usarPadCorto = tipo.prefijo === 'NV';
    const pad = usarPadCorto
        ? String(nextNum).padStart(2, '0')
        : String(nextNum).padStart(3, '0');
    formSerie.codigo_serie = `${tipo.prefijo}${pad}`;
}

function openCreateSerie() {
    editandoSerie.value = null;
    formSerie.reset();
    formSerie.clearErrors();
    formSerie.tipo_documento = 'BOLETA';
    formSerie.numero_actual = 1;
    formSerie.estado = 'activo';
    formSerie.imprimir_automatico = true;
    autoGenerarCodigoSerie();
    modalFormSerieOpen.value = true;
}

function openEditSerie(serie: Serie) {
    editandoSerie.value = serie;
    formSerie.clearErrors();
    formSerie.id = serie.id;
    formSerie.tipo_documento = serie.tipo_documento;
    formSerie.codigo_serie = serie.codigo_serie;
    formSerie.numero_actual = serie.numero_actual;
    formSerie.estado = serie.estado;
    formSerie.imprimir_automatico = serie.imprimir_automatico ?? true;
    modalFormSerieOpen.value = true;
}

function submitSerie() {
    if (!sucursalSeleccionadaParaSeries.value) {
        return;
    }

    if (editandoSerie.value) {
        formSerie.put(
            `/sucursales/${sucursalSeleccionadaParaSeries.value.id}/series/${editandoSerie.value.id}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    modalFormSerieOpen.value = false;

                    if (sucursalSeleccionadaParaSeries.value) {
                        fetchSeries(sucursalSeleccionadaParaSeries.value.id);
                    }
                },
            },
        );
    } else {
        formSerie.post(
            `/sucursales/${sucursalSeleccionadaParaSeries.value.id}/series`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    modalFormSerieOpen.value = false;

                    if (sucursalSeleccionadaParaSeries.value) {
                        fetchSeries(sucursalSeleccionadaParaSeries.value.id);
                    }
                },
            },
        );
    }
}

function toggleEstadoSerie(serie: Serie) {
    if (!sucursalSeleccionadaParaSeries.value) {
        return;
    }

    router.post(
        `/sucursales/${sucursalSeleccionadaParaSeries.value.id}/series/${serie.id}/toggle-estado`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                if (sucursalSeleccionadaParaSeries.value) {
                    fetchSeries(sucursalSeleccionadaParaSeries.value.id);
                }
            },
        },
    );
}

function deleteSerie(serie: Serie) {
    if (!sucursalSeleccionadaParaSeries.value) {
        return;
    }

    router.delete(
        `/sucursales/${sucursalSeleccionadaParaSeries.value.id}/series/${serie.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                if (sucursalSeleccionadaParaSeries.value) {
                    fetchSeries(sucursalSeleccionadaParaSeries.value.id);
                }
            },
        },
    );
}
</script>

<template>
    <Head :title="`Detalles — ${empresa.nombre}`" />

    <div class="flex h-full flex-1 flex-col gap-6 p-2.5 sm:p-3.5 lg:p-4">
        <!-- Barra Superior con Botón Volver e Info de Empresa -->
        <div
            class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div class="flex items-center gap-3">
                <Link
                    href="/empresas"
                    class="flex size-9 items-center justify-center rounded-xs border border-border bg-card text-muted-foreground shadow-2xs transition hover:bg-muted hover:text-foreground"
                    title="Volver a la lista de empresas"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="text-xl font-extrabold tracking-tight text-foreground uppercase sm:text-2xl"
                        >
                            {{ empresa.nombre }}
                        </h1>
                        <span
                            class="rounded-xs border border-border/60 bg-muted/80 px-2 py-0.5 font-mono text-xs font-medium text-foreground"
                        >
                            RUC: {{ empresa.ruc }}
                        </span>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{
                            empresa.razon_social ||
                            'Administración de la empresa, parámetros SUNAT y sedes.'
                        }}
                    </p>
                </div>
            </div>

            <!-- Botones Pestañas (Tabs) -->
            <div
                class="flex items-center rounded-xs border border-border/80 bg-muted/40 p-1 shadow-2xs"
            >
                <button
                    type="button"
                    class="flex cursor-pointer items-center gap-2 rounded-xs px-4 py-2 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'configuracion'
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="cambiarTab('configuracion')"
                >
                    <KeyRound class="size-4 text-amber-600" />
                    <span>Configuración de Empresa</span>
                </button>
                <button
                    type="button"
                    class="flex cursor-pointer items-center gap-2 rounded-xs px-4 py-2 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'sucursales'
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="cambiarTab('sucursales')"
                >
                    <Store class="size-4 text-emerald-600" />
                    <span>Sucursales ({{ sucursales.length }})</span>
                </button>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════════
             PESTAÑA 1: CONFIGURACIÓN DE EMPRESA Y SUNAT
        ══════════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab === 'configuracion'" class="space-y-6">
            <form
                @submit.prevent="guardarConfiguracionCompleta"
                class="space-y-6"
            >
                <!-- ── Bloque 1: Datos Comerciales y Consulta RUC ───────────────── -->
                <div
                    class="space-y-5 rounded-xs border border-border/80 bg-card p-5 shadow-xs sm:p-6"
                >
                    <div
                        class="flex flex-col justify-between gap-2 border-b border-border/60 pb-3 sm:flex-row sm:items-center"
                    >
                        <div
                            class="flex items-center gap-2.5 text-sm font-bold tracking-wider text-foreground uppercase"
                        >
                            <div
                                class="rounded-xs bg-primary/10 p-1.5 text-primary"
                            >
                                <Building2 class="size-4" />
                            </div>
                            <span>Información Comercial & Fiscal</span>
                        </div>

                        <!-- Estado SUNAT si fue consultado -->
                        <div
                            v-if="sunatData"
                            class="flex flex-wrap items-center gap-2 text-xs"
                        >
                            <span
                                v-if="sunatData.estado"
                                class="rounded-xs border px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                :class="
                                    sunatData.estado === 'ACTIVO'
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300'
                                "
                            >
                                SUNAT: {{ sunatData.estado }}
                            </span>
                            <span
                                v-if="sunatData.condicion"
                                class="rounded-xs border px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                :class="
                                    sunatData.condicion === 'HABIDO'
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300'
                                "
                            >
                                {{ sunatData.condicion }}
                            </span>
                        </div>
                    </div>

                    <!-- Logo de la empresa -->
                    <div
                        class="flex items-center gap-4 rounded-xs border border-dashed border-border/80 bg-muted/20 p-3.5"
                    >
                        <div
                            class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-xs border border-border/60 bg-background text-muted-foreground"
                        >
                            <img
                                v-if="empresa.logo_url"
                                :src="empresa.logo_url"
                                :alt="empresa.nombre"
                                class="size-full object-contain"
                            />
                            <Building2 v-else class="size-7" />
                        </div>
                        <div class="min-w-0 flex-1 space-y-1">
                            <p class="text-xs font-semibold text-foreground">
                                Logo de la empresa
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                Se muestra en el menú lateral y en los
                                comprobantes. PNG, JPG o WEBP, máximo 2 MB.
                                Recomendado: cuadrado.
                            </p>
                        </div>
                        <input
                            ref="logoInput"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="hidden"
                            @change="seleccionarLogo"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="shrink-0 cursor-pointer gap-1.5"
                            :disabled="subiendoLogo"
                            @click="logoInput?.click()"
                        >
                            <Loader2
                                v-if="subiendoLogo"
                                class="size-3.5 animate-spin"
                            />
                            <Upload v-else class="size-3.5" />
                            {{
                                empresa.logo_url ? 'Cambiar logo' : 'Subir logo'
                            }}
                        </Button>
                    </div>

                    <div class="grid grid-cols-1 gap-4.5 md:grid-cols-3">
                        <!-- Fila 1: RUC con Consulta SUNAT -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <Label
                                    for="conf_ruc"
                                    class="text-xs font-semibold"
                                    >RUC *</Label
                                >
                                <button
                                    type="button"
                                    @click="consultarRucOnline()"
                                    :disabled="consultandoRuc"
                                    class="flex cursor-pointer items-center gap-1 text-[11px] font-bold text-primary hover:underline disabled:opacity-50"
                                >
                                    <RefreshCw
                                        class="size-3"
                                        :class="{
                                            'animate-spin': consultandoRuc,
                                        }"
                                    />
                                    <span>{{
                                        consultandoRuc
                                            ? 'Consultando...'
                                            : 'Consultar SUNAT'
                                    }}</span>
                                </button>
                            </div>
                            <div class="relative">
                                <Input
                                    id="conf_ruc"
                                    v-model="formConfig.ruc"
                                    placeholder="20XXXXXXXXX"
                                    maxlength="11"
                                    class="rounded-xs pr-9 font-mono font-bold"
                                    :class="{
                                        'border-destructive focus-visible:ring-destructive':
                                            errorRuc,
                                    }"
                                    required
                                />
                                <div
                                    class="absolute top-1/2 right-2.5 flex -translate-y-1/2 items-center"
                                >
                                    <Loader2
                                        v-if="consultandoRuc"
                                        class="size-4 animate-spin text-primary"
                                    />
                                    <CheckCircle2
                                        v-else-if="sunatData && !errorRuc"
                                        class="size-4 text-emerald-600"
                                    />
                                    <Search
                                        v-else
                                        class="size-4 text-muted-foreground opacity-50"
                                    />
                                </div>
                            </div>
                            <p
                                v-if="errorRuc"
                                class="text-[11px] font-medium text-destructive"
                            >
                                {{ errorRuc }}
                            </p>
                            <InputError :message="formConfig.errors.ruc" />
                        </div>

                        <!-- Razón Social (Ocupa 2 columnas) -->
                        <div class="space-y-1.5 md:col-span-2">
                            <div class="flex items-center justify-between">
                                <Label
                                    for="conf_razon_social"
                                    class="text-xs font-semibold"
                                    >Razón Social (Registrada en SUNAT)</Label
                                >
                                <span
                                    v-if="sunatData?.razon_social"
                                    class="flex items-center gap-1 text-[10px] font-semibold text-emerald-600"
                                >
                                    <Sparkles class="size-3" /> Auto-completado
                                    desde SUNAT
                                </span>
                            </div>
                            <Input
                                id="conf_razon_social"
                                v-model="formConfig.razon_social"
                                placeholder="Nombre fiscal completo de la empresa"
                                class="rounded-xs"
                            />
                            <InputError
                                :message="formConfig.errors.razon_social"
                            />
                        </div>

                        <!-- Fila 2: Nombre Comercial -->
                        <div class="space-y-1.5">
                            <Label
                                for="conf_nombre"
                                class="text-xs font-semibold"
                                >Nombre Comercial / Marca *</Label
                            >
                            <Input
                                id="conf_nombre"
                                v-model="formConfig.nombre"
                                placeholder="Ej. Restaurant Johan"
                                class="rounded-xs font-semibold"
                                required
                            />
                            <InputError :message="formConfig.errors.nombre" />
                        </div>

                        <!-- Dirección Fiscal (Ocupa 2 columnas) -->
                        <div class="space-y-1.5 md:col-span-2">
                            <Label
                                for="conf_direccion"
                                class="text-xs font-semibold"
                                >Dirección Fiscal (Domicilio Legal)</Label
                            >
                            <Input
                                id="conf_direccion"
                                v-model="formConfig.direccion"
                                placeholder="Av. Principal 123, Distrito, Provincia"
                                class="rounded-xs"
                            />
                            <InputError
                                :message="formConfig.errors.direccion"
                            />
                        </div>

                        <!-- Fila 3: Teléfono, Email y Estado -->
                        <div class="space-y-1.5">
                            <Label
                                for="conf_telefono"
                                class="text-xs font-semibold"
                                >Teléfono de Contacto</Label
                            >
                            <Input
                                id="conf_telefono"
                                v-model="formConfig.telefono"
                                placeholder="Ej. 959766955"
                                class="rounded-xs"
                            />
                            <InputError :message="formConfig.errors.telefono" />
                        </div>

                        <div class="space-y-1.5">
                            <Label
                                for="conf_email"
                                class="text-xs font-semibold"
                                >Email de Facturación / Contacto</Label
                            >
                            <Input
                                id="conf_email"
                                type="email"
                                v-model="formConfig.email"
                                placeholder="facturacion@empresa.com"
                                class="rounded-xs"
                            />
                            <InputError :message="formConfig.errors.email" />
                        </div>

                        <div class="flex flex-col justify-end space-y-1.5">
                            <label
                                class="flex cursor-pointer items-center gap-2.5 rounded-xs border border-border bg-muted/20 p-2 transition hover:bg-muted/40"
                            >
                                <input
                                    type="checkbox"
                                    v-model="formConfig.is_active"
                                    class="size-4 rounded-none text-primary focus:ring-primary"
                                />
                                <div class="space-y-0.5">
                                    <span
                                        class="block text-xs font-bold text-foreground"
                                        >Empresa Activa</span
                                    >
                                    <span
                                        class="block text-[10px] text-muted-foreground"
                                        >Habilitada para operaciones</span
                                    >
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- ── Bloque 2: Credenciales SUNAT & Facturación Electrónica ────── -->
                <div
                    class="space-y-5 rounded-xs border border-border/80 bg-card p-5 shadow-xs sm:p-6"
                >
                    <div
                        class="flex items-center justify-between border-b border-border/60 pb-3"
                    >
                        <div
                            class="flex items-center gap-2.5 text-sm font-bold tracking-wider text-foreground uppercase"
                        >
                            <div
                                class="rounded-xs bg-amber-500/10 p-1.5 text-amber-600"
                            >
                                <Shield class="size-4" />
                            </div>
                            <span
                                >Credenciales SUNAT & Facturación
                                Electrónica</span
                            >
                        </div>
                        <Badge variant="outline" class="font-mono text-[10px]"
                            >API & SOL</Badge
                        >
                    </div>

                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                        <!-- Sub-panel 1: Clave SOL -->
                        <div
                            class="flex flex-col justify-between space-y-3.5 rounded-xs border border-border/70 bg-muted/10 p-4"
                        >
                            <div class="space-y-1">
                                <div
                                    class="flex items-center gap-2 text-xs font-bold text-foreground"
                                >
                                    <KeyRound class="size-3.5 text-amber-600" />
                                    <span>1. Acceso SOL (Usuario & Clave)</span>
                                </div>
                                <p class="text-[10px] text-muted-foreground">
                                    Credenciales del usuario secundario SOL
                                    asignado para emisión electrónica.
                                </p>
                            </div>

                            <div class="space-y-3">
                                <div class="space-y-1">
                                    <Label
                                        for="sol_user"
                                        class="text-[11px] font-semibold"
                                        >Usuario Secundario SOL</Label
                                    >
                                    <Input
                                        id="sol_user"
                                        v-model="formConfig.sol_usuario"
                                        placeholder="Ej. MODDATOS"
                                        class="h-8 rounded-xs font-mono text-xs uppercase"
                                    />
                                </div>

                                <div class="space-y-1">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <Label
                                            for="sol_pwd"
                                            class="text-[11px] font-semibold"
                                            >Clave SOL</Label
                                        >
                                        <span
                                            v-if="
                                                empresa.configuracion
                                                    ?.has_sol_clave
                                            "
                                            class="flex items-center gap-1 text-[10px] font-bold text-emerald-600"
                                        >
                                            <CheckCircle2 class="size-3" />
                                            Guardada
                                        </span>
                                        <span
                                            v-else
                                            class="text-[10px] text-muted-foreground italic"
                                        >
                                            Sin registrar
                                        </span>
                                    </div>
                                    <Input
                                        id="sol_pwd"
                                        type="password"
                                        v-model="formConfig.sol_clave"
                                        :placeholder="
                                            empresa.configuracion?.has_sol_clave
                                                ? '•••••••••••• (Guardada - ingresar para cambiar)'
                                                : 'Ingresar clave SOL'
                                        "
                                        class="h-8 rounded-xs font-mono text-xs"
                                    />
                                    <p
                                        v-if="
                                            empresa.configuracion?.has_sol_clave
                                        "
                                        class="text-[10px] font-medium text-emerald-600/80"
                                    >
                                        ✓ Clave configurada. Déjala vacía para
                                        conservarla.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Sub-panel 2: API SIRE (SUNAT) -->
                        <div
                            class="flex flex-col justify-between space-y-3.5 rounded-xs border border-primary/30 bg-primary/5 p-4"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center justify-between">
                                    <div
                                        class="flex items-center gap-2 text-xs font-bold text-foreground"
                                    >
                                        <Calculator
                                            class="size-3.5 text-primary"
                                        />
                                        <span
                                            >2. API SIRE SUNAT (RCE &
                                            RVIE)</span
                                        >
                                    </div>
                                    <Badge
                                        variant="outline"
                                        class="border-primary/40 px-1 py-0 font-mono text-[9px] text-primary"
                                        >SIRE</Badge
                                    >
                                </div>
                                <p class="text-[10px] text-muted-foreground">
                                    Credenciales OAuth API SUNAT para descargar
                                    propuestas de compras y ventas.
                                </p>
                            </div>

                            <div class="space-y-3">
                                <div class="space-y-1">
                                    <Label
                                        for="client_id_sire"
                                        class="text-[11px] font-semibold"
                                        >Client ID API SIRE</Label
                                    >
                                    <Input
                                        id="client_id_sire"
                                        v-model="formConfig.client_id"
                                        placeholder="ID de cliente API SUNAT"
                                        class="h-8 rounded-xs font-mono text-xs"
                                    />
                                </div>

                                <div class="space-y-1">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <Label
                                            for="client_secret_sire"
                                            class="text-[11px] font-semibold"
                                            >Client Secret API SIRE</Label
                                        >
                                        <span
                                            v-if="
                                                empresa.configuracion
                                                    ?.has_client_secret
                                            "
                                            class="flex items-center gap-1 text-[10px] font-bold text-emerald-600"
                                        >
                                            <CheckCircle2 class="size-3" />
                                            Secret Guardado
                                        </span>
                                        <span
                                            v-else
                                            class="text-[10px] text-muted-foreground italic"
                                        >
                                            Sin registrar
                                        </span>
                                    </div>
                                    <Input
                                        id="client_secret_sire"
                                        type="password"
                                        v-model="formConfig.client_secret"
                                        :placeholder="
                                            empresa.configuracion
                                                ?.has_client_secret
                                                ? '•••••••••••• (Guardado - ingresar para cambiar)'
                                                : 'Ingresar Client Secret SIRE'
                                        "
                                        class="h-8 rounded-xs font-mono text-xs"
                                    />
                                    <p
                                        v-if="
                                            empresa.configuracion
                                                ?.has_client_secret
                                        "
                                        class="text-[10px] font-medium text-emerald-600/80"
                                    >
                                        ✓ Client Secret configurado. Déjalo
                                        vacío para conservarlo.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Sub-panel 3: API GRE (Guías de Remisión) -->
                        <div
                            class="flex flex-col justify-between space-y-3.5 rounded-xs border border-border/70 bg-muted/10 p-4"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center justify-between">
                                    <div
                                        class="flex items-center gap-2 text-xs font-bold text-foreground"
                                    >
                                        <Truck class="size-3.5 text-blue-500" />
                                        <span>3. API GRE (Guías Remisión)</span>
                                    </div>
                                    <Badge
                                        variant="outline"
                                        class="px-1 py-0 font-mono text-[9px]"
                                        >GRE</Badge
                                    >
                                </div>
                                <p class="text-[10px] text-muted-foreground">
                                    Credenciales de la API SUNAT para Guías de
                                    Remisión Electrónicas
                                    remitente/transportista.
                                </p>
                            </div>

                            <div class="space-y-3">
                                <div class="space-y-1">
                                    <Label
                                        for="client_id_gre"
                                        class="text-[11px] font-semibold"
                                        >Client ID API GRE</Label
                                    >
                                    <Input
                                        id="client_id_gre"
                                        v-model="formConfig.client_id_gre"
                                        placeholder="ID cliente GRE SUNAT"
                                        class="h-8 rounded-xs font-mono text-xs"
                                    />
                                </div>

                                <div class="space-y-1">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <Label
                                            for="client_secret_gre"
                                            class="text-[11px] font-semibold"
                                            >Client Secret API GRE</Label
                                        >
                                        <span
                                            v-if="
                                                empresa.configuracion
                                                    ?.has_client_secret_gre
                                            "
                                            class="flex items-center gap-1 text-[10px] font-bold text-emerald-600"
                                        >
                                            <CheckCircle2 class="size-3" />
                                            Secret Guardado
                                        </span>
                                        <span
                                            v-else
                                            class="text-[10px] text-muted-foreground italic"
                                        >
                                            Sin registrar
                                        </span>
                                    </div>
                                    <Input
                                        id="client_secret_gre"
                                        type="password"
                                        v-model="formConfig.client_secret_gre"
                                        :placeholder="
                                            empresa.configuracion
                                                ?.has_client_secret_gre
                                                ? '•••••••••••• (Guardado - ingresar para cambiar)'
                                                : 'Ingresar Client Secret GRE'
                                        "
                                        class="h-8 rounded-xs font-mono text-xs"
                                    />
                                    <p
                                        v-if="
                                            empresa.configuracion
                                                ?.has_client_secret_gre
                                        "
                                        class="text-[10px] font-medium text-emerald-600/80"
                                    >
                                        ✓ Client Secret GRE configurado. Déjalo
                                        vacío para conservarlo.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ── Bloque 3: Certificado Digital y Parámetros Fiscales ────────── -->
                <div
                    class="space-y-5 rounded-xs border border-border/80 bg-card p-5 shadow-xs sm:p-6"
                >
                    <div
                        class="flex items-center justify-between border-b border-border/60 pb-3"
                    >
                        <div
                            class="flex items-center gap-2.5 text-sm font-bold tracking-wider text-foreground uppercase"
                        >
                            <div
                                class="rounded-xs bg-emerald-500/10 p-1.5 text-emerald-600"
                            >
                                <FileCheck class="size-4" />
                            </div>
                            <span
                                >Certificado Digital (.pfx / .p12) & Parámetros
                                Fiscales</span
                            >
                        </div>
                        <span
                            v-if="empresa.configuracion?.has_certificado"
                            class="inline-flex items-center gap-1 rounded-xs border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-[10px] font-bold tracking-wider text-emerald-700 uppercase dark:text-emerald-300"
                        >
                            <Check class="size-3" /> Certificado Registrado
                        </span>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <!-- Archivo Certificado -->
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label class="text-xs font-semibold"
                                >Archivo de Certificado Digital (.pfx /
                                .p12)</Label
                            >
                            <label
                                class="flex min-h-[72px] cursor-pointer flex-col items-center justify-center rounded-xs border border-dashed border-border bg-muted/20 p-3.5 text-center transition hover:bg-muted/40"
                            >
                                <Upload
                                    class="mb-1 size-4 text-muted-foreground"
                                />
                                <span
                                    class="max-w-[280px] truncate text-xs font-medium text-foreground"
                                >
                                    {{
                                        archivoCertificadoNombre ||
                                        (empresa.configuracion?.has_certificado
                                            ? 'Cambiar archivo de certificado cargado'
                                            : 'Seleccionar archivo (.pfx / .p12)')
                                    }}
                                </span>
                                <input
                                    type="file"
                                    class="hidden"
                                    accept=".pfx,.p12,.pem,.crt,.txt"
                                    @change="onFileChange"
                                />
                            </label>
                        </div>

                        <!-- Clave Certificado -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <Label
                                    for="conf_cert_pass"
                                    class="text-xs font-semibold"
                                    >Contraseña Certificado</Label
                                >
                                <span
                                    v-if="
                                        empresa.configuracion
                                            ?.has_certificado_password
                                    "
                                    class="flex items-center gap-1 text-[10px] font-bold text-emerald-600"
                                >
                                    <CheckCircle2 class="size-3" /> Guardada
                                </span>
                            </div>
                            <Input
                                id="conf_cert_pass"
                                type="password"
                                v-model="formConfig.certificado_password"
                                :placeholder="
                                    empresa.configuracion
                                        ?.has_certificado_password
                                        ? '•••••••••••• (Guardada)'
                                        : 'Contraseña del archivo'
                                "
                                class="rounded-xs"
                            />
                        </div>

                        <!-- Tasa de IGV -->
                        <div class="space-y-1.5">
                            <Label for="conf_igv" class="text-xs font-semibold"
                                >Tasa de IGV (%)</Label
                            >
                            <Input
                                id="conf_igv"
                                v-model="formConfig.igv"
                                placeholder="18.00"
                                class="rounded-xs font-mono font-bold"
                            />
                        </div>

                        <!-- Selector Entorno -->
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label class="text-xs font-semibold"
                                >Entorno de Envío SUNAT</Label
                            >
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="cursor-pointer rounded-xs border p-2 text-center text-xs font-bold transition"
                                    :class="
                                        formConfig.tipo_envio === 'beta'
                                            ? 'border-amber-500 bg-amber-50 text-amber-700 shadow-2xs dark:bg-amber-950/40 dark:text-amber-300'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                    "
                                    @click="formConfig.tipo_envio = 'beta'"
                                >
                                    Beta (Pruebas SUNAT)
                                </button>
                                <button
                                    type="button"
                                    class="cursor-pointer rounded-xs border p-2 text-center text-xs font-bold transition"
                                    :class="
                                        formConfig.tipo_envio === 'produccion'
                                            ? 'border-emerald-500 bg-emerald-50 text-emerald-700 shadow-2xs dark:bg-emerald-950/40 dark:text-emerald-300'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground'
                                    "
                                    @click="
                                        formConfig.tipo_envio = 'produccion'
                                    "
                                >
                                    Producción (Real)
                                </button>
                            </div>
                        </div>

                        <!-- Switches Activos FE y Guías -->
                        <div
                            class="flex flex-col justify-end space-y-2 sm:col-span-2"
                        >
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <label
                                    class="flex cursor-pointer items-center gap-2 rounded-xs border border-border bg-muted/20 p-2 transition hover:bg-muted/40"
                                >
                                    <input
                                        type="checkbox"
                                        v-model="formConfig.fe_activo"
                                        class="size-4 rounded-none text-primary focus:ring-primary"
                                    />
                                    <span
                                        class="text-xs font-semibold text-foreground"
                                        >Facturación Electrónica</span
                                    >
                                </label>

                                <label
                                    class="flex cursor-pointer items-center gap-2 rounded-xs border border-border bg-muted/20 p-2 transition hover:bg-muted/40"
                                >
                                    <input
                                        type="checkbox"
                                        v-model="formConfig.guia_activo"
                                        class="size-4 rounded-none text-primary focus:ring-primary"
                                    />
                                    <span
                                        class="text-xs font-semibold text-foreground"
                                        >Guías de Remisión</span
                                    >
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Botón Guardar Cambios de Configuración -->
                <div class="flex items-center justify-end gap-3 pt-2">
                    <Button
                        type="submit"
                        :disabled="formConfig.processing"
                        class="cursor-pointer gap-2 rounded-xs bg-primary px-6 py-2.5 font-bold text-primary-foreground shadow-xs hover:bg-primary/90"
                    >
                        <Loader2
                            v-if="formConfig.processing"
                            class="size-4 animate-spin"
                        />
                        <Check v-else class="size-4" />
                        <span>Guardar Configuración de Empresa</span>
                    </Button>
                </div>
            </form>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════════
             PESTAÑA 2: LISTADO Y GESTIÓN DE SUCURSALES (CON SERIES)
        ══════════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab === 'sucursales'" class="space-y-6">
            <!-- Barra de Herramientas de Sucursales -->
            <div
                class="flex flex-col items-stretch justify-between gap-3 sm:flex-row sm:items-center"
            >
                <div class="relative max-w-md flex-1">
                    <Search
                        class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="searchSucursal"
                        placeholder="Buscar sucursal por nombre, código o dirección..."
                        class="rounded-xs bg-card pl-9 shadow-2xs"
                    />
                </div>

                <Button
                    type="button"
                    class="cursor-pointer gap-2 rounded-xs bg-primary text-primary-foreground shadow-xs hover:bg-primary/90"
                    @click="openCreateSucursal"
                >
                    <Plus class="size-4 stroke-[2.5]" />
                    <span>Nueva Sucursal</span>
                </Button>
            </div>

            <!-- Tabla de Sucursales -->
            <div
                class="overflow-hidden rounded-xs border border-border/80 bg-card shadow-xs"
            >
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-border/60 bg-muted/40 text-xs font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                <th class="px-5 py-3.5">Sede / Local</th>
                                <th class="px-5 py-3.5">Cód. SUNAT</th>
                                <th class="px-5 py-3.5">Ubicación</th>
                                <th class="px-5 py-3.5">Contacto</th>
                                <th class="px-5 py-3.5 text-center">Tipo</th>
                                <th class="px-5 py-3.5 text-center">Estado</th>
                                <th class="px-5 py-3.5 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody
                            class="divide-y divide-border/60 text-foreground"
                        >
                            <tr
                                v-for="sucursal in filteredSucursales"
                                :key="sucursal.id"
                                class="transition-colors hover:bg-muted/30"
                            >
                                <!-- Nombre Sede -->
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex size-9 shrink-0 items-center justify-center rounded-xs border border-emerald-200/60 bg-emerald-500/10 text-emerald-600 dark:border-emerald-900/40"
                                        >
                                            <Store class="size-4" />
                                        </div>
                                        <div class="min-w-0">
                                            <p
                                                class="truncate text-sm font-bold text-foreground uppercase"
                                            >
                                                {{ sucursal.nombre }}
                                            </p>
                                            <p
                                                class="font-mono text-xs text-muted-foreground"
                                            >
                                                ID: #{{ sucursal.id }}
                                            </p>
                                            <p
                                                v-if="
                                                    sinUbicacionSunat(sucursal)
                                                "
                                                class="mt-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-400"
                                                title="Los comprobantes de esta sede salen con ubigeo de Lima por defecto. Edita la sede y completa la ubicación para SUNAT."
                                            >
                                                ⚠ Sin ubigeo SUNAT
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Código -->
                                <td
                                    class="px-5 py-4 font-mono text-xs text-muted-foreground"
                                >
                                    <p
                                        class="font-bold text-foreground"
                                        title="Código de establecimiento que se envía a SUNAT"
                                    >
                                        {{ sucursal.cod_local || '0000' }}
                                    </p>
                                    <p
                                        class="text-[10px]"
                                        title="Código interno de la sede"
                                    >
                                        int. {{ sucursal.codigo }}
                                    </p>
                                </td>

                                <!-- Dirección -->
                                <td
                                    class="max-w-[240px] px-5 py-4 text-xs text-muted-foreground"
                                >
                                    <p
                                        class="truncate"
                                        :title="sucursal.direccion || ''"
                                    >
                                        {{ sucursal.direccion || '—' }}
                                    </p>
                                    <p
                                        v-if="
                                            sucursal.distrito || sucursal.ubigeo
                                        "
                                        class="truncate text-[10px] uppercase"
                                    >
                                        {{
                                            [
                                                sucursal.distrito,
                                                sucursal.provincia,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                        <span
                                            v-if="sucursal.ubigeo"
                                            class="font-mono normal-case"
                                            >· {{ sucursal.ubigeo }}</span
                                        >
                                    </p>
                                </td>

                                <!-- Contacto -->
                                <td
                                    class="space-y-0.5 px-5 py-4 text-xs text-muted-foreground"
                                >
                                    <p
                                        v-if="sucursal.telefono"
                                        class="flex items-center gap-1.5"
                                    >
                                        <Phone class="size-3 shrink-0" />
                                        <span>{{ sucursal.telefono }}</span>
                                    </p>
                                    <p
                                        v-if="sucursal.email"
                                        class="max-w-[160px] truncate"
                                    >
                                        {{ sucursal.email }}
                                    </p>
                                </td>

                                <!-- Tipo Principal -->
                                <td class="px-5 py-4 text-center">
                                    <span
                                        v-if="sucursal.es_principal"
                                        class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/50 dark:text-emerald-300"
                                    >
                                        <Star class="size-3 fill-emerald-600" />
                                        Principal
                                    </span>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        Sede
                                    </span>
                                </td>

                                <!-- Estado -->
                                <td class="px-5 py-4 text-center">
                                    <span
                                        class="inline-flex items-center rounded-xs px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                        :class="
                                            sucursal.is_active
                                                ? 'border border-emerald-200/60 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                                : 'border border-rose-200/60 bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300'
                                        "
                                    >
                                        {{
                                            sucursal.is_active
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}
                                    </span>
                                </td>

                                <!-- Acciones: Series + Editar + Eliminar -->
                                <td class="px-5 py-4 text-right">
                                    <div
                                        class="flex items-center justify-end gap-1.5"
                                    >
                                        <!-- Botón Series de Comprobantes -->
                                        <button
                                            type="button"
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xs border border-purple-200 bg-purple-50/60 px-2.5 py-1 text-xs font-bold text-purple-700 transition hover:bg-purple-100 dark:border-purple-900/60 dark:bg-purple-950/30 dark:text-purple-300"
                                            title="Configurar Series de Comprobantes (Boletas, Facturas, Notas)"
                                            @click="openSeriesModal(sucursal)"
                                        >
                                            <Hash class="size-3.5" />
                                            <span>Series</span>
                                        </button>

                                        <!-- Botón Editar Sucursal -->
                                        <button
                                            type="button"
                                            class="flex size-8 cursor-pointer items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                            title="Editar sucursal"
                                            @click="openEditSucursal(sucursal)"
                                        >
                                            <Pencil class="size-3.5" />
                                        </button>

                                        <!-- Botón Eliminar Sucursal (si no es principal) -->
                                        <button
                                            v-if="!sucursal.es_principal"
                                            type="button"
                                            class="flex size-8 cursor-pointer items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/30"
                                            title="Eliminar sucursal"
                                            @click="
                                                confirmDeleteSucursal(sucursal)
                                            "
                                        >
                                            <Trash2 class="size-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="filteredSucursales.length === 0">
                                <td
                                    colspan="7"
                                    class="py-12 text-center text-muted-foreground"
                                >
                                    <Store
                                        class="mx-auto mb-2 size-8 text-muted-foreground/60"
                                    />
                                    <p class="text-sm font-semibold">
                                        No se encontraron sucursales
                                        registradas.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════
         MODAL: CONFIGURACIÓN DE SERIES DE COMPROBANTES POR SUCURSAL
    ══════════════════════════════════════════════════════════════════════ -->
    <Dialog
        :open="modalSeriesOpen"
        @update:open="(val) => (modalSeriesOpen = val)"
    >
        <DialogContent class="sm:max-w-3xl">
            <DialogHeader>
                <div class="flex items-center justify-between pr-4">
                    <DialogTitle
                        class="flex items-center gap-2 text-lg font-bold"
                    >
                        <Hash class="size-5 text-purple-600" />
                        <span
                            >Series de Comprobantes —
                            {{ sucursalSeleccionadaParaSeries?.nombre }}</span
                        >
                    </DialogTitle>
                    <Button
                        size="sm"
                        class="cursor-pointer gap-1.5 rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                        @click="openCreateSerie"
                    >
                        <Plus class="size-4" />
                        <span>Nueva Serie</span>
                    </Button>
                </div>
                <DialogDescription class="text-xs text-muted-foreground">
                    Correlativos y series de emisión fiscal (Boletas, Facturas,
                    Notas de Venta) para esta sede.
                </DialogDescription>
            </DialogHeader>

            <div class="py-3">
                <div
                    v-if="cargandoSeries"
                    class="py-8 text-center text-xs text-muted-foreground"
                >
                    <Loader2
                        class="mx-auto mb-1 size-6 animate-spin text-primary"
                    />
                    Cargando series de la sucursal...
                </div>

                <div
                    v-else-if="seriesDeSucursal.length === 0"
                    class="space-y-2 rounded-xs border border-dashed py-8 text-center text-muted-foreground"
                >
                    <FileText class="mx-auto size-8 text-muted-foreground/60" />
                    <p class="text-sm font-semibold">
                        No hay series configuradas para esta sucursal.
                    </p>
                    <Button
                        size="sm"
                        variant="outline"
                        class="cursor-pointer rounded-xs"
                        @click="openCreateSerie"
                    >
                        + Agregar Primera Serie (Boleta / Factura)
                    </Button>
                </div>

                <div v-else class="space-y-2.5">
                    <div
                        v-for="serie in seriesDeSucursal"
                        :key="serie.id"
                        class="flex items-center justify-between rounded-xs border border-border/80 bg-muted/20 p-3.5 transition-colors hover:bg-muted/40"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <div
                                class="flex size-9 shrink-0 items-center justify-center rounded-xs border border-purple-200/60 bg-purple-500/10 text-xs font-bold text-purple-600"
                            >
                                {{ serie.codigo_serie }}
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <p
                                        class="text-sm font-bold text-foreground"
                                    >
                                        {{
                                            serie.tipo_documento === 'BOLETA'
                                                ? 'Boleta de Venta'
                                                : serie.tipo_documento ===
                                                    'FACTURA'
                                                  ? 'Factura Electrónica'
                                                  : 'Nota de Venta'
                                        }}
                                    </p>
                                    <span
                                        class="inline-flex items-center rounded-xs px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                        :class="
                                            serie.estado === 'activo'
                                                ? 'border border-emerald-200 bg-emerald-50 text-emerald-700'
                                                : 'border border-zinc-200 bg-zinc-100 text-zinc-600'
                                        "
                                    >
                                        {{
                                            serie.estado === 'activo'
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1 rounded-xs border px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                        :class="
                                            serie.imprimir_automatico
                                                ? 'border-blue-200 bg-blue-50 text-blue-700'
                                                : 'border-zinc-200 bg-zinc-100 text-zinc-500'
                                        "
                                        :title="
                                            serie.imprimir_automatico
                                                ? 'Se imprime sola al vender'
                                                : 'No se imprime sola al vender'
                                        "
                                    >
                                        <Printer class="size-3" />
                                        {{
                                            serie.imprimir_automatico
                                                ? 'Auto'
                                                : 'Manual'
                                        }}
                                    </span>
                                </div>
                                <p
                                    class="font-mono text-xs text-muted-foreground"
                                >
                                    Serie:
                                    <strong class="text-foreground">{{
                                        serie.codigo_serie
                                    }}</strong>
                                    • Correlativo actual: #{{
                                        String(serie.numero_actual).padStart(
                                            8,
                                            '0',
                                        )
                                    }}
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-1.5">
                            <!-- Toggle Estado -->
                            <button
                                type="button"
                                class="cursor-pointer rounded-xs border border-border px-2 py-1 text-xs font-semibold transition hover:bg-muted"
                                :title="
                                    serie.estado === 'activo'
                                        ? 'Desactivar serie'
                                        : 'Activar serie'
                                "
                                @click="toggleEstadoSerie(serie)"
                            >
                                {{
                                    serie.estado === 'activo'
                                        ? 'Desactivar'
                                        : 'Activar'
                                }}
                            </button>

                            <!-- Editar Serie -->
                            <button
                                type="button"
                                class="flex size-8 cursor-pointer items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                title="Editar serie"
                                @click="openEditSerie(serie)"
                            >
                                <Pencil class="size-3.5" />
                            </button>

                            <!-- Eliminar Serie -->
                            <button
                                type="button"
                                class="flex size-8 cursor-pointer items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-rose-50 hover:text-rose-600"
                                title="Eliminar serie"
                                @click="deleteSerie(serie)"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <DialogFooter>
                <Button
                    variant="outline"
                    class="rounded-xs"
                    @click="modalSeriesOpen = false"
                >
                    Cerrar
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- ── SUB-MODAL: Formulario Serie (Crear / Editar) ──────────────────── -->
    <Dialog
        :open="modalFormSerieOpen"
        @update:open="(val) => (modalFormSerieOpen = val)"
    >
        <DialogContent class="rounded-xs sm:max-w-[460px]">
            <form @submit.prevent="submitSerie">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-base font-bold"
                    >
                        <Hash class="size-5 text-purple-600" />
                        <span>{{
                            editandoSerie
                                ? 'Editar Serie'
                                : 'Registrar Nueva Serie'
                        }}</span>
                    </DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground">
                        Configuración de comprobante para
                        <strong>{{
                            sucursalSeleccionadaParaSeries?.nombre
                        }}</strong
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-3.5 py-3">
                    <!-- Tipo Documento -->
                    <div class="space-y-1">
                        <Label for="tipo_doc" class="text-xs font-semibold"
                            >Tipo de Comprobante *</Label
                        >
                        <SearchSelect
                            id="tipo_doc"
                            v-model="formSerie.tipo_documento"
                            :options="tiposDocumento"
                            :disabled="Boolean(editandoSerie)"
                            placeholder="Selecciona tipo de comprobante"
                            @update:model-value="autoGenerarCodigoSerie"
                        />
                    </div>

                    <!-- Código de Serie y Correlativo -->
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label
                                for="serie_code"
                                class="text-xs font-semibold"
                                >Código de Serie *</Label
                            >
                            <Input
                                id="serie_code"
                                v-model="formSerie.codigo_serie"
                                placeholder="Ej. B001"
                                class="rounded-xs"
                                required
                            />
                            <InputError
                                :message="formSerie.errors.codigo_serie"
                            />
                        </div>

                        <div class="space-y-1">
                            <Label for="serie_num" class="text-xs font-semibold"
                                >Número Correlativo *</Label
                            >
                            <Input
                                id="serie_num"
                                type="number"
                                min="1"
                                v-model="formSerie.numero_actual"
                                class="rounded-xs"
                                required
                            />
                            <InputError
                                :message="formSerie.errors.numero_actual"
                            />
                        </div>
                    </div>

                    <!-- Impresión automática del comprobante -->
                    <label
                        class="flex cursor-pointer items-start gap-2 rounded-xs border border-border bg-muted/20 p-2.5 transition hover:bg-muted/40"
                    >
                        <input
                            v-model="formSerie.imprimir_automatico"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded-none text-primary focus:ring-primary"
                        />
                        <span class="space-y-0.5">
                            <span
                                class="block text-xs font-semibold text-foreground"
                                >Imprimir automáticamente al vender</span
                            >
                            <span
                                class="block text-[11px] text-muted-foreground"
                            >
                                Si está desactivado, el comprobante de esta
                                serie no se envía a la ticketera al cobrar.
                            </span>
                        </span>
                    </label>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-xs"
                        @click="modalFormSerieOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        :disabled="formSerie.processing"
                        class="cursor-pointer rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                    >
                        <Check class="mr-1 size-4" />
                        <span>{{
                            editandoSerie ? 'Guardar Cambios' : 'Crear Serie'
                        }}</span>
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- ── MODAL: Crear / Editar Sucursal ────────────────────────────────── -->
    <Dialog
        :open="modalSucursalOpen"
        @update:open="(val) => (modalSucursalOpen = val)"
    >
        <DialogContent
            class="flex flex-col gap-0 overflow-hidden rounded-xs p-0 sm:max-w-3xl lg:max-w-6xl"
        >
            <form
                class="flex min-h-0 flex-1 flex-col"
                @submit.prevent="submitSucursal"
            >
                <DialogHeader class="border-b border-border px-6 py-4 pr-12">
                    <DialogTitle
                        class="flex items-center gap-2 text-base font-bold"
                    >
                        <Store class="size-5 text-emerald-600" />
                        <span>{{
                            editandoSucursal
                                ? 'Editar Sucursal'
                                : 'Registrar Nueva Sucursal'
                        }}</span>
                    </DialogTitle>
                    <p class="text-xs text-muted-foreground">
                        Cada sede tiene su propia información: sus datos de
                        contacto y la ubicación con la que se emiten sus
                        comprobantes.
                    </p>
                </DialogHeader>

                <div
                    class="grid min-h-0 flex-1 grid-cols-1 content-start items-start gap-5 overflow-y-auto px-6 py-5 lg:grid-cols-2"
                >
                    <!-- Alerta: Sucursal Inactiva / Eliminada detectada -->
                    <div
                        v-if="sucursalInactivaDetectada"
                        class="space-y-2.5 rounded-xs border border-amber-300 bg-amber-50/90 p-3.5 shadow-2xs lg:col-span-2 dark:border-amber-700/80 dark:bg-amber-950/40"
                    >
                        <div class="flex items-start gap-2.5">
                            <AlertTriangle
                                class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                            />
                            <div class="space-y-1 text-xs">
                                <p
                                    class="font-bold text-amber-900 dark:text-amber-200"
                                >
                                    Sucursal
                                    {{
                                        sucursalInactivaDetectada.estado ===
                                        'eliminada'
                                            ? 'Eliminada'
                                            : 'Inactiva'
                                    }}
                                    Registrada
                                </p>
                                <p
                                    class="leading-relaxed text-amber-800 dark:text-amber-300"
                                >
                                    Esta sucursal (<strong>{{
                                        sucursalInactivaDetectada.nombre
                                    }}</strong
                                    >) con código
                                    <code class="font-mono font-bold">{{
                                        sucursalInactivaDetectada.codigo
                                    }}</code>
                                    ya existía pero se encuentra
                                    <strong>{{
                                        sucursalInactivaDetectada.estado ===
                                        'eliminada'
                                            ? 'eliminada'
                                            : 'inactiva'
                                    }}</strong
                                    >. ¿Desea restablecerla?
                                </p>
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <Button
                                type="button"
                                size="sm"
                                class="cursor-pointer gap-1.5 rounded-xs bg-amber-600 text-xs font-semibold text-white shadow-xs hover:bg-amber-700"
                                :disabled="formRestaurarSucursal.processing"
                                @click="restablecerSucursal"
                            >
                                <Loader2
                                    v-if="formRestaurarSucursal.processing"
                                    class="size-3.5 animate-spin"
                                />
                                <RefreshCw v-else class="size-3.5" />
                                <span>Restablecer Sucursal</span>
                            </Button>
                        </div>
                    </div>

                    <!-- ① Datos generales -->
                    <section class="min-w-0 space-y-3">
                        <h3
                            class="flex items-center gap-2 text-[11px] font-extrabold tracking-wider text-muted-foreground uppercase"
                        >
                            <span
                                class="flex size-5 items-center justify-center rounded-full bg-primary/10 text-[10px] text-primary"
                                >1</span
                            >
                            Datos generales
                        </h3>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="space-y-1 sm:col-span-2">
                                <Label
                                    for="s_nombre"
                                    class="text-xs font-semibold"
                                    >Nombre de la sede *</Label
                                >
                                <Input
                                    id="s_nombre"
                                    v-model="formSucursal.nombre"
                                    placeholder="Ej. Sede Miraflores"
                                    class="rounded-xs"
                                    required
                                />
                                <InputError
                                    :message="formSucursal.errors.nombre"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="s_codigo"
                                    class="text-xs font-semibold"
                                    >Código interno</Label
                                >
                                <Input
                                    id="s_codigo"
                                    v-model="formSucursal.codigo"
                                    placeholder="Ej. 0001"
                                    class="rounded-xs font-mono"
                                />
                                <InputError
                                    :message="formSucursal.errors.codigo"
                                />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <Label
                                    for="s_telefono"
                                    class="text-xs font-semibold"
                                    >Teléfono</Label
                                >
                                <Input
                                    id="s_telefono"
                                    v-model="formSucursal.telefono"
                                    placeholder="Ej. 987654321"
                                    class="rounded-xs"
                                />
                                <InputError
                                    :message="formSucursal.errors.telefono"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="s_email"
                                    class="text-xs font-semibold"
                                    >Email</Label
                                >
                                <Input
                                    id="s_email"
                                    type="email"
                                    v-model="formSucursal.email"
                                    placeholder="sede@empresa.com"
                                    class="rounded-xs"
                                />
                                <InputError
                                    :message="formSucursal.errors.email"
                                />
                            </div>
                        </div>

                        <div class="space-y-1">
                            <Label
                                for="s_direccion"
                                class="text-xs font-semibold"
                                >Dirección</Label
                            >
                            <Input
                                id="s_direccion"
                                v-model="formSucursal.direccion"
                                placeholder="Ej. Av. Larco 769"
                                class="rounded-xs"
                            />
                            <InputError
                                :message="formSucursal.errors.direccion"
                            />
                        </div>
                    </section>

                    <!-- ② Ubicación del emisor para SUNAT -->
                    <section
                        class="min-w-0 space-y-3 rounded-xs border border-border bg-muted/20 p-4"
                    >
                        <div
                            class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div class="space-y-0.5">
                                <h3
                                    class="flex items-center gap-2 text-[11px] font-extrabold tracking-wider text-muted-foreground uppercase"
                                >
                                    <span
                                        class="flex size-5 items-center justify-center rounded-full bg-primary/10 text-[10px] text-primary"
                                        >2</span
                                    >
                                    Ubicación para SUNAT
                                </h3>
                                <p
                                    class="max-w-md text-[11px] leading-snug text-muted-foreground"
                                >
                                    Es la dirección del emisor en cada boleta y
                                    factura de esta sede. Debe coincidir con el
                                    establecimiento registrado en tu ficha RUC.
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-8 shrink-0 cursor-pointer rounded-xs text-[11px]"
                                :disabled="consultandoUbicacion"
                                title="Trae ubigeo, departamento, provincia y distrito del domicilio fiscal (establecimiento 0000)"
                                @click="autocompletarDesdeSunat"
                            >
                                <Loader2
                                    v-if="consultandoUbicacion"
                                    class="size-3 animate-spin"
                                />
                                <RefreshCw v-else class="size-3" />
                                <span>Autocompletar domicilio fiscal</span>
                            </Button>
                        </div>
                        <p
                            v-if="errorUbicacion"
                            class="text-[11px] font-semibold text-destructive"
                        >
                            {{ errorUbicacion }}
                        </p>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <Label
                                    for="s_cod_local"
                                    class="text-xs font-semibold"
                                    >Código de establecimiento</Label
                                >
                                <Input
                                    id="s_cod_local"
                                    v-model="formSucursal.cod_local"
                                    inputmode="numeric"
                                    maxlength="4"
                                    placeholder="0000"
                                    class="rounded-xs font-mono"
                                    @input="
                                        formSucursal.cod_local =
                                            formSucursal.cod_local.replace(
                                                /\D/g,
                                                '',
                                            )
                                    "
                                />
                                <p class="text-[10px] text-muted-foreground">
                                    0000 = domicilio fiscal · 0001, 0002… =
                                    establecimientos anexos
                                </p>
                                <InputError
                                    :message="formSucursal.errors.cod_local"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="s_ubigeo"
                                    class="text-xs font-semibold"
                                    >Ubigeo</Label
                                >
                                <Input
                                    id="s_ubigeo"
                                    v-model="formSucursal.ubigeo"
                                    inputmode="numeric"
                                    maxlength="6"
                                    placeholder="Ej. 150101"
                                    class="rounded-xs font-mono"
                                    @input="
                                        formSucursal.ubigeo =
                                            formSucursal.ubigeo.replace(
                                                /\D/g,
                                                '',
                                            )
                                    "
                                />
                                <p class="text-[10px] text-muted-foreground">
                                    6 dígitos del distrito donde está la sede
                                </p>
                                <InputError
                                    :message="formSucursal.errors.ubigeo"
                                />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="space-y-1">
                                <Label
                                    for="s_departamento"
                                    class="text-xs font-semibold"
                                    >Departamento</Label
                                >
                                <Input
                                    id="s_departamento"
                                    v-model="formSucursal.departamento"
                                    placeholder="LIMA"
                                    class="rounded-xs uppercase"
                                />
                                <InputError
                                    :message="formSucursal.errors.departamento"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="s_provincia"
                                    class="text-xs font-semibold"
                                    >Provincia</Label
                                >
                                <Input
                                    id="s_provincia"
                                    v-model="formSucursal.provincia"
                                    placeholder="LIMA"
                                    class="rounded-xs uppercase"
                                />
                                <InputError
                                    :message="formSucursal.errors.provincia"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="s_distrito"
                                    class="text-xs font-semibold"
                                    >Distrito</Label
                                >
                                <Input
                                    id="s_distrito"
                                    v-model="formSucursal.distrito"
                                    placeholder="MIRAFLORES"
                                    class="rounded-xs uppercase"
                                />
                                <InputError
                                    :message="formSucursal.errors.distrito"
                                />
                            </div>
                        </div>

                        <div class="space-y-1">
                            <Label
                                for="s_urbanizacion"
                                class="text-xs font-semibold"
                                >Urbanización
                                <span class="font-normal text-muted-foreground"
                                    >(opcional)</span
                                ></Label
                            >
                            <Input
                                id="s_urbanizacion"
                                v-model="formSucursal.urbanizacion"
                                placeholder="Ej. Santa Cruz"
                                class="rounded-xs"
                            />
                            <InputError
                                :message="formSucursal.errors.urbanizacion"
                            />
                        </div>
                    </section>
                </div>

                <DialogFooter
                    class="flex-col gap-3 border-t border-border bg-muted/20 px-6 py-3 sm:flex-row sm:items-center sm:justify-between sm:space-x-0"
                >
                    <label
                        class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-foreground"
                    >
                        <input
                            type="checkbox"
                            v-model="formSucursal.es_principal"
                            class="size-4 rounded-none text-primary focus:ring-primary"
                        />
                        <span>Establecer como sucursal principal</span>
                    </label>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-xs"
                            @click="modalSucursalOpen = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            :disabled="formSucursal.processing"
                            class="cursor-pointer rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                        >
                            <Loader2
                                v-if="formSucursal.processing"
                                class="mr-1 size-4 animate-spin"
                            />
                            <Check v-else class="mr-1 size-4" />
                            <span>{{
                                editandoSucursal
                                    ? 'Guardar cambios'
                                    : 'Registrar sede'
                            }}</span>
                        </Button>
                    </div>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- ── CONFIRM DIALOG: Eliminar Sucursal ─────────────────────────────── -->
    <ConfirmDialog
        :open="showDeleteSucursalDialog"
        :title="`¿Eliminar sucursal ${sucursalAEliminar?.nombre}?`"
        description="Se eliminará la sucursal y todas sus series de facturación asociadas. Esta acción no se puede deshacer."
        confirm-label="Sí, Eliminar"
        variant="destructive"
        @update:open="(val) => (showDeleteSucursalDialog = val)"
        @confirm="executeDeleteSucursal"
    />
</template>
