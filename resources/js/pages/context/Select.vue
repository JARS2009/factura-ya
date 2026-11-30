<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Building2,
    Check,
    FileCheck,
    KeyRound,
    LayoutGrid,
    List,
    Loader2,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    RefreshCw,
    Search,
    Shield,
    Star,
    Store,
    Trash2,
    Upload,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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
import type { Empresa } from '@/types/models/empresa';
import type { Sucursal } from '@/types/models/sucursal';

interface Props {
    empresas?: Empresa[];
    userRole?: string | null;
    permissions?: {
        canCreate?: boolean;
        canCreateSucursal?: boolean;
        canEdit?: boolean;
        canDelete?: boolean;
    };
}

const props = withDefaults(defineProps<Props>(), {
    empresas: () => [],
    userRole: null,
    permissions: () => ({
        canCreate: true,
        canCreateSucursal: true,
        canEdit: true,
        canDelete: true,
    }),
});

// Vista Cuadrícula o Lista para empresas y sucursales
const vista = ref<'grid' | 'list'>('grid');
const vistaSucursales = ref<'grid' | 'list'>('grid');

// Búsqueda en tiempo real
const busqueda = ref('');
const busquedaSucursal = ref('');

// Paso actual: 'empresa' o 'sucursal'
const paso = ref<'empresa' | 'sucursal'>('empresa');
const empresaSeleccionada = ref<Empresa | null>(null);
const sucursales = ref<Sucursal[]>([]);
const cargandoSucursales = ref(false);

// Filtrado de empresas según búsqueda
const empresasFiltradas = computed(() => {
    if (!busqueda.value.trim()) {
        return props.empresas;
    }
    const q = busqueda.value.toLowerCase().trim();
    return props.empresas.filter((empresa) => {
        return (
            (empresa.nombre && empresa.nombre.toLowerCase().includes(q)) ||
            (empresa.razon_social &&
                empresa.razon_social.toLowerCase().includes(q)) ||
            (empresa.ruc && empresa.ruc.includes(q)) ||
            (empresa.direccion && empresa.direccion.toLowerCase().includes(q))
        );
    });
});

// Filtrado de sucursales según búsqueda
const sucursalesFiltradas = computed(() => {
    if (!busquedaSucursal.value.trim()) {
        return sucursales.value;
    }
    const q = busquedaSucursal.value.toLowerCase().trim();
    return sucursales.value.filter((sucursal) => {
        return (
            (sucursal.nombre && sucursal.nombre.toLowerCase().includes(q)) ||
            (sucursal.codigo && sucursal.codigo.toLowerCase().includes(q)) ||
            (sucursal.direccion &&
                sucursal.direccion.toLowerCase().includes(q)) ||
            (sucursal.telefono && sucursal.telefono.toLowerCase().includes(q))
        );
    });
});

// ── Form para Selección de Contexto ──────────────────────────────────────────
const formSeleccion = useForm({
    empresa_id: null as number | null,
    sucursal_id: null as number | null,
});

async function ingresarAEmpresa(empresa: Empresa) {
    empresaSeleccionada.value = empresa;
    formSeleccion.empresa_id = empresa.id;
    cargandoSucursales.value = true;
    busquedaSucursal.value = '';

    try {
        const response = await fetch(`/context/sucursales/${empresa.id}`);
        const list: Sucursal[] = await response.json();
        sucursales.value = list;

        // Si solo hay 1 sucursal disponible, ingresar directamente
        if (list.length === 1) {
            seleccionarSucursal(list[0].id);
            return;
        }

        // Si hay múltiples o ninguna, mostrar pantalla de selección de sucursal
        paso.value = 'sucursal';
    } catch {
        sucursales.value = [];
        paso.value = 'sucursal';
    } finally {
        cargandoSucursales.value = false;
    }
}

async function recargarSucursales() {
    if (!empresaSeleccionada.value) return;
    try {
        const response = await fetch(
            `/context/sucursales/${empresaSeleccionada.value.id}`,
        );
        sucursales.value = await response.json();
    } catch {
        sucursales.value = [];
    }
}

function seleccionarSucursal(sucursalId: number) {
    formSeleccion.sucursal_id = sucursalId;
    formSeleccion.post('/context/store');
}

function volverAEmpresas() {
    paso.value = 'empresa';
    empresaSeleccionada.value = null;
    sucursales.value = [];
    busquedaSucursal.value = '';
    formSeleccion.empresa_id = null;
    formSeleccion.sucursal_id = null;
}

// ── MODAL: Crear / Editar Empresa ────────────────────────────────────────────
const modalEmpresaAbierto = ref(false);
const editandoEmpresa = ref<Empresa | null>(null);

const formEmpresa = useForm({
    nombre: '',
    razon_social: '',
    ruc: '',
    direccion: '',
    telefono: '',
    email: '',
    moneda_principal: 'PEN',
    is_active: true,
});

// ── Consulta Online RUC (SUNAT) y Detección de Empresa Eliminada ────────────
const consultandoRuc = ref(false);
const errorRuc = ref('');
const empresaInactivaDetectada = ref<{
    id: number;
    nombre: string;
    razon_social?: string | null;
    ruc: string;
    is_active: boolean;
    is_deleted: boolean;
    estado: string;
} | null>(null);
let rucTimeout: ReturnType<typeof setTimeout>;

const formRestaurarEmpresa = useForm({
    id: null as number | null,
    ruc: '',
    nombre: '',
    razon_social: '',
    direccion: '',
    telefono: '',
    email: '',
});

