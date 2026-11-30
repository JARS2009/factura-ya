<script setup lang="ts">
import BarraContexto from '@/components/context/BarraContexto.vue';
import EncabezadoContexto from '@/components/context/EncabezadoContexto.vue';
import TarjetaContexto from '@/components/context/TarjetaContexto.vue';
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    Check,
    FileCheck,
    KeyRound,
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

// ── Presentación ─────────────────────────────────────────────────────────────
const page = usePage();
// El nombre va completo: según su origen puede empezar por los apellidos.
const nombreUsuario = computed(() => page.props.auth.user?.name ?? '');

const claseTarjetaNueva =
    'flex min-h-56 cursor-pointer flex-col items-center justify-center gap-2 rounded-md border border-dashed text-sm font-medium text-muted-foreground transition-colors outline-none hover:border-primary hover:bg-primary/5 hover:text-primary focus-visible:ring-[3px] focus-visible:ring-ring/50';

function clasesListado(modo: 'grid' | 'list'): string {
    return modo === 'grid'
        ? 'grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3'
        : 'flex flex-col gap-3';
}

function siglas(nombre: string): string {
    return nombre
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((palabra) => palabra.charAt(0))
        .join('')
        .toUpperCase();
}

function estaConfigurada(empresa: Empresa): boolean {
    return Boolean(
        empresa.configuracion?.fe_activo || empresa.configuracion?.sol_usuario,
    );
}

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

    <div class="min-h-svh bg-background text-foreground">
        <EncabezadoContexto />

        <main class="mx-auto flex max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6">
            <div
                class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between"
            >
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="text-sm text-muted-foreground">
                        Hola, {{ nombreUsuario }}
                    </p>
                    <h1
                        class="text-2xl font-semibold tracking-tight text-balance sm:text-3xl"
                    >
                        {{
                            paso === 'empresa'
                                ? '¿Con qué empresa vas a trabajar?'
                                : '¿Desde qué sucursal vas a emitir?'
                        }}
                    </h1>
                </div>

                <nav aria-label="Pasos para ingresar">
                    <ol class="flex items-center gap-3 text-sm font-medium">
                        <li :aria-current="paso === 'empresa' ? 'step' : false">
                            <button
                                type="button"
                                class="flex items-center gap-2 rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 enabled:cursor-pointer enabled:hover:underline"
                                :disabled="paso === 'empresa'"
                                @click="volverAEmpresas"
                            >
                                <span
                                    class="flex size-6 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground"
                                >
                                    <Check
                                        v-if="paso === 'sucursal'"
                                        class="size-3.5"
                                    />
                                    <template v-else>1</template>
                                </span>
                                Empresa
                            </button>
                        </li>
                        <li aria-hidden="true" class="h-px w-8 bg-border" />
                        <li
                            class="flex items-center gap-2"
                            :class="{
                                'text-muted-foreground': paso === 'empresa',
                            }"
                            :aria-current="paso === 'sucursal' ? 'step' : false"
                        >
                            <span
                                class="flex size-6 items-center justify-center rounded-full text-xs"
                                :class="
                                    paso === 'sucursal'
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border'
                                "
                            >
                                2
                            </span>
                            Sucursal
                        </li>
                    </ol>
                </nav>
            </div>

            <!-- PASO 1: empresas -->
            <section
                v-if="paso === 'empresa'"
                class="flex flex-col gap-5 motion-safe:animate-in motion-safe:duration-300 motion-safe:fade-in motion-safe:slide-in-from-bottom-2"
            >
                <BarraContexto
                    v-model:busqueda="busqueda"
                    v-model:vista="vista"
                    placeholder="Buscar por RUC o razón social"
                    texto-crear="Agregar empresa"
                    :puede-crear="permissions.canCreate"
                    @crear="abrirModalCrear"
                />

                <div
                    v-if="empresas.length === 0"
                    class="flex flex-col items-center gap-3 rounded-md border border-dashed bg-card p-12 text-center"
                >
                    <Building2 class="size-8 text-muted-foreground" />
                    <h2 class="text-lg font-semibold">
                        {{
                            permissions.canCreate
                                ? 'Registra tu primera empresa'
                                : 'Aún no tienes empresas asignadas'
                        }}
                    </h2>
                    <p class="max-w-md text-sm text-muted-foreground">
                        {{
                            permissions.canCreate
                                ? 'Con su RUC completamos los datos y podrás empezar a facturar.'
                                : 'Pide a tu administrador que te dé acceso.'
                        }}
                    </p>
                    <Button
                        v-if="permissions.canCreate"
                        @click="abrirModalCrear"
                    >
                        <Plus />
                        Agregar empresa
                    </Button>
                </div>

                <div
                    v-else-if="empresasFiltradas.length === 0"
                    class="flex flex-col items-center gap-3 rounded-md border border-dashed bg-card p-12 text-center"
                >
                    <Search class="size-8 text-muted-foreground" />
                    <p class="text-sm text-muted-foreground">
                        Ninguna empresa coincide con «{{ busqueda }}».
                    </p>
                    <Button variant="outline" size="sm" @click="busqueda = ''">
                        Limpiar búsqueda
                    </Button>
                </div>

                <div v-else :class="clasesListado(vista)">
                    <TarjetaContexto
                        v-for="empresa in empresasFiltradas"
                        :key="empresa.id"
                        :nombre="empresa.nombre"
                        :vista="vista"
                        :cargando="
                            empresaSeleccionada?.id === empresa.id &&
                            (cargandoSucursales || formSeleccion.processing)
                        "
                        :deshabilitada="
                            cargandoSucursales || formSeleccion.processing
                        "
                        @ingresar="ingresarAEmpresa(empresa)"
                    >
                        <template #icono>
                            <span
                                class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-md bg-primary/10 text-sm font-bold text-primary"
                            >
                                <img
                                    v-if="empresa.logo_url"
                                    :src="empresa.logo_url"
                                    alt=""
                                    class="size-full bg-white object-contain p-0.5"
                                />
                                <template v-else>{{
                                    siglas(empresa.nombre)
                                }}</template>
                            </span>
                        </template>

                        <template #insignia>
                            <span
                                v-if="estaConfigurada(empresa)"
                                class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                            >
                                <Check class="size-3.5" />
                                SUNAT configurado
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2.5 py-1 text-xs font-medium text-amber-700 dark:text-amber-400"
                            >
                                <AlertTriangle class="size-3.5" />
                                Falta configurar SUNAT
                            </span>
                        </template>

                        <div
                            class="flex flex-col gap-1 text-xs text-muted-foreground"
                        >
                            <p
                                v-if="
                                    empresa.razon_social &&
                                    empresa.razon_social !== empresa.nombre
                                "
                                class="truncate"
                            >
                                {{ empresa.razon_social }}
                            </p>
                            <p class="font-mono text-foreground">
                                RUC {{ empresa.ruc }}
                            </p>
                            <p v-if="empresa.direccion" class="flex gap-1.5">
                                <MapPin class="mt-px size-3.5 shrink-0" />
                                <span class="line-clamp-2">{{
                                    empresa.direccion
                                }}</span>
                            </p>
                            <p v-if="empresa.telefono" class="flex gap-1.5">
                                <Phone class="mt-px size-3.5 shrink-0" />
                                {{ empresa.telefono }}
                            </p>
                        </div>

                        <template #acciones>
                            <MenuAcciones :nombre="empresa.nombre">
                                <DropdownMenuItem
                                    @select="abrirModalConfig(empresa)"
                                >
                                    <KeyRound />
                                    Configuración SUNAT
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="permissions.canEdit"
                                    @select="abrirModalEditar(empresa)"
                                >
                                    <Pencil />
                                    Editar
                                </DropdownMenuItem>
                                <template v-if="permissions.canDelete">
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        variant="destructive"
                                        @select="confirmarEliminar(empresa)"
                                    >
                                        <Trash2 />
                                        Eliminar
                                    </DropdownMenuItem>
                                </template>
                            </MenuAcciones>
                        </template>
                    </TarjetaContexto>

                    <button
                        v-if="
                            vista === 'grid' &&
                            permissions.canCreate &&
                            !busqueda
                        "
                        type="button"
                        :class="claseTarjetaNueva"
                        @click="abrirModalCrear"
                    >
                        <Plus class="size-6" />
                        Agregar otra empresa
                    </button>
                </div>
            </section>

            <!-- PASO 2: sucursales -->
            <section
                v-else
                class="flex flex-col gap-5 motion-safe:animate-in motion-safe:duration-300 motion-safe:fade-in motion-safe:slide-in-from-right-4"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-primary/30 bg-primary/5 px-4 py-3"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <Building2 class="size-5 shrink-0 text-primary" />
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold">
                                {{ empresaSeleccionada?.nombre }}
                            </p>
                            <p class="font-mono text-xs text-muted-foreground">
                                RUC {{ empresaSeleccionada?.ruc }}
                            </p>
                        </div>
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        @click="volverAEmpresas"
                    >
                        <ArrowLeft />
                        Cambiar empresa
                    </Button>
                </div>

                <BarraContexto
                    v-model:busqueda="busquedaSucursal"
                    v-model:vista="vistaSucursales"
                    placeholder="Buscar por nombre, código o dirección"
                    texto-crear="Agregar sucursal"
                    :puede-crear="permissions.canCreateSucursal"
                    @crear="abrirModalCrearSucursal"
                />

                <div
                    v-if="sucursales.length === 0"
                    class="flex flex-col items-center gap-3 rounded-md border border-dashed bg-card p-12 text-center"
                >
                    <Store class="size-8 text-muted-foreground" />
                    <h2 class="text-lg font-semibold">
                        Esta empresa no tiene sucursales activas
                    </h2>
                    <p class="max-w-md text-sm text-muted-foreground">
                        {{
                            permissions.canCreateSucursal
                                ? 'Agrega una sucursal para ingresar y emitir comprobantes.'
                                : 'Pide a tu administrador que te asigne una sucursal.'
                        }}
                    </p>
                    <Button
                        v-if="permissions.canCreateSucursal"
                        @click="abrirModalCrearSucursal"
                    >
                        <Plus />
                        Agregar sucursal
                    </Button>
                </div>

                <div
                    v-else-if="sucursalesFiltradas.length === 0"
                    class="flex flex-col items-center gap-3 rounded-md border border-dashed bg-card p-12 text-center"
                >
                    <Search class="size-8 text-muted-foreground" />
                    <p class="text-sm text-muted-foreground">
                        Ninguna sucursal coincide con «{{ busquedaSucursal }}».
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        @click="busquedaSucursal = ''"
                    >
                        Limpiar búsqueda
                    </Button>
                </div>

                <div v-else :class="clasesListado(vistaSucursales)">
                    <TarjetaContexto
                        v-for="sucursal in sucursalesFiltradas"
                        :key="sucursal.id"
                        :nombre="sucursal.nombre"
                        :vista="vistaSucursales"
                        :cargando="
                            formSeleccion.processing &&
                            formSeleccion.sucursal_id === sucursal.id
                        "
                        :deshabilitada="formSeleccion.processing"
                        @ingresar="seleccionarSucursal(sucursal.id)"
                    >
                        <template #icono>
                            <span
                                class="flex size-12 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary"
                            >
                                <Store class="size-5" />
                            </span>
                        </template>

                        <template #insignia>
                            <span
                                v-if="sucursal.es_principal"
                                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary"
                            >
                                <Star class="size-3.5 fill-current" />
                                Principal
                            </span>
                        </template>

                        <div
                            class="flex flex-col gap-1 text-xs text-muted-foreground"
                        >
                            <p
                                v-if="sucursal.codigo"
                                class="font-mono text-foreground"
                            >
                                Código {{ sucursal.codigo }}
                            </p>
                            <p v-if="sucursal.direccion" class="flex gap-1.5">
                                <MapPin class="mt-px size-3.5 shrink-0" />
                                <span class="line-clamp-2">{{
                                    sucursal.direccion
                                }}</span>
                            </p>
                            <p v-if="sucursal.telefono" class="flex gap-1.5">
                                <Phone class="mt-px size-3.5 shrink-0" />
                                {{ sucursal.telefono }}
                            </p>
                            <p
                                v-if="sucursal.email"
                                class="flex min-w-0 gap-1.5"
                            >
                                <Mail class="mt-px size-3.5 shrink-0" />
                                <span class="truncate">{{
                                    sucursal.email
                                }}</span>
                            </p>
                        </div>

                        <template
                            v-if="
                                permissions.canEdit ||
                                (permissions.canDelete &&
                                    !sucursal.es_principal)
                            "
                            #acciones
                        >
                            <MenuAcciones :nombre="sucursal.nombre">
                                <DropdownMenuItem
                                    v-if="permissions.canEdit"
                                    @select="abrirModalEditarSucursal(sucursal)"
                                >
                                    <Pencil />
                                    Editar
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="
                                        permissions.canDelete &&
                                        !sucursal.es_principal
                                    "
                                    variant="destructive"
                                    @select="
                                        confirmarEliminarSucursal(sucursal)
                                    "
                                >
                                    <Trash2 />
                                    Eliminar
                                </DropdownMenuItem>
                            </MenuAcciones>
                        </template>
                    </TarjetaContexto>

                    <button
                        v-if="
                            vistaSucursales === 'grid' &&
                            permissions.canCreateSucursal &&
                            !busquedaSucursal
                        "
                        type="button"
                        :class="claseTarjetaNueva"
                        @click="abrirModalCrearSucursal"
                    >
                        <Plus class="size-6" />
                        Agregar otra sucursal
                    </button>
                </div>
            </section>
        </main>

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
