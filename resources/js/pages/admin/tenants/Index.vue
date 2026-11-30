<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    CalendarClock,
    Check,
    CheckCircle2,
    ChevronDown,
    Clock,
    ExternalLink,
    Globe,
    Layers,
    Loader2Icon,
    Pencil,
    Plus,
    Power,
    Search,
    Sparkles,
    Store,
    Trash2,
    UserCheck,
    Users,
    XCircle,
} from '@lucide/vue';
import { ref, watch, computed } from 'vue';
import TenantDocumentQuotaFields from '@/components/admin/TenantDocumentQuotaFields.vue';
import TenantPlanFields from '@/components/admin/TenantPlanFields.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { aFecha, diasRestantes, hoy, sumarMeses } from '@/lib/vencimiento';
import type { PaginatedResponse, Tenant } from '@/types/models/tenant';

const props = defineProps<{
    tenants: PaginatedResponse<Tenant>;
    filters: { search?: string; tab?: string };
    counts?: { todos: number; activos: number; inactivos: number };
    central_domain: string;
}>();

const search = ref(props.filters?.search ?? '');
const activeTab = ref(props.filters?.tab ?? 'todos');
const isOpen = ref(false);

const currentPort =
    typeof window !== 'undefined' && window.location.port
        ? `:${window.location.port}`
        : '';

const formatTenantUrl = (subdomainOrDomain: string): string => {
    const host = subdomainOrDomain.includes('.')
        ? subdomainOrDomain
        : `${subdomainOrDomain}.${props.central_domain}`;
    return `${window.location.protocol}//${host}${currentPort}`;
};

const counts = computed(() => {
    return (
        props.counts ?? {
            todos: props.tenants.total ?? 0,
            activos: props.tenants.data.filter((t) => t.is_active).length,
            inactivos: props.tenants.data.filter((t) => !t.is_active).length,
        }
    );
});

const form = useForm({
    name: '',
    email: '',
    subdomain: '',
    admin_num_doc: '',
    admin_name: '',
    admin_email: '',
    admin_password: '',
    admin_password_confirmation: '',
    expires_at: sumarMeses(hoy(), 1),
    max_users: 5 as number | string,
    max_companies: 1 as number | string,
    document_plan: 'limited' as 'unlimited' | 'limited',
    max_documents: 100 as number | string,
    is_active: true,
});

const estadoVencimiento = (fecha: string) => {
    const dias = diasRestantes(fecha);

    if (dias < 0) {
        return { texto: 'Vencido', clase: 'text-destructive' };
    }

    const texto =
        dias === 0 ? 'Vence hoy' : `Quedan ${dias} día${dias === 1 ? '' : 's'}`;

    return {
        texto,
        clase:
            dias <= 7
                ? 'text-amber-600 dark:text-amber-400'
                : 'text-muted-foreground',
    };
};

/** El servidor exige minúsculas: se convierten mientras se escribe. */
const escribirSubdominio = (event: Event): void => {
    const campo = event.target as HTMLInputElement;
    campo.value = campo.value.toLowerCase();
    form.subdomain = campo.value;
};

const urlDeAcceso = computed(() =>
    formatTenantUrl(form.subdomain.trim() || 'andina'),
);

// ── Consulta online del DNI del primer usuario (RENIEC) ─────────────────────
const consultandoDni = ref(false);
const errorDni = ref('');
let dniTimeout: ReturnType<typeof setTimeout>;

