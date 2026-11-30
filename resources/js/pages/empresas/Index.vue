<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Building2,
    Check,
    Loader2,
    MapPin,
    Pencil,
    Phone,
    Plus,
    RefreshCw,
    Search,
    Settings,
    Store,
    Trash2,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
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
import type { Empresa } from '@/types/models/empresa';
import type { PaginatedResponse } from '@/types/models/user';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Empresas', href: '/empresas' },
        ],
    },
});

const props = defineProps<{
    empresas: PaginatedResponse<Empresa>;
    filters: { search?: string };
    cupo: { usados: number; maximo: number | null };
}>();

const search = ref(props.filters.search ?? '');
let searchTimeout: ReturnType<typeof setTimeout>;

watch(search, (val) => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        router.get(
            '/empresas',
            { search: val || undefined },
            { preserveState: true, replace: true },
        );
    }, 300);
});

// ── MODAL: Crear / Editar Empresa ────────────────────────────────────────────
const modalEmpresaAbierto = ref(false);
const editandoEmpresa = ref<Empresa | null>(null);
const empresaInactivaDetectada = ref<{
    id: number;
    nombre: string;
    razon_social?: string | null;
    ruc: string;
    is_active: boolean;
    is_deleted: boolean;
    estado: string;
} | null>(null);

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

const formRestaurarEmpresa = useForm({
    id: null as number | null,
    ruc: '',
    nombre: '',
    razon_social: '',
    direccion: '',
    telefono: '',
    email: '',
});

// ── Consulta Online RUC (SUNAT) ──────────────────────────────────────────────
const consultandoRuc = ref(false);
const errorRuc = ref('');
let rucTimeout: ReturnType<typeof setTimeout>;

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
                errorRuc.value =
                    'Esta empresa ya se encuentra registrada y activa con este RUC.';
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
            preserveScroll: true,
            onSuccess: () => {
                modalEmpresaAbierto.value = false;
                formEmpresa.reset();
            },
        });
    } else {
        formEmpresa.post('/empresas', {
            preserveScroll: true,
            onSuccess: () => {
                modalEmpresaAbierto.value = false;
                empresaInactivaDetectada.value = null;
                formEmpresa.reset();
            },
        });
    }
}

// ── MODAL: Eliminar Empresa ──────────────────────────────────────────────────
const showDeleteDialog = ref(false);
const empresaAEliminar = ref<Empresa | null>(null);

function confirmarEliminar(empresa: Empresa) {
    empresaAEliminar.value = empresa;
    showDeleteDialog.value = true;
}