async function consultarRucOnline(rucParam?: string) {
    const cleanVal = (rucParam || formEmpresa.ruc || '').trim();
    if (cleanVal.length !== 11 || !/^\d+$/.test(cleanVal)) {
        if (cleanVal.length > 0 && cleanVal.length !== 11) {
            errorRuc.value = 'El RUC debe tener 11 dígitos numéricos.';
        }
        return;
    }

    consultandoRuc.value = true;
    errorRuc.value = '';
    empresaInactivaDetectada.value = null;

    try {
        const resp = await fetch(`/api/ruc/${cleanVal}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await resp.json();

        // Verificar si la empresa ya existe en la BD local (activa, inactiva o eliminada)
        if (data.empresa_local && !editandoEmpresa.value) {
            if (
                data.empresa_local.is_deleted ||
                !data.empresa_local.is_active
            ) {
                empresaInactivaDetectada.value = data.empresa_local;
                if (!formEmpresa.nombre && data.empresa_local.nombre) {
                    formEmpresa.nombre = data.empresa_local.nombre;
                }
                if (
                    !formEmpresa.razon_social &&
                    data.empresa_local.razon_social
                ) {
                    formEmpresa.razon_social = data.empresa_local.razon_social;
                }
            } else {
                errorRuc.value = 'Esta empresa ya se encuentra registrada.';
            }
        }

        if (!data.success && data.error && !empresaInactivaDetectada.value) {
            errorRuc.value =
                data.error || 'No se encontraron datos para el RUC.';
            return;
        }

        if (data.razon_social) {
            formEmpresa.razon_social = data.razon_social;
            if (!formEmpresa.nombre || formEmpresa.nombre.trim() === '') {
                formEmpresa.nombre = data.razon_social;
            }
        }

        if (data.direccion) {
            formEmpresa.direccion = data.direccion;
        }
    } catch {
        errorRuc.value = 'Error de conexión al consultar el RUC.';
    } finally {
        consultandoRuc.value = false;
    }
}

watch(
    () => formEmpresa.ruc,
    (val) => {
        clearTimeout(rucTimeout);
        errorRuc.value = '';
        empresaInactivaDetectada.value = null;
        const cleanVal = (val || '').trim();
        if (cleanVal.length === 11 && /^\d+$/.test(cleanVal)) {
            rucTimeout = setTimeout(() => {
                consultarRucOnline(cleanVal);
            }, 300);
        }
    },
);

function abrirModalCrear() {
    editandoEmpresa.value = null;
    empresaInactivaDetectada.value = null;
    formEmpresa.reset();
    formEmpresa.clearErrors();
    errorRuc.value = '';
    formEmpresa.moneda_principal = 'PEN';
    formEmpresa.is_active = true;
    modalEmpresaAbierto.value = true;
}

function abrirModalEditar(empresa: Empresa) {
    editandoEmpresa.value = empresa;
    empresaInactivaDetectada.value = null;
    formEmpresa.clearErrors();
    errorRuc.value = '';
    formEmpresa.nombre = empresa.nombre;
    formEmpresa.razon_social = empresa.razon_social || '';
    formEmpresa.ruc = empresa.ruc;
    formEmpresa.direccion = empresa.direccion || '';
    formEmpresa.telefono = empresa.telefono || '';
    formEmpresa.email = empresa.email || '';
    formEmpresa.moneda_principal = empresa.moneda_principal || 'PEN';
    formEmpresa.is_active = empresa.is_active;
    modalEmpresaAbierto.value = true;
}

function restablecerEmpresa() {
    if (!empresaInactivaDetectada.value && !formEmpresa.ruc) return;

    formRestaurarEmpresa.id = empresaInactivaDetectada.value?.id || null;
    formRestaurarEmpresa.ruc = formEmpresa.ruc;
    formRestaurarEmpresa.nombre = formEmpresa.nombre;
    formRestaurarEmpresa.razon_social = formEmpresa.razon_social;
    formRestaurarEmpresa.direccion = formEmpresa.direccion;
    formRestaurarEmpresa.telefono = formEmpresa.telefono;
    formRestaurarEmpresa.email = formEmpresa.email;

    formRestaurarEmpresa.post('/empresas/restaurar', {
        headers: { 'X-Context-Select': 'true' },
        preserveScroll: true,
        onSuccess: () => {
            modalEmpresaAbierto.value = false;
            empresaInactivaDetectada.value = null;
            formEmpresa.reset();
        },
    });
}

function guardarEmpresa() {
    if (editandoEmpresa.value) {
        formEmpresa.put(`/empresas/${editandoEmpresa.value.id}`, {
            headers: { 'X-Context-Select': 'true' },
            preserveScroll: true,
            onSuccess: () => {
                modalEmpresaAbierto.value = false;
                formEmpresa.reset();
            },
        });
    } else {
        formEmpresa.post('/empresas', {
            headers: { 'X-Context-Select': 'true' },
            preserveScroll: true,
            onSuccess: () => {
                modalEmpresaAbierto.value = false;
                empresaInactivaDetectada.value = null;
                formEmpresa.reset();
            },
        });
    }
}

// ── MODAL: Configuración Completa de Empresa (configuracion_empresa) ─────────
const modalConfigAbierto = ref(false);
const empresaConfig = ref<Empresa | null>(null);
const archivoCertificadoNombre = ref('');

const formConfig = useForm({
    sol_usuario: '',
    sol_clave: '',
    certificado: null as File | null,
    certificado_password: '',
    tipo_envio: 'beta',
    fe_activo: true,
    guia_activo: false,
    igv: '18.00',
    tipo_documento_emisor: '6',
});

function abrirModalConfig(empresa: Empresa) {
    empresaConfig.value = empresa;
    archivoCertificadoNombre.value = '';
    formConfig.clearErrors();
    formConfig.sol_usuario = empresa.configuracion?.sol_usuario || '';
    formConfig.sol_clave = '';
    formConfig.certificado = null;
    formConfig.certificado_password = '';
    formConfig.tipo_envio = empresa.configuracion?.tipo_envio || 'beta';
    formConfig.fe_activo = empresa.configuracion
        ? empresa.configuracion.fe_activo
        : false;
    formConfig.guia_activo = empresa.configuracion
        ? empresa.configuracion.guia_activo
        : false;
    formConfig.igv = empresa.configuracion?.igv || '18.00';
    formConfig.tipo_documento_emisor =
        empresa.configuracion?.tipo_documento_emisor || '6';
    modalConfigAbierto.value = true;
}

function onFileChange(event: Event) {
    const target = event.target as HTMLInputElement;
    if (target.files && target.files[0]) {
        formConfig.certificado = target.files[0];
        archivoCertificadoNombre.value = target.files[0].name;
    }
}

function guardarConfiguracion() {
    if (!empresaConfig.value) return;
    formConfig.post(`/empresas/${empresaConfig.value.id}/configuracion`, {
        headers: { 'X-Context-Select': 'true' },
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            modalConfigAbierto.value = false;
        },
    });
}

// ── MODAL: Eliminar Empresa ──────────────────────────────────────────────────
const modalEliminarAbierto = ref(false);
const empresaAEliminar = ref<Empresa | null>(null);
const formEliminar = useForm({});

function confirmarEliminar(empresa: Empresa) {
    empresaAEliminar.value = empresa;
    modalEliminarAbierto.value = true;
}

function ejecutarEliminar() {
    if (!empresaAEliminar.value) return;
    formEliminar.delete(`/empresas/${empresaAEliminar.value.id}`, {
        headers: { 'X-Context-Select': 'true' },
        preserveScroll: true,
        onSuccess: () => {
            modalEliminarAbierto.value = false;
            empresaAEliminar.value = null;
        },
    });
}

// ── MODAL: Crear / Editar Sucursal ───────────────────────────────────────────
const modalSucursalAbierto = ref(false);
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
    empresa_id: null as number | null,
    codigo: '',
    nombre: '',
    direccion: '',
    telefono: '',
    email: '',
    es_principal: false,
    is_active: true,
});

const formRestaurarSucursal = useForm({
    id: null as number | null,
    empresa_id: null as number | null,
    codigo: '',
    nombre: '',
    direccion: '',
    telefono: '',
    email: '',
    es_principal: false,
});

async function verificarCodigoSucursal() {
    if (
        !empresaSeleccionada.value ||
        !formSucursal.codigo ||
        editandoSucursal.value
    ) {
        sucursalInactivaDetectada.value = null;
        return;
    }
    const cleanCode = formSucursal.codigo.trim();
    if (!cleanCode) return;

    consultandoSucursal.value = true;
    try {
        const res = await fetch(
            `/api/sucursales/verificar?empresa_id=${empresaSeleccionada.value.id}&codigo=${encodeURIComponent(cleanCode)}`,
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

function abrirModalCrearSucursal() {
    if (!empresaSeleccionada.value) return;
    editandoSucursal.value = null;
    sucursalInactivaDetectada.value = null;
    formSucursal.reset();
    formSucursal.clearErrors();
    formSucursal.empresa_id = empresaSeleccionada.value.id;
    formSucursal.is_active = true;
    formSucursal.es_principal = sucursales.value.length === 0;
    modalSucursalAbierto.value = true;
}

function abrirModalEditarSucursal(sucursal: Sucursal) {
    editandoSucursal.value = sucursal;
    sucursalInactivaDetectada.value = null;
    formSucursal.clearErrors();
    formSucursal.empresa_id = sucursal.empresa_id;
    formSucursal.codigo = sucursal.codigo || '';
    formSucursal.nombre = sucursal.nombre;
    formSucursal.direccion = sucursal.direccion || '';
    formSucursal.telefono = sucursal.telefono || '';
    formSucursal.email = sucursal.email || '';
    formSucursal.es_principal = sucursal.es_principal;
    formSucursal.is_active = sucursal.is_active;
    modalSucursalAbierto.value = true;
}

function restablecerSucursal() {
    if (!sucursalInactivaDetectada.value && !formSucursal.codigo) return;

    formRestaurarSucursal.id = sucursalInactivaDetectada.value?.id || null;
    formRestaurarSucursal.empresa_id = formSucursal.empresa_id;
    formRestaurarSucursal.codigo = formSucursal.codigo;
    formRestaurarSucursal.nombre = formSucursal.nombre;
    formRestaurarSucursal.direccion = formSucursal.direccion;
    formRestaurarSucursal.telefono = formSucursal.telefono;
    formRestaurarSucursal.email = formSucursal.email;
    formRestaurarSucursal.es_principal = formSucursal.es_principal;

    formRestaurarSucursal.post('/sucursales/restaurar', {
        headers: { 'X-Context-Select': 'true' },
        preserveScroll: true,
        onSuccess: () => {
            modalSucursalAbierto.value = false;
            sucursalInactivaDetectada.value = null;
            formSucursal.reset();
            recargarSucursales();
        },
    });
}

function guardarSucursal() {
    if (editandoSucursal.value) {
        formSucursal.put(`/sucursales/${editandoSucursal.value.id}`, {
            headers: { 'X-Context-Select': 'true' },
            preserveScroll: true,
            onSuccess: () => {
                modalSucursalAbierto.value = false;
                formSucursal.reset();
                recargarSucursales();
            },
        });
    } else {
        formSucursal.post('/sucursales', {
            headers: { 'X-Context-Select': 'true' },
            preserveScroll: true,
            onSuccess: () => {
                modalSucursalAbierto.value = false;
                sucursalInactivaDetectada.value = null;
                formSucursal.reset();
                recargarSucursales();
            },
        });
    }
}

// ── MODAL: Eliminar Sucursal ─────────────────────────────────────────────────
const modalEliminarSucursalAbierto = ref(false);
const sucursalAEliminar = ref<Sucursal | null>(null);
const formEliminarSucursal = useForm({});

function confirmarEliminarSucursal(sucursal: Sucursal) {
    sucursalAEliminar.value = sucursal;
    modalEliminarSucursalAbierto.value = true;
}

function ejecutarEliminarSucursal() {
    if (!sucursalAEliminar.value) return;
    formEliminarSucursal.delete(`/sucursales/${sucursalAEliminar.value.id}`, {
        headers: { 'X-Context-Select': 'true' },
        preserveScroll: true,
        onSuccess: () => {
            modalEliminarSucursalAbierto.value = false;
            sucursalAEliminar.value = null;
            recargarSucursales();
        },
    });
}
</script>

<template>
    <Head
        :title="
            paso === 'empresa' ? 'Seleccionar Empresa' : 'Seleccionar Sucursal'
        "
    />

    <div
        class="min-h-screen bg-background px-4 py-12 text-foreground sm:px-6 lg:px-8"
    >
        <div class="mx-auto max-w-6xl space-y-8">
            <!-- Encabezado Principal -->
            <div class="space-y-2 text-center">
                <h1
                    class="text-3xl font-extrabold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50"
                >
                    {{
                        paso === 'empresa'
                            ? 'Selecciona una empresa'
                            : 'Selecciona una sucursal'
                    }}
                </h1>
                <p
                    class="mx-auto max-w-lg text-sm text-zinc-500 sm:text-base dark:text-zinc-400"
                >
                    {{
                        paso === 'empresa'
                            ? 'Elige la empresa con la que deseas trabajar hoy'
                            : `Sucursales disponibles para ${empresaSeleccionada?.nombre || 'la empresa seleccionada'}`
                    }}
                </p>
            </div>

            <!-- PASO 1: Listado y Gestión de Empresas -->
            <template v-if="paso === 'empresa'">
                <!-- Barra de Búsqueda, Botón Crear y Toggle Grid/List -->
                <div
                    class="flex flex-col items-stretch justify-between gap-3 sm:flex-row sm:items-center"
                >
                    <!-- Input de búsqueda -->
                    <div class="relative flex-1">
                        <Search
                            class="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-zinc-400"
                        />
                        <input
                            v-model="busqueda"
                            type="text"
                            placeholder="Buscar por RUC o Razón Social..."
                            class="w-full rounded-xs border border-zinc-200 bg-white py-2.5 pr-4 pl-10 text-sm text-zinc-900 placeholder-zinc-400 shadow-2xs transition-all focus:ring-2 focus:ring-primary focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100"
                        />
                        <button
                            v-if="busqueda"
                            type="button"
                            class="absolute top-1/2 right-3 -translate-y-1/2 cursor-pointer text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200"
                            @click="busqueda = ''"
                        >
                            <X class="size-4" />
                        </button>
                    </div>

                    <!-- Acciones derecha: Agregar Empresa + Selector de Vista -->
                    <div class="flex shrink-0 items-center gap-2.5">
                        <button
                            v-if="permissions.canCreate"
                            type="button"
                            class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xs bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground shadow-xs transition-all hover:bg-primary/90"
                            @click="abrirModalCrear"
                        >
                            <Plus class="size-4 stroke-[2.5]" />
                            <span>Agregar Empresa</span>
                        </button>

                        <!-- Botones Selector Grid / List -->
                        <div
                            class="flex items-center rounded-xs border border-zinc-200 bg-white p-1 shadow-2xs dark:border-zinc-800 dark:bg-zinc-900"
                        >
                            <button
                                type="button"
                                class="flex size-8 cursor-pointer items-center justify-center rounded-xs transition-colors"
                                :class="
                                    vista === 'grid'
                                        ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'
                                        : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200'
                                "
                                title="Vista Cuadrícula"
                                @click="vista = 'grid'"
                            >
                                <LayoutGrid class="size-4" />
                            </button>
                            <button
                                type="button"
                                class="flex size-8 cursor-pointer items-center justify-center rounded-xs transition-colors"
                                :class="
                                    vista === 'list'
                                        ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'
                                        : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200'
                                "
                                title="Vista Lista"
                                @click="vista = 'list'"
                            >
                                <List class="size-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Estado Vacío por Búsqueda -->
                <div
                    v-if="empresasFiltradas.length === 0 && empresas.length > 0"
                    class="space-y-3 rounded-xs border border-dashed border-zinc-300 bg-white p-12 text-center dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <Search class="mx-auto size-8 text-zinc-400" />
                    <h3
                        class="text-base font-semibold text-zinc-900 dark:text-zinc-100"
                    >
                        No se encontraron resultados
                    </h3>
                    <p class="mx-auto max-w-sm text-sm text-zinc-500">
                        No hay ninguna empresa que coincida con el término
                        "<span
                            class="font-medium text-zinc-800 dark:text-zinc-200"
                            >{{ busqueda }}</span
                        >".
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        class="cursor-pointer rounded-xs"
                        @click="busqueda = ''"
                        >Limpiar filtro</Button
                    >
                </div>

                <!-- Estado Inicial Vacío (Sin empresas) -->
                <div
                    v-else-if="empresas.length === 0"
                    class="space-y-4 rounded-xs border border-dashed border-zinc-300 bg-white p-12 text-center dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div
                        class="mx-auto flex size-12 items-center justify-center rounded-xs bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                    >
                        <Building2 class="size-6" />
                    </div>
                    <div class="space-y-1">
                        <h3
                            class="text-lg font-semibold text-zinc-900 dark:text-zinc-100"
                        >
                            No hay empresas registradas
                        </h3>
                        <p class="mx-auto max-w-md text-sm text-zinc-500">
                            Comienza registrando tu primera empresa para
                            configurar sus sucursales y empezar a facturar.
                        </p>
                    </div>
                    <Button
                        v-if="permissions.canCreate"
                        class="cursor-pointer gap-2 rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                        @click="abrirModalCrear"
                    >
                        <Plus class="size-4" />
                        <span>Registrar Primera Empresa</span>
                    </Button>
                </div>

                <!-- ── VISTA CUADRÍCULA (GRID) ─────────────────────────────────── -->
                <div
                    v-else-if="vista === 'grid'"
                    class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3"
                >
                    <div
                        v-for="empresa in empresasFiltradas"
                        :key="empresa.id"
                        class="group flex flex-col justify-between rounded-xs border border-zinc-200/90 bg-white p-5 shadow-xs transition-all hover:border-zinc-300 hover:shadow-md dark:border-zinc-800/90 dark:bg-zinc-900 dark:hover:border-zinc-700"
                    >
                        <!-- Parte Superior de la Tarjeta -->
                        <div class="space-y-3.5">
                            <!-- Fila de Icono y Badges / Acciones -->
                            <div class="flex items-start justify-between gap-2">
                                <!-- Icono / Logo de la Empresa -->
                                <div
                                    class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xs border border-zinc-200/60 bg-zinc-100 text-zinc-600 dark:border-zinc-700/60 dark:bg-zinc-800 dark:text-zinc-300"
                                >
                                    <img
                                        v-if="empresa.logo_url"
                                        :src="empresa.logo_url"
                                        :alt="empresa.nombre"
                                        class="size-full object-cover"
                                    />
                                    <Building2 v-else class="size-5" />
                                </div>

                                <!-- Badge de Estado + Botones de Editar y Eliminar -->
                                <div class="flex items-center gap-1.5">
                                    <!-- Badge Configurado -->
                                    <span
                                        v-if="
                                            empresa.configuracion?.fe_activo ||
                                            empresa.configuracion?.sol_usuario
                                        "
                                        class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold tracking-wider text-emerald-700 uppercase dark:border-emerald-800/60 dark:bg-emerald-950/50 dark:text-emerald-300"
                                    >
                                        <Check class="size-3 stroke-[3]" />
                                        <span>Configurado</span>
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 rounded-xs border border-zinc-200 bg-zinc-100 px-2.5 py-0.5 text-[11px] font-bold tracking-wider text-zinc-500 uppercase dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400"
                                    >
                                        <span>Pendiente</span>
                                    </span>

                                    <!-- Botón Editar -->
                                    <button
                                        v-if="permissions.canEdit"
                                        type="button"
                                        class="flex size-7 cursor-pointer items-center justify-center rounded-xs text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                        title="Editar empresa"
                                        @click="abrirModalEditar(empresa)"
                                    >
                                        <Pencil class="size-3.5" />
                                    </button>

                                    <!-- Botón Eliminar -->
                                    <button
                                        v-if="permissions.canDelete"
                                        type="button"
                                        class="flex size-7 cursor-pointer items-center justify-center rounded-xs text-zinc-400 transition-colors hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/30 dark:hover:text-rose-400"
                                        title="Eliminar empresa"
                                        @click="confirmarEliminar(empresa)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>
                            </div>

                            <!-- Nombre Comercial y Razón Social -->
                            <div
                                class="flex min-h-[44px] flex-col justify-center"
                            >
                                <h3
                                    class="line-clamp-2 text-sm leading-snug font-bold tracking-tight text-zinc-900 uppercase sm:text-base dark:text-zinc-100"
                                >
                                    {{ empresa.nombre }}
                                </h3>
                                <p
                                    v-if="
                                        empresa.razon_social &&
                                        empresa.razon_social !== empresa.nombre
                                    "
                                    class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    {{ empresa.razon_social }}
                                </p>
                            </div>

                            <!-- Chip de RUC -->
                            <div
                                class="flex flex-wrap items-center gap-2 pt-0.5"
                            >
                                <span
                                    class="inline-block rounded-xs bg-zinc-100 px-2.5 py-1 font-mono text-xs font-medium text-zinc-600 dark:bg-zinc-800/80 dark:text-zinc-300"
                                >
                                    RUC: {{ empresa.ruc }}
                                </span>
                            </div>

                            <!-- Dirección y Teléfono reales (si existen) -->
                            <div
                                v-if="empresa.direccion || empresa.telefono"
                                class="space-y-1 pt-1 text-xs text-zinc-400 dark:text-zinc-500"
                            >
                                <p
                                    v-if="empresa.direccion"
                                    class="flex items-center gap-1.5 truncate"
                                >
                                    <MapPin class="size-3.5 shrink-0" />
                                    <span class="truncate">{{
                                        empresa.direccion
                                    }}</span>
                                </p>
                                <p
                                    v-if="empresa.telefono"
                                    class="flex items-center gap-1.5"
                                >
                                    <Phone class="size-3.5 shrink-0" />
                                    <span>{{ empresa.telefono }}</span>
                                </p>
                            </div>
                        </div>

                        <!-- Botones de Acción Inferiores -->
                        <div
                            class="mt-5 flex items-center gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800/60"
                        >
                            <!-- Botón Ingresar -->
                            <button
                                type="button"
                                class="inline-flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-xs bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground shadow-xs transition-all hover:bg-primary/90 disabled:opacity-50"
                                :disabled="
                                    formSeleccion.processing ||
                                    cargandoSucursales
                                "
                                @click="ingresarAEmpresa(empresa)"
                            >
                                <span>Ingresar</span>
                                <ArrowRight class="size-4" />
                            </button>

                            <!-- Botón Configuración Empresa / SUNAT (Llave) -->
                            <button
                                type="button"
                                class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-xs border border-amber-200/90 bg-amber-50/60 text-amber-600 shadow-2xs transition-colors hover:bg-amber-100/80 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-400 dark:hover:bg-amber-900/50"
                                title="Configuración de Empresa / Facturación SUNAT"
                                @click="abrirModalConfig(empresa)"
                            >
                                <KeyRound class="size-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ── VISTA LISTA (TABLE / ROWS) ──────────────────────────────── -->
                <div v-else-if="vista === 'list'" class="space-y-3">
                    <div
                        v-for="empresa in empresasFiltradas"
                        :key="empresa.id"
                        class="flex flex-col items-start justify-between gap-4 rounded-xs border border-zinc-200/90 bg-white p-4 shadow-xs transition-all hover:shadow-md sm:flex-row sm:items-center dark:border-zinc-800/90 dark:bg-zinc-900"
                    >
                        <div class="flex min-w-0 flex-1 items-center gap-3.5">
                            <div
                                class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xs border border-zinc-200/60 bg-zinc-100 text-zinc-600 dark:border-zinc-700/60 dark:bg-zinc-800 dark:text-zinc-300"
                            >
                                <img
                                    v-if="empresa.logo_url"
                                    :src="empresa.logo_url"
                                    :alt="empresa.nombre"
                                    class="size-full object-cover"
                                />
                                <Building2 v-else class="size-5" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3
                                        class="truncate text-sm font-bold text-zinc-900 uppercase sm:text-base dark:text-zinc-100"
                                    >
                                        {{ empresa.nombre }}
                                    </h3>
                                    <span
                                        class="rounded-xs bg-zinc-100 px-2 py-0.5 font-mono text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                    >
                                        RUC: {{ empresa.ruc }}
                                    </span>
                                    <span
                                        v-if="
                                            empresa.configuracion?.fe_activo ||
                                            empresa.configuracion?.sol_usuario
                                        "
                                        class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2 py-0.5 text-[11px] font-bold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/50 dark:text-emerald-300"
                                    >
                                        <Check class="size-3 stroke-[3]" />
                                        Configurado
                                    </span>
                                </div>

                                <div
                                    class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-400 dark:text-zinc-500"
                                >
                                    <span
                                        v-if="empresa.razon_social"
                                        class="max-w-xs truncate"
                                    >
                                        {{ empresa.razon_social }}
                                    </span>
                                    <span
                                        v-if="empresa.direccion"
                                        class="inline-flex max-w-xs items-center gap-1 truncate"
                                    >
                                        <MapPin class="size-3" />
                                        {{ empresa.direccion }}
                                    </span>
                                    <span
                                        v-if="empresa.telefono"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Phone class="size-3" />
                                        {{ empresa.telefono }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Acciones de Fila -->
                        <div
                            class="flex w-full shrink-0 items-center justify-end gap-2 sm:w-auto"
                        >
                            <button
                                v-if="permissions.canEdit"
                                type="button"
                                class="flex size-9 cursor-pointer items-center justify-center rounded-xs border border-zinc-200 text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-800 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                title="Editar"
                                @click="abrirModalEditar(empresa)"
                            >
                                <Pencil class="size-4" />
                            </button>

                            <button
                                v-if="permissions.canDelete"
                                type="button"
                                class="flex size-9 cursor-pointer items-center justify-center rounded-xs border border-zinc-200 text-zinc-500 transition hover:bg-rose-50 hover:text-rose-600 dark:border-zinc-800 dark:hover:bg-rose-950/30"
                                title="Eliminar"
                                @click="confirmarEliminar(empresa)"
                            >
                                <Trash2 class="size-4" />
                            </button>

                            <button
                                type="button"
                                class="flex size-9 cursor-pointer items-center justify-center rounded-xs border border-amber-200 bg-amber-50/60 text-amber-600 transition hover:bg-amber-100 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-400"
                                title="Configuración de Empresa / Facturación"
                                @click="abrirModalConfig(empresa)"
                            >
                                <KeyRound class="size-4" />
                            </button>

                            <button
                                type="button"
                                class="inline-flex cursor-pointer items-center gap-2 rounded-xs bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90 disabled:opacity-50 sm:text-sm"
                                :disabled="
                                    formSeleccion.processing ||
                                    cargandoSucursales
                                "
                                @click="ingresarAEmpresa(empresa)"
                            >
                                <span>Ingresar</span>
                                <ArrowRight class="size-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- ── PASO 2: Listado y Gestión de Sucursales (Estilo Funcional) ────── -->
            <template v-if="paso === 'sucursal'">
                <div class="space-y-6">
                    <!-- Fila Superior: Botón Volver y Resumen de Empresa Activa -->
                    <div
                        class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center"
                    >
                        <button
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-xs border border-zinc-200 bg-white px-3.5 py-2 text-xs font-semibold text-zinc-500 shadow-2xs transition-colors hover:text-zinc-900 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:text-zinc-100"
                            @click="volverAEmpresas"
                        >
                            <ArrowLeft class="size-4" />
                            <span>Volver a la selección de empresas</span>
                        </button>

                        <!-- Tarjeta resumen de Empresa Seleccionada -->
                        <div
                            class="flex items-center gap-3 rounded-xs border border-zinc-200/90 bg-white px-4 py-2 shadow-2xs dark:border-zinc-800/90 dark:bg-zinc-900"
                        >
                            <div
                                class="flex size-7 shrink-0 items-center justify-center rounded-xs bg-primary text-primary-foreground"
                            >
                                <Building2 class="size-3.5" />
                            </div>
                            <div class="min-w-0">
                                <p
                                    class="truncate text-xs font-bold text-zinc-900 sm:text-sm dark:text-zinc-100"
                                >
                                    {{ empresaSeleccionada?.nombre }}
                                </p>
                                <p class="font-mono text-[11px] text-zinc-400">
                                    RUC: {{ empresaSeleccionada?.ruc }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Barra de Búsqueda de Sucursales y Acciones -->
                    <div
                        class="flex flex-col items-stretch justify-between gap-3 sm:flex-row sm:items-center"
                    >
                        <!-- Input de Búsqueda de Sucursales -->
                        <div class="relative flex-1">
                            <Search
                                class="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-zinc-400"
                            />
                            <input
                                v-model="busquedaSucursal"
                                type="text"
                                placeholder="Buscar sucursal por nombre, código o dirección..."
                                class="w-full rounded-xs border border-zinc-200 bg-white py-2.5 pr-4 pl-10 text-sm text-zinc-900 placeholder-zinc-400 shadow-2xs transition-all focus:ring-2 focus:ring-primary focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100"
                            />
                            <button
                                v-if="busquedaSucursal"
                                type="button"
                                class="absolute top-1/2 right-3 -translate-y-1/2 cursor-pointer text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200"
                                @click="busquedaSucursal = ''"
                            >
                                <X class="size-4" />
                            </button>
                        </div>

                        <!-- Acciones: Agregar Sucursal + Toggle Grid/List -->
                        <div class="flex shrink-0 items-center gap-2.5">
                            <button
                                v-if="permissions.canCreateSucursal"
                                type="button"
                                class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xs bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground shadow-xs transition-all hover:bg-primary/90"
                                @click="abrirModalCrearSucursal"
                            >
                                <Plus class="size-4 stroke-[2.5]" />
                                <span>Agregar Sucursal</span>
                            </button>

                            <!-- Selector Grid / List para Sucursales -->
                            <div
                                class="flex items-center rounded-xs border border-zinc-200 bg-white p-1 shadow-2xs dark:border-zinc-800 dark:bg-zinc-900"
                            >
                                <button
                                    type="button"
                                    class="flex size-8 cursor-pointer items-center justify-center rounded-xs transition-colors"
                                    :class="
                                        vistaSucursales === 'grid'
                                            ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200'
                                    "
                                    title="Vista Cuadrícula"
                                    @click="vistaSucursales = 'grid'"
                                >
                                    <LayoutGrid class="size-4" />
                                </button>
                                <button
                                    type="button"
                                    class="flex size-8 cursor-pointer items-center justify-center rounded-xs transition-colors"
                                    :class="
                                        vistaSucursales === 'list'
                                            ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200'
                                    "
                                    title="Vista Lista"
                                    @click="vistaSucursales = 'list'"
                                >
                                    <List class="size-4" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Estado Cargando -->
                    <div
                        v-if="cargandoSucursales"
                        class="space-y-3 rounded-xs border border-zinc-200 bg-white p-12 text-center dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <Loader2
                            class="mx-auto size-8 animate-spin text-zinc-900 dark:text-zinc-100"
                        />
                        <p class="text-sm text-zinc-500">
                            Cargando sucursales disponibles...
                        </p>
                    </div>

                    <!-- Estado Sin Sucursales por Búsqueda -->
                    <div
                        v-else-if="
                            sucursalesFiltradas.length === 0 &&
                            sucursales.length > 0
                        "
                        class="space-y-3 rounded-xs border border-dashed border-zinc-300 bg-white p-12 text-center dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <Search class="mx-auto size-8 text-zinc-400" />
                        <h3
                            class="text-base font-semibold text-zinc-900 dark:text-zinc-100"
                        >
                            No se encontraron sucursales
                        </h3>
                        <p class="mx-auto max-w-sm text-sm text-zinc-500">
                            Ninguna sucursal coincide con el término "<span
                                class="font-medium text-zinc-800 dark:text-zinc-200"
                                >{{ busquedaSucursal }}</span
                            >".
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            class="cursor-pointer rounded-xs"
                            @click="busquedaSucursal = ''"
                            >Limpiar filtro</Button
                        >
                    </div>

                    <!-- Sin Sucursales Registradas -->
                    <div
                        v-else-if="sucursales.length === 0"
                        class="space-y-4 rounded-xs border border-dashed border-zinc-300 bg-white p-12 text-center dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <div
                            class="mx-auto flex size-12 items-center justify-center rounded-xs bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                        >
                            <Store class="size-6" />
                        </div>
                        <div class="space-y-1">
                            <h3
                                class="text-lg font-semibold text-zinc-900 dark:text-zinc-100"
                            >
                                Esta empresa no tiene sucursales activas
                            </h3>
                            <p class="mx-auto max-w-md text-sm text-zinc-500">
                                Agrega una sucursal para poder ingresar y
                                comenzar a operar las mesas, pedidos y caja.
                            </p>
                        </div>
                        <Button
                            v-if="permissions.canCreateSucursal"
                            class="cursor-pointer gap-2 rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                            @click="abrirModalCrearSucursal"
                        >
                            <Plus class="size-4" />
                            <span>Crear Primera Sucursal</span>
                        </Button>
                    </div>

                    <!-- ── SUCURSALES: VISTA CUADRÍCULA (GRID) ───────────────────── -->
                    <div
                        v-else-if="vistaSucursales === 'grid'"
                        class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <div
                            v-for="sucursal in sucursalesFiltradas"
                            :key="sucursal.id"
                            class="group flex flex-col justify-between rounded-xs border border-zinc-200/90 bg-white p-5 shadow-xs transition-all hover:border-zinc-300 hover:shadow-md dark:border-zinc-800/90 dark:bg-zinc-900 dark:hover:border-zinc-700"
                        >
                            <!-- Parte Superior de la Tarjeta de Sucursal -->
                            <div class="space-y-3.5">
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <!-- Icono de Sucursal / Local -->
                                    <div
                                        class="flex size-11 shrink-0 items-center justify-center rounded-xs border border-emerald-200/60 bg-emerald-500/10 text-emerald-600 dark:border-emerald-900/40 dark:text-emerald-400"
                                    >
                                        <Store class="size-5" />
                                    </div>

                                    <!-- Badges y Botones de Edición -->
                                    <div class="flex items-center gap-1.5">
                                        <!-- Badge Principal -->
                                        <span
                                            v-if="sucursal.es_principal"
                                            class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/50 dark:text-emerald-300"
                                        >
                                            <Star
                                                class="size-3 fill-emerald-600 dark:fill-emerald-400"
                                            />
                                            <span>Principal</span>
                                        </span>

                                        <!-- Botón Editar Sucursal -->
                                        <button
                                            v-if="permissions.canEdit"
                                            type="button"
                                            class="flex size-7 cursor-pointer items-center justify-center rounded-xs text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                            title="Editar sucursal"
                                            @click="
                                                abrirModalEditarSucursal(
                                                    sucursal,
                                                )
                                            "
                                        >
                                            <Pencil class="size-3.5" />
                                        </button>

                                        <!-- Botón Eliminar Sucursal (si no es principal) -->
                                        <button
                                            v-if="
                                                permissions.canDelete &&
                                                !sucursal.es_principal
                                            "
                                            type="button"
                                            class="flex size-7 cursor-pointer items-center justify-center rounded-xs text-zinc-400 transition-colors hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/30 dark:hover:text-rose-400"
                                            title="Eliminar sucursal"
                                            @click="
                                                confirmarEliminarSucursal(
                                                    sucursal,
                                                )
                                            "
                                        >
                                            <Trash2 class="size-3.5" />
                                        </button>
                                    </div>
                                </div>

                                <!-- Nombre de la Sucursal y Código -->
                                <div
                                    class="flex min-h-[44px] flex-col justify-center"
                                >
                                    <h3
                                        class="line-clamp-2 text-sm leading-snug font-bold tracking-tight text-zinc-900 uppercase sm:text-base dark:text-zinc-100"
                                    >
                                        {{ sucursal.nombre }}
                                    </h3>
                                    <div class="pt-1">
                                        <span
                                            v-if="sucursal.codigo"
                                            class="inline-block rounded-xs bg-zinc-100 px-2 py-0.5 font-mono text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                        >
                                            Cód: {{ sucursal.codigo }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Dirección y Teléfono de Sucursal -->
                                <div
                                    v-if="
                                        sucursal.direccion ||
                                        sucursal.telefono ||
                                        sucursal.email
                                    "
                                    class="space-y-1 pt-1 text-xs text-zinc-400 dark:text-zinc-500"
                                >
                                    <p
                                        v-if="sucursal.direccion"
                                        class="flex items-center gap-1.5 truncate"
                                    >
                                        <MapPin class="size-3.5 shrink-0" />
                                        <span class="truncate">{{
                                            sucursal.direccion
                                        }}</span>
                                    </p>
                                    <p
                                        v-if="sucursal.telefono"
                                        class="flex items-center gap-1.5"
                                    >
                                        <Phone class="size-3.5 shrink-0" />
                                        <span>{{ sucursal.telefono }}</span>
                                    </p>
                                    <p
                                        v-if="sucursal.email"
                                        class="flex items-center gap-1.5 truncate"
                                    >
                                        <Mail class="size-3.5 shrink-0" />
                                        <span class="truncate">{{
                                            sucursal.email
                                        }}</span>
                                    </p>
                                </div>
                            </div>

                            <!-- Botón de Ingreso a la Sucursal -->
                            <div
                                class="mt-5 border-t border-zinc-100 pt-3 dark:border-zinc-800/60"
                            >
                                <button
                                    type="button"
                                    class="inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-xs bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground shadow-xs transition-all hover:bg-primary/90 disabled:opacity-50"
                                    :disabled="formSeleccion.processing"
                                    @click="seleccionarSucursal(sucursal.id)"
                                >
                                    <span>Ingresar a esta Sucursal</span>
                                    <ArrowRight class="size-4" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- ── SUCURSALES: VISTA LISTA (ROWS) ────────────────────────── -->
                    <div
                        v-else-if="vistaSucursales === 'list'"
                        class="space-y-3"
                    >
                        <div
                            v-for="sucursal in sucursalesFiltradas"
                            :key="sucursal.id"
                            class="flex flex-col items-start justify-between gap-4 rounded-xs border border-zinc-200/90 bg-white p-4 shadow-xs transition-all hover:shadow-md sm:flex-row sm:items-center dark:border-zinc-800/90 dark:bg-zinc-900"
                        >
                            <div
                                class="flex min-w-0 flex-1 items-center gap-3.5"
                            >
                                <div
                                    class="flex size-11 shrink-0 items-center justify-center rounded-xs border border-emerald-200/60 bg-emerald-500/10 text-emerald-600 dark:border-emerald-900/40 dark:text-emerald-400"
                                >
                                    <Store class="size-5" />
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <h3
                                            class="truncate text-sm font-bold text-zinc-900 uppercase sm:text-base dark:text-zinc-100"
                                        >
                                            {{ sucursal.nombre }}
                                        </h3>
                                        <span
                                            v-if="sucursal.codigo"
                                            class="rounded-xs bg-zinc-100 px-2 py-0.5 font-mono text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                        >
                                            Cód: {{ sucursal.codigo }}
                                        </span>
                                        <span
                                            v-if="sucursal.es_principal"
                                            class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/50 dark:text-emerald-300"
                                        >
                                            <Star
                                                class="size-3 fill-emerald-600 dark:fill-emerald-400"
                                            />
                                            Principal
                                        </span>
                                    </div>

                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-400 dark:text-zinc-500"
                                    >
                                        <span
                                            v-if="sucursal.direccion"
                                            class="inline-flex max-w-xs items-center gap-1 truncate"
                                        >
                                            <MapPin class="size-3" />
                                            {{ sucursal.direccion }}
                                        </span>
                                        <span
                                            v-if="sucursal.telefono"
                                            class="inline-flex items-center gap-1"
                                        >
                                            <Phone class="size-3" />
                                            {{ sucursal.telefono }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Acciones de la fila -->
                            <div
                                class="flex w-full shrink-0 items-center justify-end gap-2 sm:w-auto"
                            >
                                <button
                                    v-if="permissions.canEdit"
                                    type="button"
                                    class="flex size-9 cursor-pointer items-center justify-center rounded-xs border border-zinc-200 text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-800 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                    title="Editar sucursal"
                                    @click="abrirModalEditarSucursal(sucursal)"
                                >
                                    <Pencil class="size-4" />
                                </button>

                                <button
                                    v-if="
                                        permissions.canDelete &&
                                        !sucursal.es_principal
                                    "
                                    type="button"
                                    class="flex size-9 cursor-pointer items-center justify-center rounded-xs border border-zinc-200 text-zinc-500 transition hover:bg-rose-50 hover:text-rose-600 dark:border-zinc-800 dark:hover:bg-rose-950/30"
                                    title="Eliminar sucursal"
                                    @click="confirmarEliminarSucursal(sucursal)"
                                >
                                    <Trash2 class="size-4" />
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-2 rounded-xs bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90 disabled:opacity-50 sm:text-sm"
                                    :disabled="formSeleccion.processing"
                                    @click="seleccionarSucursal(sucursal.id)"
                                >
                                    <span>Ingresar</span>
                                    <ArrowRight class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Loading overlay mientras procesa la selección -->
            <div
                v-if="formSeleccion.processing"
                class="flex items-center justify-center gap-2 text-xs font-semibold text-zinc-500"
            >
                <Loader2 class="size-4 animate-spin text-primary" />
                <span>Ingresando al sistema...</span>
            </div>
        </div>

        <!-- ── MODAL: Registrar / Editar Empresa ─────────────────────────────── -->
        <Dialog
            :open="modalEmpresaAbierto"
            @update:open="(val) => (modalEmpresaAbierto = val)"
        >
            <DialogContent class="sm:max-w-3xl">
                <form @submit.prevent="guardarEmpresa">
                    <DialogHeader>
                        <DialogTitle
                            class="flex items-center gap-2 text-lg font-bold"
                        >
                            <Building2
                                class="size-5 text-zinc-900 dark:text-zinc-100"
                            />
                            <span>{{
                                editandoEmpresa
                                    ? 'Editar Empresa'
                                    : 'Registrar Nueva Empresa'
                            }}</span>
                        </DialogTitle>
                        <DialogDescription class="text-xs text-zinc-500">
                            {{
                                editandoEmpresa
                                    ? 'Actualiza la información comercial y tributaria de la empresa.'
                                    : 'Crea una nueva empresa. Se generará automáticamente su sucursal principal.'
                            }}
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        class="grid grid-cols-1 items-start gap-4 py-4 sm:grid-cols-2"
                    >
                        <!-- Alerta: Empresa Inactiva / Eliminada detectada -->
                        <div
                            v-if="empresaInactivaDetectada"
                            class="space-y-2.5 rounded-xs border border-amber-300 bg-amber-50/90 p-3.5 shadow-2xs sm:col-span-2 dark:border-amber-700/80 dark:bg-amber-950/40"
                        >
                            <div class="flex items-start gap-2.5">
                                <AlertTriangle
                                    class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                                />
                                <div class="space-y-1 text-xs">
                                    <p
                                        class="font-bold text-amber-900 dark:text-amber-200"
                                    >
                                        Empresa
                                        {{
                                            empresaInactivaDetectada.estado ===
                                            'eliminada'
                                                ? 'Eliminada'
                                                : 'Inactiva'
                                        }}
                                        Registrada
                                    </p>
                                    <p
                                        class="leading-relaxed text-amber-800 dark:text-amber-300"
                                    >
                                        Esta empresa (<strong>{{
                                            empresaInactivaDetectada.nombre
                                        }}</strong
                                        >) ya existía previamente en el sistema
                                        pero se encuentra
                                        <strong>{{
                                            empresaInactivaDetectada.estado ===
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
                                    :disabled="formRestaurarEmpresa.processing"
                                    @click="restablecerEmpresa"
                                >
                                    <Loader2
                                        v-if="formRestaurarEmpresa.processing"
                                        class="size-3.5 animate-spin"
                                    />
                                    <RefreshCw v-else class="size-3.5" />
                                    <span>Restablecer Empresa</span>
                                </Button>
                            </div>
                        </div>

                        <!-- 1. RUC / Identificación (PRIMER CAMPO) -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <Label for="ruc" class="text-xs font-semibold">
                                    RUC / Identificación
                                    <span class="text-rose-500">*</span>
                                </Label>
                                <span
                                    v-if="consultandoRuc"
                                    class="flex items-center gap-1 text-[11px] font-medium text-primary"
                                >
                                    <Loader2 class="size-3.5 animate-spin" />
                                    <span>Consultando SUNAT...</span>
                                </span>
                            </div>
                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <Input
                                        id="ruc"
                                        v-model="formEmpresa.ruc"
                                        placeholder="11 dígitos (Ej. 20601234567)"
                                        maxlength="11"
                                        required
                                        class="pr-8"
                                        :disabled="formEmpresa.processing"
                                        @keydown.enter.prevent="
                                            consultarRucOnline()
                                        "
                                    />
                                    <span
                                        v-if="consultandoRuc"
                                        class="absolute top-1/2 right-2.5 -translate-y-1/2 text-primary"
                                    >
                                        <Loader2 class="size-4 animate-spin" />
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="shrink-0 cursor-pointer gap-1.5 text-xs"
                                    :disabled="
                                        consultandoRuc ||
                                        formEmpresa.ruc?.length !== 11
                                    "
                                    @click="consultarRucOnline()"
                                >
                                    <Search class="size-3.5" />
                                    <span>Buscar</span>
                                </Button>
                            </div>
                            <InputError :message="formEmpresa.errors.ruc" />
                            <p
                                v-if="errorRuc"
                                class="mt-1 text-[11px] font-medium text-destructive"
                            >
                                {{ errorRuc }}
                            </p>
                        </div>

                        <!-- 2. Razón Social (Autocompletada de SUNAT) -->
                        <div class="space-y-1.5">
                            <Label
                                for="razon_social"
                                class="text-xs font-semibold"
                            >
                                Razón Social (SUNAT)
                            </Label>
                            <Input
                                id="razon_social"
                                v-model="formEmpresa.razon_social"
                                placeholder="Ej. Comercial Andina S.A.C."
                                :disabled="formEmpresa.processing"
                            />
                            <InputError
                                :message="formEmpresa.errors.razon_social"
                            />
                        </div>

                        <!-- 3. Nombre Comercial (Prellenado con Razón Social o editable) -->
                        <div class="space-y-1.5">
                            <Label for="nombre" class="text-xs font-semibold">
                                Nombre Comercial
                                <span class="text-rose-500">*</span>
                            </Label>
                            <Input
                                id="nombre"
                                v-model="formEmpresa.nombre"
                                placeholder="Ej. Comercial Andina"
                                required
                                :disabled="formEmpresa.processing"
                            />
                            <InputError :message="formEmpresa.errors.nombre" />
                        </div>

                        <!-- 4. Dirección Fiscal -->
                        <div class="space-y-1.5">
                            <Label
                                for="direccion"
                                class="text-xs font-semibold"
                            >
                                Dirección Fiscal / Principal
                            </Label>
                            <Input
                                id="direccion"
                                v-model="formEmpresa.direccion"
                                placeholder="Ej. Av. Larco 456, Miraflores"
                                :disabled="formEmpresa.processing"
                            />
                            <InputError
                                :message="formEmpresa.errors.direccion"
                            />
                        </div>

                        <!-- 5. Teléfono y Email (2 cols) -->
                        <div class="contents">
                            <div class="space-y-1.5">
                                <Label
                                    for="telefono"
                                    class="text-xs font-semibold"
                                    >Teléfono</Label
                                >
                                <Input
                                    id="telefono"
                                    v-model="formEmpresa.telefono"
                                    placeholder="Ej. 987654321"
                                    :disabled="formEmpresa.processing"
                                />
                                <InputError
                                    :message="formEmpresa.errors.telefono"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="email" class="text-xs font-semibold"
                                    >Email</Label
                                >
                                <Input
                                    id="email"
                                    type="email"
                                    v-model="formEmpresa.email"
                                    placeholder="contacto@empresa.com"
                                    :disabled="formEmpresa.processing"
                                />
                                <InputError
                                    :message="formEmpresa.errors.email"
                                />
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="formEmpresa.processing"
                            @click="modalEmpresaAbierto = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            :disabled="formEmpresa.processing"
                            class="cursor-pointer gap-1.5"
                        >
                            <Loader2
                                v-if="formEmpresa.processing"
                                class="size-4 animate-spin"
                            />
                            <Check v-else class="size-4" />
                            <span>{{
                                editandoEmpresa
                                    ? 'Guardar Cambios'
                                    : 'Registrar Empresa'
                            }}</span>
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ── MODAL: Registrar / Editar Sucursal ─────────────────────────────── -->
        <Dialog
            :open="modalSucursalAbierto"
            @update:open="(val) => (modalSucursalAbierto = val)"
        >
            <DialogContent class="sm:max-w-3xl">
                <form @submit.prevent="guardarSucursal">
                    <DialogHeader>
                        <DialogTitle
                            class="flex items-center gap-2 text-lg font-bold"
                        >
                            <Store class="size-5 text-emerald-600" />
                            <span>{{
                                editandoSucursal
                                    ? 'Editar Sucursal'
                                    : 'Registrar Nueva Sucursal'
                            }}</span>
                        </DialogTitle>
                        <DialogDescription class="text-xs text-zinc-500">
                            Sucursal para la empresa
                            <strong>{{ empresaSeleccionada?.nombre }}</strong>.
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        class="grid grid-cols-1 items-start gap-4 py-4 sm:grid-cols-2"
                    >
                        <!-- Alerta: Sucursal Inactiva / Eliminada detectada -->
                        <div
                            v-if="sucursalInactivaDetectada"
                            class="space-y-2.5 rounded-xs border border-amber-300 bg-amber-50/90 p-3.5 shadow-2xs sm:col-span-2 dark:border-amber-700/80 dark:bg-amber-950/40"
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

                        <!-- Nombre de la Sucursal -->
                        <div class="space-y-1.5">
                            <Label
                                for="sucursal_nombre"
                                class="text-xs font-semibold"
                            >
                                Nombre de la Sucursal / Sede
                                <span class="text-rose-500">*</span>
                            </Label>
                            <Input
                                id="sucursal_nombre"
                                v-model="formSucursal.nombre"
                                placeholder="Ej. Sede Miraflores"
                                required
                                :disabled="formSucursal.processing"
                            />
                            <InputError :message="formSucursal.errors.nombre" />
                        </div>

                        <!-- Código de Sucursal y Teléfono (2 cols) -->
                        <div class="contents">
                            <div class="space-y-1.5">
                                <Label
                                    for="sucursal_codigo"
                                    class="text-xs font-semibold"
                                >
                                    Código de Sucursal
                                </Label>
                                <Input
                                    id="sucursal_codigo"
                                    v-model="formSucursal.codigo"
                                    placeholder="Ej. 0001"
                                    :disabled="formSucursal.processing"
                                />
                                <InputError
                                    :message="formSucursal.errors.codigo"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label
                                    for="sucursal_telefono"
                                    class="text-xs font-semibold"
                                    >Teléfono</Label
                                >
                                <Input
                                    id="sucursal_telefono"
                                    v-model="formSucursal.telefono"
                                    placeholder="Ej. 987654321"
                                    :disabled="formSucursal.processing"
                                />
                                <InputError
                                    :message="formSucursal.errors.telefono"
                                />
                            </div>
                        </div>

                        <!-- Dirección -->
                        <div class="space-y-1.5">
                            <Label
                                for="sucursal_direccion"
                                class="text-xs font-semibold"
                            >
                                Dirección
                            </Label>
                            <Input
                                id="sucursal_direccion"
                                v-model="formSucursal.direccion"
                                placeholder="Ej. Av. Larco 769, Miraflores"
                                :disabled="formSucursal.processing"
                            />
                            <InputError
                                :message="formSucursal.errors.direccion"
                            />
                        </div>

                        <!-- Email -->
                        <div class="space-y-1.5">
                            <Label
                                for="sucursal_email"
                                class="text-xs font-semibold"
                                >Email</Label
                            >
                            <Input
                                id="sucursal_email"
                                type="email"
                                v-model="formSucursal.email"
                                placeholder="miraflores@empresa.com"
                                :disabled="formSucursal.processing"
                            />
                            <InputError :message="formSucursal.errors.email" />
                        </div>

                        <!-- Es Sucursal Principal -->
                        <div class="sm:col-span-2">
                            <label
                                class="flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-zinc-800 dark:text-zinc-200"
                            >
                                <input
                                    type="checkbox"
                                    v-model="formSucursal.es_principal"
                                    class="size-4 rounded text-primary focus:ring-primary"
                                />
                                <span>Establecer como Sucursal Principal</span>
                            </label>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="formSucursal.processing"
                            class="rounded-xs"
                            @click="modalSucursalAbierto = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            :disabled="formSucursal.processing"
                            class="cursor-pointer gap-1.5 rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                        >
                            <Loader2
                                v-if="formSucursal.processing"
                                class="size-4 animate-spin"
                            />
                            <Check v-else class="size-4" />
                            <span>{{
                                editandoSucursal
                                    ? 'Guardar Cambios'
                                    : 'Registrar Sucursal'
                            }}</span>
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ── MODAL: Configuración Completa de Empresa (configuracion_empresa) ─ -->
        <Dialog
            :open="modalConfigAbierto"
            @update:open="(val) => (modalConfigAbierto = val)"
        >
            <DialogContent class="sm:max-w-2xl lg:max-w-5xl">
                <form @submit.prevent="guardarConfiguracion">
                    <DialogHeader>
                        <DialogTitle
                            class="flex items-center gap-2 text-lg font-bold"
                        >
                            <KeyRound class="size-5 text-amber-600" />
                            <span>Configuración de Empresa</span>
                        </DialogTitle>
                        <DialogDescription class="text-xs text-zinc-500">
                            Parámetros tributarios, credenciales SOL y
                            certificado digital para
                            <strong>{{ empresaConfig?.nombre }}</strong>.
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        class="grid grid-cols-1 items-start gap-4 py-4 lg:grid-cols-2"
                    >
                        <!-- Columna izquierda: credenciales y certificado -->
                        <div class="grid min-w-0 gap-4">
                            <!-- Sección 1: Credenciales SOL (SUNAT) -->
                            <div
                                class="min-w-0 space-y-3.5 rounded-xs border border-border bg-muted/20 p-4"
                            >
                                <div
                                    class="flex items-center gap-2 text-xs font-bold tracking-wider text-foreground uppercase"
                                >
                                    <Shield class="size-4 text-amber-600" />
                                    <span>Credenciales Clave SOL</span>
                                </div>

                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    <div class="space-y-1.5">
                                        <Label
                                            for="sol_usuario"
                                            class="text-xs font-semibold"
                                            >Usuario Secundario SOL</Label
                                        >
                                        <Input
                                            id="sol_usuario"
                                            v-model="formConfig.sol_usuario"
                                            placeholder="Ej. MODDATOS"
                                            :disabled="formConfig.processing"
                                            class="rounded-xs"
                                        />
                                        <InputError
                                            :message="
                                                formConfig.errors.sol_usuario
                                            "
                                        />
                                    </div>

                                    <div class="space-y-1.5">
                                        <Label
                                            for="sol_clave"
                                            class="text-xs font-semibold"
                                            >Clave SOL</Label
                                        >
                                        <Input
                                            id="sol_clave"
                                            type="password"
                                            v-model="formConfig.sol_clave"
                                            placeholder="••••••••••••"
                                            :disabled="formConfig.processing"
                                            class="rounded-xs"
                                        />
                                        <InputError
                                            :message="
                                                formConfig.errors.sol_clave
                                            "
                                        />
                                    </div>
                                </div>
                            </div>

                            <!-- Sección 2: Certificado Digital -->
                            <div
                                class="min-w-0 space-y-3.5 rounded-xs border border-border bg-muted/20 p-4"
                            >
                                <div class="flex items-center justify-between">
                                    <div
                                        class="flex items-center gap-2 text-xs font-bold tracking-wider text-foreground uppercase"
                                    >
                                        <FileCheck
                                            class="size-4 text-emerald-600"
                                        />
                                        <span
                                            >Certificado Digital (.pfx /
                                            .p12)</span
                                        >
                                    </div>
                                    <span
                                        v-if="
                                            empresaConfig?.configuracion
                                                ?.certificado_path
                                        "
                                        class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/60 bg-emerald-50 px-2 py-0.5 text-[10px] font-bold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/50 dark:text-emerald-300"
                                    >
                                        <Check class="size-3" /> Cargado
                                    </span>
                                </div>

                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    <div class="space-y-1.5">
                                        <Label class="text-xs font-semibold"
                                            >Archivo Certificado</Label
                                        >
                                        <label
                                            class="flex cursor-pointer flex-col items-center justify-center rounded-xs border border-dashed border-input bg-background p-3 text-center transition hover:bg-muted/50"
                                        >
                                            <Upload
                                                class="mb-1 size-4 text-zinc-400"
                                            />
                                            <span
                                                class="max-w-[180px] truncate text-xs text-zinc-600 dark:text-zinc-300"
                                            >
                                                {{
                                                    archivoCertificadoNombre ||
                                                    (empresaConfig
                                                        ?.configuracion
                                                        ?.certificado_path
                                                        ? 'Cambiar archivo'
                                                        : 'Seleccionar .pfx/.p12')
                                                }}
                                            </span>
                                            <input
                                                type="file"
                                                class="hidden"
                                                accept=".pfx,.p12,.pem,.crt,.txt"
                                                :disabled="
                                                    formConfig.processing
                                                "
                                                @change="onFileChange"
                                            />
                                        </label>
                                    </div>

                                    <div class="space-y-1.5">
                                        <Label
                                            for="certificado_password"
                                            class="text-xs font-semibold"
                                            >Contraseña del Certificado</Label
                                        >
                                        <Input
                                            id="certificado_password"
                                            type="password"
                                            v-model="
                                                formConfig.certificado_password
                                            "
                                            placeholder="••••••••••••"
                                            :disabled="formConfig.processing"
                                            class="rounded-xs"
                                        />
                                        <InputError
                                            :message="
                                                formConfig.errors
                                                    .certificado_password
                                            "
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sección 3: Entorno y Parámetros FE -->
                        <div
                            class="min-w-0 space-y-3.5 rounded-xs border border-border bg-muted/20 p-4"
                        >
                            <div
                                class="flex items-center gap-2 text-xs font-bold tracking-wider text-foreground uppercase"
                            >
                                <Store class="size-4 text-purple-600" />
                                <span>Parámetros de Emisión & Entorno</span>
                            </div>

                            <!-- Selector Entorno Beta vs Producción -->
                            <div class="space-y-1.5">
                                <Label class="text-xs font-semibold"
                                    >Entorno de Envío SUNAT</Label
                                >
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        class="cursor-pointer rounded-xs border p-2.5 text-center text-xs font-bold transition"
                                        :class="
                                            formConfig.tipo_envio === 'beta'
                                                ? 'border-amber-500 bg-amber-50 text-amber-700 shadow-2xs dark:bg-amber-950/40 dark:text-amber-300'
                                                : 'border-border bg-background text-muted-foreground'
                                        "
                                        @click="formConfig.tipo_envio = 'beta'"
                                    >
                                        Beta (Pruebas SUNAT)
                                    </button>
                                    <button
                                        type="button"
                                        class="cursor-pointer rounded-xs border p-2.5 text-center text-xs font-bold transition"
                                        :class="
                                            formConfig.tipo_envio ===
                                            'produccion'
                                                ? 'border-emerald-500 bg-emerald-50 text-emerald-700 shadow-2xs dark:bg-emerald-950/40 dark:text-emerald-300'
                                                : 'border-border bg-background text-muted-foreground'
                                        "
                                        @click="
                                            formConfig.tipo_envio = 'produccion'
                                        "
                                    >
                                        Producción (Real)
                                    </button>
                                </div>
                            </div>

                            <!-- IGV y Tipo Documento Emisor (2 cols) -->
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <Label
                                        for="igv"
                                        class="text-xs font-semibold"
                                        >Tasa IGV (%)</Label
                                    >
                                    <Input
                                        id="igv"
                                        v-model="formConfig.igv"
                                        placeholder="18.00"
                                        :disabled="formConfig.processing"
                                        class="rounded-xs"
                                    />
                                    <InputError
                                        :message="formConfig.errors.igv"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="tipo_documento_emisor"
                                        class="text-xs font-semibold"
                                        >Tipo Doc. Emisor (RUC: 6)</Label
                                    >
                                    <Input
                                        id="tipo_documento_emisor"
                                        v-model="
                                            formConfig.tipo_documento_emisor
                                        "
                                        placeholder="6"
                                        :disabled="formConfig.processing"
                                        class="rounded-xs"
                                    />
                                    <InputError
                                        :message="
                                            formConfig.errors
                                                .tipo_documento_emisor
                                        "
                                    />
                                </div>
                            </div>

                            <!-- Switches / Checkboxes de Servicios Activos -->
                            <div
                                class="grid grid-cols-1 gap-3 pt-1 sm:grid-cols-2"
                            >
                                <label
                                    class="flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-foreground"
                                >
                                    <input
                                        type="checkbox"
                                        v-model="formConfig.fe_activo"
                                        class="size-4 rounded-none text-primary focus:ring-primary"
                                    />
                                    <span>Facturación Electrónica Activa</span>
                                </label>

                                <label
                                    class="flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-foreground"
                                >
                                    <input
                                        type="checkbox"
                                        v-model="formConfig.guia_activo"
                                        class="size-4 rounded-none text-primary focus:ring-primary"
                                    />
                                    <span>Guía de Remisión Activa</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="formConfig.processing"
                            class="rounded-xs"
                            @click="modalConfigAbierto = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            :disabled="formConfig.processing"
                            class="cursor-pointer gap-1.5 rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                        >
                            <Loader2
                                v-if="formConfig.processing"
                                class="size-4 animate-spin"
                            />
                            <Check v-else class="size-4" />
                            <span>Guardar Configuración</span>
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ── MODAL: Confirmar Eliminación Empresa ──────────────────────────── -->
        <Dialog
            :open="modalEliminarAbierto"
            @update:open="(val) => (modalEliminarAbierto = val)"
        >
            <DialogContent class="rounded-xs sm:max-w-[420px]">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-base font-bold text-rose-600"
                    >
                        <Trash2 class="size-5" />
                        <span>¿Eliminar Empresa?</span>
                    </DialogTitle>
                    <DialogDescription class="pt-1 text-xs text-zinc-500">
                        ¿Estás seguro de que deseas eliminar la empresa
                        <strong>{{ empresaAEliminar?.nombre }}</strong>? Esta
                        acción no se puede deshacer.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="mt-4">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="formEliminar.processing"
                        class="rounded-xs"
                        @click="modalEliminarAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="formEliminar.processing"
                        class="cursor-pointer gap-1.5 rounded-xs bg-rose-600 text-white hover:bg-rose-700"
                        @click="ejecutarEliminar"
                    >
                        <Loader2
                            v-if="formEliminar.processing"
                            class="size-4 animate-spin"
                        />
                        <Trash2 v-else class="size-4" />
                        <span>Sí, Eliminar</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ── MODAL: Confirmar Eliminación Sucursal ─────────────────────────── -->
        <Dialog
            :open="modalEliminarSucursalAbierto"
            @update:open="(val) => (modalEliminarSucursalAbierto = val)"
        >
            <DialogContent class="rounded-xs sm:max-w-[420px]">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-base font-bold text-rose-600"
                    >
                        <Trash2 class="size-5" />
                        <span>¿Eliminar Sucursal?</span>
                    </DialogTitle>
                    <DialogDescription class="pt-1 text-xs text-zinc-500">
                        ¿Estás seguro de que deseas eliminar la sucursal
                        <strong>{{ sucursalAEliminar?.nombre }}</strong>?
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="mt-4">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="formEliminarSucursal.processing"
                        class="rounded-xs"
                        @click="modalEliminarSucursalAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="formEliminarSucursal.processing"
                        class="cursor-pointer gap-1.5 rounded-xs bg-rose-600 text-white hover:bg-rose-700"
                        @click="ejecutarEliminarSucursal"
                    >
                        <Loader2
                            v-if="formEliminarSucursal.processing"
                            class="size-4 animate-spin"
                        />
                        <Trash2 v-else class="size-4" />
                        <span>Sí, Eliminar</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