async function consultarDni(dni: string): Promise<void> {
    consultandoDni.value = true;
    errorDni.value = '';

    try {
        const resp = await fetch(`/admin/api/dni/${dni}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await resp.json();

        if (!data.success) {
            errorDni.value =
                data.error || 'No se encontraron datos para el DNI.';

            return;
        }

        if (data.nombre_completo) {
            form.admin_name = data.nombre_completo;
        }
    } catch {
        errorDni.value = 'Error de conexión al consultar el DNI.';
    } finally {
        consultandoDni.value = false;
    }
}

watch(
    () => form.admin_num_doc,
    (value) => {
        clearTimeout(dniTimeout);
        errorDni.value = '';

        if (/^\d{8}$/.test(value)) {
            dniTimeout = setTimeout(() => consultarDni(value), 300);
        }
    },
);

const submit = (): void => {
    form.post('/admin/tenants', {
        preserveScroll: true,
        onSuccess: () => {
            isOpen.value = false;
            form.reset();
        },
    });
};

watch(isOpen, (value) => {
    if (!value) {
        form.reset();
        form.clearErrors();
    }
});

const setTab = (tab: string) => {
    activeTab.value = tab;
    router.get(
        '/admin/tenants',
        {
            search: search.value || undefined,
            tab: tab === 'todos' ? undefined : tab,
        },
        { preserveState: true, replace: true },
    );
};

let timer: ReturnType<typeof setTimeout> | null = null;
watch(search, (value) => {
    if (timer) clearTimeout(timer);

    timer = setTimeout(() => {
        router.get(
            '/admin/tenants',
            {
                search: value || undefined,
                tab: activeTab.value === 'todos' ? undefined : activeTab.value,
            },
            { preserveState: true, replace: true },
        );
    }, 300);
});

const toggleStatus = (tenant: Tenant): void => {
    router.post(
        `/admin/tenants/${tenant.id}/toggle`,
        {},
        {
            preserveScroll: true,
        },
    );
};

const eliminar = (tenant: Tenant): void => {
    if (
        !confirm(
            `¿Estás seguro de eliminar el cliente "${tenant.name}"?\n\nEsta acción es irreversible y eliminará su base de datos completa.`,
        )
    ) {
        return;
    }

    router.delete(`/admin/tenants/${tenant.id}`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Clientes" />

    <div class="flex-1 space-y-6 p-2.5 sm:p-3.5 lg:p-4">
        <!-- Header -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2">
                    <span
                        class="inline-flex items-center rounded-xs border border-primary/20 bg-primary/10 px-2 py-0.5 text-[11px] font-bold tracking-wider text-primary uppercase"
                    >
                        Panel Super Administrador
                    </span>
                    <span class="font-mono text-xs text-muted-foreground">{{
                        central_domain
                    }}</span>
                </div>
                <h1
                    class="mt-1 text-2xl font-extrabold tracking-tight text-foreground sm:text-3xl"
                >
                    Gestión de Clientes (Tenants)
                </h1>
                <p class="text-sm text-muted-foreground">
                    Crea y administra instancias aisladas con su propia base de
                    datos y subdominio.
                </p>
            </div>

            <!-- Botón Crear Nuevo Tenant -->
            <Dialog v-model:open="isOpen">
                <DialogTrigger as-child>
                    <Button class="cursor-pointer gap-1.5 rounded-xs shadow-xs">
                        <Plus class="size-4" />
                        <span>Nuevo Cliente</span>
                    </Button>
                </DialogTrigger>
                <DialogContent
                    class="flex flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl lg:max-w-5xl"
                >
                    <!-- Cabecera Fija -->
                    <DialogHeader
                        class="shrink-0 border-b border-border bg-muted/20 px-6 py-4 pr-12"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xs bg-primary/10 text-primary"
                            >
                                <Building2 class="h-5 w-5" />
                            </div>
                            <div class="space-y-0.5">
                                <DialogTitle
                                    class="text-lg font-bold text-foreground"
                                    >Crear Nuevo Cliente</DialogTitle
                                >
                                <DialogDescription
                                    class="text-xs text-muted-foreground"
                                >
                                    Se creará automáticamente la base de datos
                                    física y el usuario administrador.
                                </DialogDescription>
                            </div>
                        </div>
                    </DialogHeader>

                    <!-- Dos columnas en escritorio; una sola (con scroll) en pantallas chicas -->
                    <form
                        class="flex min-h-0 flex-1 flex-col"
                        @submit.prevent="submit"
                    >
                        <div
                            class="grid min-h-0 flex-1 grid-cols-1 overflow-y-auto lg:grid-cols-2"
                        >
                            <!-- Sección 1: Datos del Cliente -->
                            <section class="min-w-0 space-y-4 p-6">
                                <div
                                    class="flex items-center gap-2 border-b border-border pb-2"
                                >
                                    <Store class="h-4 w-4 text-primary" />
                                    <h3
                                        class="text-sm font-bold text-foreground"
                                    >
                                        1. Datos del Cliente
                                    </h3>
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="tenant_name"
                                        class="gap-1 text-xs font-semibold"
                                    >
                                        Nombre del Negocio
                                        <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        id="tenant_name"
                                        v-model="form.name"
                                        type="text"
                                        placeholder="Ej. Comercial Andina"
                                        required
                                    />
                                    <InputError :message="form.errors.name" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="tenant_subdomain"
                                        class="gap-1 text-xs font-semibold"
                                    >
                                        Subdominio
                                        <span class="text-destructive">*</span>
                                    </Label>
                                    <div
                                        class="flex h-9.5 overflow-hidden rounded-xs border border-input bg-background shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
                                    >
                                        <input
                                            id="tenant_subdomain"
                                            :value="form.subdomain"
                                            type="text"
                                            placeholder="andina"
                                            autocapitalize="none"
                                            autocomplete="off"
                                            spellcheck="false"
                                            maxlength="63"
                                            class="w-full min-w-0 flex-1 rounded-none bg-transparent px-3 font-mono text-sm outline-none"
                                            required
                                            @input="escribirSubdominio"
                                        />
                                        <span
                                            class="inline-flex shrink-0 items-center border-l border-input bg-muted px-2 font-mono text-xs text-muted-foreground sm:px-3 sm:text-sm"
                                        >
                                            .{{ central_domain }}
                                        </span>
                                    </div>
                                    <InputError
                                        :message="form.errors.subdomain"
                                    />
                                    <div
                                        class="flex items-start gap-2 rounded-xs border border-dashed border-primary/30 bg-primary/5 px-3 py-2"
                                    >
                                        <Globe
                                            class="mt-0.5 size-3.5 shrink-0 text-primary"
                                        />
                                        <div class="min-w-0 text-xs">
                                            <p class="text-muted-foreground">
                                                URL de acceso del cliente
                                            </p>
                                            <p
                                                class="font-mono font-semibold break-all"
                                                :class="
                                                    form.subdomain
                                                        ? 'text-foreground'
                                                        : 'text-muted-foreground'
                                                "
                                            >
                                                {{ urlDeAcceso }}
                                            </p>
                                        </div>
                                    </div>
                                    <p
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Minúsculas, números y guiones, sin
                                        espacios.
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="tenant_email"
                                        class="gap-1 text-xs font-semibold"
                                    >
                                        Email de Contacto
                                        <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        id="tenant_email"
                                        v-model="form.email"
                                        type="email"
                                        placeholder="contacto@empresa.com"
                                        required
                                    />
                                    <InputError :message="form.errors.email" />
                                </div>
                            </section>

                            <!-- Sección 2: Administrador del Cliente -->
                            <section
                                class="min-w-0 space-y-4 border-t border-border bg-muted/20 p-6 lg:border-t-0 lg:border-l"
                            >
                                <div
                                    class="flex items-center gap-2 border-b border-border pb-2"
                                >
                                    <UserCheck class="h-4 w-4 text-primary" />
                                    <h3
                                        class="text-sm font-bold text-foreground"
                                    >
                                        2. Cuenta Administradora del Cliente
                                    </h3>
                                </div>

                                <div class="space-y-1.5">
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <Label
                                            for="admin_num_doc"
                                            class="gap-1 text-xs font-semibold"
                                        >
                                            DNI del Administrador
                                            <span class="text-destructive"
                                                >*</span
                                            >
                                        </Label>
                                        <span
                                            v-if="consultandoDni"
                                            class="flex items-center gap-1 text-[11px] leading-none font-medium text-primary"
                                        >
                                            <Loader2Icon
                                                class="size-3.5 animate-spin"
                                            />
                                            Consultando...
                                        </span>
                                    </div>
                                    <Input
                                        id="admin_num_doc"
                                        v-model="form.admin_num_doc"
                                        inputmode="numeric"
                                        maxlength="8"
                                        placeholder="8 dígitos: con él iniciará sesión"
                                        class="font-mono"
                                        required
                                    />
                                    <InputError
                                        :message="
                                            form.errors.admin_num_doc ||
                                            errorDni
                                        "
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="admin_name"
                                        class="gap-1 text-xs font-semibold"
                                    >
                                        Nombre del Administrador
                                        <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        id="admin_name"
                                        v-model="form.admin_name"
                                        type="text"
                                        placeholder="Ej. Juan Pérez"
                                        required
                                    />
                                    <InputError
                                        :message="form.errors.admin_name"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="admin_email"
                                        class="gap-1 text-xs font-semibold"
                                    >
                                        Email de Acceso
                                        <span class="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        id="admin_email"
                                        v-model="form.admin_email"
                                        type="email"
                                        placeholder="admin@empresa.com"
                                        required
                                    />
                                    <InputError
                                        :message="form.errors.admin_email"
                                    />
                                </div>

                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="space-y-1.5">
                                        <Label
                                            for="admin_password"
                                            class="gap-1 text-xs font-semibold"
                                        >
                                            Contraseña
                                            <span class="text-destructive"
                                                >*</span
                                            >
                                        </Label>
                                        <Input
                                            id="admin_password"
                                            v-model="form.admin_password"
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="Mínimo 8 caracteres"
                                            required
                                        />
                                        <InputError
                                            :message="
                                                form.errors.admin_password
                                            "
                                        />
                                    </div>

                                    <div class="space-y-1.5">
                                        <Label
                                            for="admin_password_confirmation"
                                            class="gap-1 text-xs font-semibold"
                                        >
                                            Confirmar Contraseña
                                            <span class="text-destructive"
                                                >*</span
                                            >
                                        </Label>
                                        <Input
                                            id="admin_password_confirmation"
                                            v-model="
                                                form.admin_password_confirmation
                                            "
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="Repetir contraseña"
                                            required
                                        />
                                    </div>
                                </div>
                            </section>

                            <!-- Sección 3: Suscripción -->
                            <section
                                class="min-w-0 space-y-3 border-t border-border px-6 py-4 lg:col-span-2"
                            >
                                <div
                                    class="flex items-center gap-2 border-b border-border pb-2"
                                >
                                    <CalendarClock
                                        class="h-4 w-4 text-primary"
                                    />
                                    <h3
                                        class="text-sm font-bold text-foreground"
                                    >
                                        3. Suscripción y Límites
                                    </h3>
                                </div>
                                <TenantPlanFields
                                    v-model:expires-at="form.expires_at"
                                    v-model:max-users="form.max_users"
                                    v-model:max-companies="form.max_companies"
                                    :errors="form.errors"
                                    :minimo="hoy()"
                                    en-fila
                                />
                                <TenantDocumentQuotaFields
                                    v-model:plan="form.document_plan"
                                    v-model:maximo="form.max_documents"
                                    :errors="form.errors"
                                />
                            </section>
                        </div>

                        <!-- Footer Fijo -->
                        <DialogFooter
                            class="shrink-0 border-t border-border bg-muted/20 px-6 py-3"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="form.processing"
                                @click="isOpen = false"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                :disabled="form.processing"
                                class="gap-2"
                            >
                                <Loader2Icon
                                    v-if="form.processing"
                                    class="h-4 w-4 animate-spin"
                                />
                                <span>{{
                                    form.processing
                                        ? 'Creando base de datos...'
                                        : 'Crear Cliente'
                                }}</span>
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>

        <!-- 3 Métricas Cards -->
        <div class="grid gap-4 sm:grid-cols-3">
            <Card class="border-border/80 shadow-xs">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground"
                        >Total de Clientes</CardTitle
                    >
                    <Building2 class="size-4 text-primary" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-bold text-foreground">
                        {{ counts.todos }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Bases de datos independientes
                    </p>
                </CardContent>
            </Card>

            <Card class="border-border/80 shadow-xs">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground"
                        >Clientes Activos</CardTitle
                    >
                    <CheckCircle2
                        class="size-4 text-emerald-600 dark:text-emerald-400"
                    />
                </CardHeader>
                <CardContent>
                    <div
                        class="text-2xl font-bold text-emerald-600 dark:text-emerald-400"
                    >
                        {{ counts.activos }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        En servicio normal
                    </p>
                </CardContent>
            </Card>

            <Card class="border-border/80 shadow-xs">
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground"
                        >Clientes Inactivos</CardTitle
                    >
                    <XCircle class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-bold text-muted-foreground">
                        {{ counts.inactivos }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Acceso suspendido
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Filtros y Búsqueda -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <!-- Tabs -->
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    @click="setTab('todos')"
                    :class="[
                        'cursor-pointer rounded-xs px-3.5 py-1.5 text-xs font-bold tracking-wider uppercase transition-colors',
                        activeTab === 'todos'
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'bg-muted/70 text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                >
                    Todos ({{ counts.todos }})
                </button>
                <button
                    type="button"
                    @click="setTab('activos')"
                    :class="[
                        'cursor-pointer rounded-xs px-3.5 py-1.5 text-xs font-bold tracking-wider uppercase transition-colors',
                        activeTab === 'activos'
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'bg-muted/70 text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                >
                    Activos ({{ counts.activos }})
                </button>
                <button
                    type="button"
                    @click="setTab('inactivos')"
                    :class="[
                        'cursor-pointer rounded-xs px-3.5 py-1.5 text-xs font-bold tracking-wider uppercase transition-colors',
                        activeTab === 'inactivos'
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'bg-muted/70 text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                >
                    Inactivos ({{ counts.inactivos }})
                </button>
            </div>

            <!-- Buscador -->
            <div class="relative w-full sm:w-72">
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    type="search"
                    placeholder="Buscar cliente o email..."
                    class="h-9.5 rounded-xs pl-9 text-sm"
                />
            </div>
        </div>

        <!-- Tabla de Clientes -->
        <Card class="overflow-hidden rounded-xs border-border/80 shadow-xs">
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr
                                class="border-b border-border/60 bg-muted/30 text-left text-xs font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                <th class="px-4 py-3">Negocio / Tenant</th>
                                <th class="px-4 py-3">
                                    Subdominio / URL de Acceso
                                </th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3">Vencimiento</th>
                                <th class="px-4 py-3">Límites</th>
                                <th class="px-4 py-3">Fecha de Creación</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/60">
                            <tr
                                v-for="tenant in tenants.data"
                                :key="tenant.id"
                                class="transition-colors hover:bg-muted/20"
                            >
                                <td class="px-4 py-3">
                                    <div class="font-bold text-foreground">
                                        {{ tenant.name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ tenant.email }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div
                                        v-for="d in tenant.domains"
                                        :key="d.id"
                                        class="flex items-center gap-1.5"
                                    >
                                        <a
                                            :href="formatTenantUrl(d.domain)"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 font-mono text-xs text-primary hover:underline"
                                            title="Abrir tenant en nueva pestaña"
                                        >
                                            <span>{{
                                                formatTenantUrl(d.domain)
                                            }}</span>
                                            <ExternalLink class="size-3" />
                                        </a>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <button
                                        type="button"
                                        @click="toggleStatus(tenant)"
                                        :class="[
                                            'inline-flex cursor-pointer items-center gap-1 rounded-xs border px-2.5 py-0.5 text-[10px] font-bold tracking-wider uppercase transition-colors',
                                            tenant.is_active
                                                ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 hover:bg-emerald-500/20 dark:text-emerald-400'
                                                : 'border-border bg-muted text-muted-foreground hover:bg-muted/80',
                                        ]"
                                        :title="
                                            tenant.is_active
                                                ? 'Clic para desactivar'
                                                : 'Clic para activar'
                                        "
                                    >
                                        <span
                                            :class="[
                                                'size-1.5 rounded-none',
                                                tenant.is_active
                                                    ? 'animate-pulse bg-emerald-500'
                                                    : 'bg-muted-foreground',
                                            ]"
                                        />
                                        <span>{{
                                            tenant.is_active
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}</span>
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-xs whitespace-nowrap">
                                    <template v-if="tenant.expires_at">
                                        <div
                                            class="font-semibold text-foreground"
                                        >
                                            {{
                                                aFecha(
                                                    tenant.expires_at,
                                                ).toLocaleDateString('es-PE')
                                            }}
                                        </div>
                                        <div
                                            :class="
                                                estadoVencimiento(
                                                    tenant.expires_at,
                                                ).clase
                                            "
                                        >
                                            {{
                                                estadoVencimiento(
                                                    tenant.expires_at,
                                                ).texto
                                            }}
                                        </div>
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >Sin vencimiento</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    <div>
                                        Usuarios:
                                        {{ tenant.max_users ?? 'sin límite' }}
                                    </div>
                                    <div>
                                        Empresas:
                                        {{
                                            tenant.max_companies ?? 'sin límite'
                                        }}
                                    </div>
                                    <div>
                                        Comprobantes:
                                        {{
                                            tenant.max_documents ?? 'ilimitados'
                                        }}
                                    </div>
                                </td>
                                <td
                                    class="px-4 py-3 text-xs text-muted-foreground"
                                >
                                    {{
                                        new Date(
                                            tenant.created_at,
                                        ).toLocaleDateString('es-PE')
                                    }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                class="cursor-pointer gap-1.5"
                                                :aria-label="`Acciones de ${tenant.name}`"
                                            >
                                                Acciones
                                                <ChevronDown class="size-4" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="end"
                                            class="min-w-44"
                                        >
                                            <DropdownMenuItem
                                                v-if="tenant.domains?.[0]"
                                                as-child
                                            >
                                                <a
                                                    :href="
                                                        formatTenantUrl(
                                                            tenant.domains[0]
                                                                .domain,
                                                        )
                                                    "
                                                    target="_blank"
                                                >
                                                    <ExternalLink />
                                                    Ir al módulo
                                                </a>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="`/admin/tenants/${tenant.id}/edit`"
                                                    class="w-full"
                                                >
                                                    <Pencil />
                                                    Editar
                                                </Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                @select="eliminar(tenant)"
                                            >
                                                <Trash2 />
                                                Eliminar
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </td>
                            </tr>

                            <tr v-if="tenants.data.length === 0">
                                <td
                                    colspan="7"
                                    class="px-4 py-8 text-center text-sm text-muted-foreground"
                                >
                                    No se encontraron clientes registrados.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Paginación -->
        <div
            v-if="tenants.links && tenants.links.length > 3"
            class="flex flex-wrap items-center justify-end gap-1"
        >
            <Link
                v-for="link in tenants.links"
                :key="link.label"
                :href="link.url ?? ''"
                v-html="link.label"
                class="rounded-xs border px-3 py-1.5 text-xs font-semibold transition-colors"
                :class="{
                    'border-primary bg-primary text-primary-foreground':
                        link.active,
                    'border-border/60 text-foreground hover:bg-muted':
                        !link.active && link.url,
                    'pointer-events-none text-muted-foreground opacity-40':
                        !link.url,
                }"
            />
        </div>
    </div>
</template>