function ejecutarEliminar() {
    if (!empresaAEliminar.value) return;
    router.delete(`/empresas/${empresaAEliminar.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteDialog.value = false;
            empresaAEliminar.value = null;
        },
    });
}

function goToPage(url: string | null) {
    if (url) router.get(url, {}, { preserveState: true });
}
</script>

<template>
    <Head title="Empresas" />

    <div class="flex h-full flex-1 flex-col gap-6 p-2.5 sm:p-3.5 lg:p-4">
        <!-- Encabezado y Botón Crear -->
        <div
            class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex size-11 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-xs"
                >
                    <Building2 class="size-6" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="text-xl font-extrabold tracking-tight text-foreground sm:text-2xl"
                        >
                            Gestión de Empresas
                        </h1>
                        <Badge
                            variant="secondary"
                            class="font-mono text-xs font-semibold"
                        >
                            {{ empresas.total }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Administra las empresas, parámetros SUNAT y sedes
                        operativas.
                        <span v-if="cupo.maximo !== null" class="font-semibold">
                            {{ cupo.usados }} de {{ cupo.maximo }} empresas del
                            plan.
                        </span>
                    </p>
                </div>
            </div>

            <Button
                type="button"
                class="cursor-pointer gap-2 rounded-xs bg-primary text-primary-foreground shadow-xs hover:bg-primary/90"
                @click="abrirModalCrear"
            >
                <Plus class="size-4 stroke-[2.5]" />
                <span>Nueva Empresa</span>
            </Button>
        </div>

        <!-- Filtros y Búsqueda -->
        <div class="flex items-center gap-3">
            <div class="relative w-full max-w-sm">
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    placeholder="Buscar por nombre, RUC o razón social..."
                    class="rounded-xs bg-card pl-9 shadow-2xs"
                />
            </div>
        </div>

        <!-- Tabla de Empresas -->
        <div
            class="overflow-hidden rounded-xs border border-border/80 bg-card shadow-xs"
        >
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-border/60 bg-muted/40 text-xs font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            <th class="px-3 py-3.5">Empresa</th>
                            <th class="px-3 py-3.5">RUC / Razón Social</th>
                            <th class="px-3 py-3.5">Contacto</th>
                            <th class="px-3 py-3.5 text-center">Sucursales</th>
                            <th class="px-3 py-3.5 text-center">SUNAT</th>
                            <th class="px-3 py-3.5 text-center">Estado</th>
                            <th class="px-3 py-3.5 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60 text-foreground">
                        <tr
                            v-for="empresa in empresas.data"
                            :key="empresa.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <!-- Empresa -->
                            <td class="px-3 py-4">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xs border border-border/60 bg-muted text-muted-foreground"
                                    >
                                        <img
                                            v-if="empresa.logo_url"
                                            :src="empresa.logo_url"
                                            :alt="empresa.nombre"
                                            class="size-full object-cover"
                                        />
                                        <Building2 v-else class="size-5" />
                                    </div>
                                    <div class="min-w-0">
                                        <Link
                                            :href="`/empresas/${empresa.id}`"
                                            class="truncate text-sm font-bold text-foreground uppercase hover:underline"
                                        >
                                            {{ empresa.nombre }}
                                        </Link>
                                        <p
                                            class="font-mono text-xs text-muted-foreground"
                                        >
                                            ID: #{{ empresa.id }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <!-- RUC & Razón Social -->
                            <td class="px-3 py-4">
                                <span
                                    class="inline-block rounded-xs bg-muted/70 px-2 py-0.5 font-mono text-xs font-medium text-foreground"
                                >
                                    RUC: {{ empresa.ruc }}
                                </span>
                                <p
                                    v-if="empresa.razon_social"
                                    class="mt-0.5 max-w-[200px] truncate text-xs text-muted-foreground"
                                >
                                    {{ empresa.razon_social }}
                                </p>
                            </td>

                            <!-- Contacto -->
                            <td
                                class="space-y-0.5 px-3 py-4 text-xs text-muted-foreground"
                            >
                                <p
                                    v-if="empresa.direccion"
                                    class="flex max-w-[220px] items-center gap-1.5 truncate"
                                >
                                    <MapPin class="size-3 shrink-0" />
                                    <span class="truncate">{{
                                        empresa.direccion
                                    }}</span>
                                </p>
                                <p
                                    v-if="empresa.telefono"
                                    class="flex items-center gap-1.5"
                                >
                                    <Phone class="size-3 shrink-0" />
                                    <span>{{ empresa.telefono }}</span>
                                </p>
                            </td>

                            <!-- Sucursales -->
                            <td class="px-3 py-4 text-center">
                                <Link
                                    :href="`/empresas/${empresa.id}`"
                                    class="inline-flex items-center gap-1.5 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 transition-colors hover:bg-emerald-100 dark:bg-emerald-950/50 dark:text-emerald-300"
                                    title="Ver sucursales en la pestaña de detalles"
                                >
                                    <Store class="size-3.5" />
                                    <span
                                        >{{
                                            empresa.sucursales?.length || 0
                                        }}
                                        sedes</span
                                    >
                                </Link>
                            </td>

                            <!-- Facturación SUNAT -->
                            <td class="px-3 py-4 text-center">
                                <span
                                    v-if="
                                        empresa.configuracion?.fe_activo ||
                                        empresa.configuracion?.sol_usuario
                                    "
                                    class="inline-flex items-center gap-1 rounded-xs border border-emerald-200/70 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/50 dark:text-emerald-300"
                                >
                                    <Check class="size-3 stroke-[3]" />
                                    <span>Configurado</span>
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-xs border border-border bg-muted px-2.5 py-0.5 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                                >
                                    <span>Pendiente</span>
                                </span>
                            </td>

                            <!-- Estado -->
                            <td class="px-3 py-4 text-center">
                                <span
                                    class="inline-flex items-center rounded-xs px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                    :class="
                                        empresa.is_active
                                            ? 'border border-emerald-200/60 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                            : 'border border-rose-200/60 bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300'
                                    "
                                >
                                    {{
                                        empresa.is_active
                                            ? 'Activo'
                                            : 'Inactivo'
                                    }}
                                </span>
                            </td>

                            <!-- Acciones -->
                            <td class="px-3 py-4 text-right">
                                <div
                                    class="flex items-center justify-end gap-1.5"
                                >
                                    <!-- Botón Principal: Ver Detalles / Administrar Pestañas -->
                                    <Link
                                        :href="`/empresas/${empresa.id}`"
                                        class="inline-flex items-center gap-1.5 rounded-xs border border-border bg-card px-2.5 py-1.5 text-xs font-semibold text-foreground shadow-2xs transition hover:bg-muted"
                                        title="Ver detalles, configuración SUNAT y sucursales"
                                    >
                                        <Settings
                                            class="size-3.5 text-muted-foreground"
                                        />
                                        <span>Administrar</span>
                                    </Link>

                                    <!-- Botón Editar Rápido -->
                                    <button
                                        type="button"
                                        class="flex size-8 cursor-pointer items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                        title="Editar datos básicos de empresa"
                                        @click="abrirModalEditar(empresa)"
                                    >
                                        <Pencil class="size-3.5" />
                                    </button>

                                    <!-- Botón Eliminar -->
                                    <button
                                        type="button"
                                        class="flex size-8 cursor-pointer items-center justify-center rounded-xs border border-border text-muted-foreground transition hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/30"
                                        title="Eliminar empresa"
                                        @click="confirmarEliminar(empresa)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="empresas.data.length === 0">
                            <td
                                colspan="7"
                                class="py-12 text-center text-muted-foreground"
                            >
                                <Building2
                                    class="mx-auto mb-2 size-8 text-muted-foreground/60"
                                />
                                <p class="text-sm font-semibold">
                                    No se encontraron empresas registradas.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginación -->
            <div
                v-if="empresas.last_page > 1"
                class="flex items-center justify-between border-t border-border/60 bg-muted/20 px-5 py-3"
            >
                <p class="text-xs text-muted-foreground">
                    Mostrando página
                    <span class="font-bold">{{ empresas.current_page }}</span>
                    de <span class="font-bold">{{ empresas.last_page }}</span>
                </p>
                <div class="flex items-center gap-1.5">
                    <button
                        v-for="(link, i) in empresas.links"
                        :key="i"
                        type="button"
                        :disabled="!link.url || link.active"
                        class="cursor-pointer rounded-xs border px-3 py-1 text-xs font-semibold transition disabled:opacity-40"
                        :class="
                            link.active
                                ? 'border-transparent bg-primary text-primary-foreground'
                                : 'border-border bg-background text-foreground hover:bg-muted'
                        "
                        @click="goToPage(link.url)"
                        v-html="link.label"
                    />
                </div>
            </div>
        </div>
    </div>

    <!-- ── MODAL: Crear / Editar Empresa ─────────────────────────────────── -->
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
                        <Building2 class="size-5 text-foreground" />
                        <span>{{
                            editandoEmpresa
                                ? 'Editar Empresa'
                                : 'Registrar Nueva Empresa'
                        }}</span>
                    </DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground">
                        {{
                            editandoEmpresa
                                ? 'Actualiza los datos comerciales de la empresa.'
                                : 'Registra una nueva empresa.'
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
                                    >) ya existía previamente en el sistema pero
                                    se encuentra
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

                    <!-- 1. RUC (PRIMER CAMPO) -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <Label
                                for="empresa_ruc"
                                class="text-xs font-semibold"
                            >
                                RUC <span class="text-rose-500">*</span>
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
                                    id="empresa_ruc"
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
                            for="empresa_razon_social"
                            class="text-xs font-semibold"
                        >
                            Razón Social (SUNAT)
                        </Label>
                        <Input
                            id="empresa_razon_social"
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
                        <Label
                            for="empresa_nombre"
                            class="text-xs font-semibold"
                        >
                            Nombre Comercial
                            <span class="text-rose-500">*</span>
                        </Label>
                        <Input
                            id="empresa_nombre"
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
                            for="empresa_direccion"
                            class="text-xs font-semibold"
                        >
                            Dirección Fiscal / Principal
                        </Label>
                        <Input
                            id="empresa_direccion"
                            v-model="formEmpresa.direccion"
                            placeholder="Ej. Av. Larco 456, Miraflores"
                            :disabled="formEmpresa.processing"
                        />
                        <InputError :message="formEmpresa.errors.direccion" />
                    </div>

                    <!-- 5. Teléfono y Email (2 cols) -->
                    <div class="contents">
                        <div class="space-y-1.5">
                            <Label
                                for="empresa_telefono"
                                class="text-xs font-semibold"
                                >Teléfono</Label
                            >
                            <Input
                                id="empresa_telefono"
                                v-model="formEmpresa.telefono"
                                placeholder="Ej. 987654321"
                                :disabled="formEmpresa.processing"
                            />
                            <InputError
                                :message="formEmpresa.errors.telefono"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label
                                for="empresa_email"
                                class="text-xs font-semibold"
                                >Email</Label
                            >
                            <Input
                                id="empresa_email"
                                type="email"
                                v-model="formEmpresa.email"
                                placeholder="contacto@empresa.com"
                                :disabled="formEmpresa.processing"
                            />
                            <InputError :message="formEmpresa.errors.email" />
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <label
                            class="flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-foreground"
                        >
                            <input
                                type="checkbox"
                                v-model="formEmpresa.is_active"
                                class="size-4 rounded text-primary focus:ring-primary"
                            />
                            <span>Empresa Activa en el Sistema</span>
                        </label>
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

    <!-- ── MODAL: Confirmar Eliminación Empresa ──────────────────────────── -->
    <ConfirmDialog
        :open="showDeleteDialog"
        :title="`¿Eliminar empresa ${empresaAEliminar?.nombre}?`"
        description="Se eliminará la empresa y todas sus configuraciones asociadas. Esta acción no se puede deshacer."
        confirm-label="Sí, Eliminar"
        variant="destructive"
        @update:open="(val) => (showDeleteDialog = val)"
        @confirm="ejecutarEliminar"
    />
</template>
