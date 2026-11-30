<script setup lang="ts">
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Building2,
    ExternalLink,
    Globe,
    Loader2Icon,
    Pencil,
    Plus,
    Power,
    Save,
    Store,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import TenantDocumentQuotaFields from '@/components/admin/TenantDocumentQuotaFields.vue';
import TenantPlanFields from '@/components/admin/TenantPlanFields.vue';
import TenantUserFormModal from '@/components/admin/TenantUserFormModal.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    Tenant,
    TenantEmpresa,
    TenantRole,
    TenantUsuario,
} from '@/types/models/tenant';

const props = defineProps<{
    tenant: Tenant;
    usuarios: TenantUsuario[];
    roles: TenantRole[];
    empresas: TenantEmpresa[];
    comprobantes_usados: number;
}>();

const form = useForm({
    name: props.tenant.name ?? '',
    email: props.tenant.email ?? '',
    is_active: props.tenant.is_active,
    expires_at: props.tenant.expires_at ?? '',
    max_users: (props.tenant.max_users ?? '') as number | string,
    max_companies: (props.tenant.max_companies ?? '') as number | string,
    document_plan: (props.tenant.max_documents === null
        ? 'unlimited'
        : 'limited') as 'unlimited' | 'limited',
    max_documents: (props.tenant.max_documents ?? '') as number | string,
});

const sinCupoDeUsuarios = computed(
    () =>
        props.tenant.max_users !== null &&
        props.usuarios.length >= props.tenant.max_users,
);

const page = usePage();

const showUserModal = ref(false);
const showDeleteDialog = ref(false);
const selectedUser = ref<TenantUsuario | null>(null);
const deletingUser = ref(false);

/** URL de acceso del cliente: {subdominio}.{dominio central}, con el mismo puerto actual. */
function tenantUrl(subdomain: string): string {
    const port = window.location.port ? `:${window.location.port}` : '';

    return `${window.location.protocol}//${subdomain}.${page.props.centralDomain}${port}`;
}

const submit = (): void => {
    form.put(`/admin/tenants/${props.tenant.id}`);
};

function openCreateUser(): void {
    selectedUser.value = null;
    showUserModal.value = true;
}

function openEditUser(usuario: TenantUsuario): void {
    selectedUser.value = usuario;
    showUserModal.value = true;
}

function toggleUsuarioActivo(usuario: TenantUsuario): void {
    router.post(
        `/admin/tenants/${props.tenant.id}/users/${usuario.id}/toggle`,
        {},
        { preserveScroll: true },
    );
}

function openDeleteUser(usuario: TenantUsuario): void {
    selectedUser.value = usuario;
    showDeleteDialog.value = true;
}

function confirmDeleteUser(): void {
    if (!selectedUser.value) {
        return;
    }

    deletingUser.value = true;
    router.delete(
        `/admin/tenants/${props.tenant.id}/users/${selectedUser.value.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                showDeleteDialog.value = false;
                selectedUser.value = null;
            },
            onFinish: () => {
                deletingUser.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="`Editar ${tenant.name || 'Tenant'}`" />

    <div class="flex-1 space-y-5 p-2.5 sm:p-3.5 lg:p-4">
        <!-- Encabezado compacto con metadatos -->
        <div
            class="flex flex-col gap-3 border-b border-border/60 pb-4 lg:flex-row lg:items-end lg:justify-between"
        >
            <div class="space-y-1">
                <Link
                    href="/admin/tenants"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                >
                    <ArrowLeft class="size-3.5" />
                    <span>Volver a Clientes</span>
                </Link>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1
                        class="text-2xl font-extrabold tracking-tight text-foreground"
                    >
                        Editar Tenant
                    </h1>
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-xs border px-2 py-0.5 text-[11px] font-bold tracking-wider uppercase',
                            tenant.is_active
                                ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                : 'border-border bg-muted text-muted-foreground',
                        ]"
                    >
                        <span
                            :class="[
                                'size-1.5',
                                tenant.is_active
                                    ? 'animate-pulse bg-emerald-500'
                                    : 'bg-muted-foreground',
                            ]"
                        />
                        <span>{{
                            tenant.is_active
                                ? 'Tenant Activo'
                                : 'Tenant Inactivo'
                        }}</span>
                    </span>
                </div>
                <p class="text-xs text-muted-foreground">
                    Administra los datos generales, estado y cuentas de acceso
                    de
                    <span class="font-semibold text-foreground">{{
                        tenant.name
                    }}</span
                    >.
                </p>
            </div>

            <div
                class="flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-xs border border-border/70 bg-muted/20 px-3 py-2 text-xs"
            >
                <div class="text-muted-foreground">
                    UUID:
                    <span
                        class="ml-1 font-mono font-semibold text-foreground select-all"
                        >{{ tenant.id }}</span
                    >
                </div>
                <div
                    v-if="tenant.domains && tenant.domains.length > 0"
                    class="flex items-center gap-1.5"
                >
                    <Globe class="size-3.5 text-primary" />
                    <a
                        v-for="d in tenant.domains"
                        :key="d.id"
                        :href="tenantUrl(d.domain)"
                        target="_blank"
                        class="inline-flex items-center gap-1 font-mono font-bold text-primary hover:underline"
                    >
                        <span>{{ tenantUrl(d.domain) }}</span>
                        <ExternalLink class="size-3" />
                    </a>
                </div>
            </div>
        </div>

        <!-- Grid principal: Datos del Negocio (izquierda) + Usuarios (derecha) -->
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
            <!-- Datos del Negocio -->
            <form @submit.prevent="submit" class="lg:col-span-4">
                <Card class="border-border/80 shadow-xs">
                    <CardHeader class="border-b border-border/60 pb-3">
                        <div class="flex items-center gap-2">
                            <Store class="size-4 text-primary" />
                            <CardTitle
                                class="text-base font-bold text-foreground"
                                >Datos del Negocio</CardTitle
                            >
                        </div>
                        <CardDescription class="text-xs text-muted-foreground">
                            Información principal y acceso de la cuenta.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4 p-5">
                        <div class="space-y-1.5">
                            <Label for="name" class="text-xs font-semibold">
                                Nombre del Negocio
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                type="text"
                                placeholder="Ej. Mi Negocio"
                                class="h-9 rounded-xs text-sm"
                                required
                            />
                            <p
                                v-if="form.errors.name"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.name }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="email" class="text-xs font-semibold">
                                Correo de Contacto
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="email"
                                v-model="form.email"
                                type="email"
                                placeholder="contacto@negocio.com"
                                class="h-9 rounded-xs text-sm"
                                required
                            />
                            <p
                                v-if="form.errors.email"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.email }}
                            </p>
                        </div>

                        <TenantPlanFields
                            v-model:expires-at="form.expires_at"
                            v-model:max-users="form.max_users"
                            v-model:max-companies="form.max_companies"
                            :errors="form.errors"
                            :vencimiento-actual="tenant.expires_at"
                            :usuarios="usuarios.length"
                            :empresas="empresas.length"
                        />

                        <TenantDocumentQuotaFields
                            v-model:plan="form.document_plan"
                            v-model:maximo="form.max_documents"
                            :errors="form.errors"
                            :total-actual="tenant.max_documents"
                            :usados="comprobantes_usados"
                        />

                        <div class="pt-1">
                            <label
                                class="inline-flex cursor-pointer items-center gap-2 select-none"
                            >
                                <input
                                    v-model="form.is_active"
                                    type="checkbox"
                                    class="size-4 rounded border-border text-primary focus:ring-primary"
                                />
                                <span
                                    class="text-sm font-medium text-foreground"
                                    >Habilitar acceso (Tenant Activo)</span
                                >
                            </label>
                            <p
                                class="mt-0.5 ml-6 text-[11px] text-muted-foreground"
                            >
                                Si se desactiva, los usuarios de este subdominio
                                no podrán iniciar sesión.
                            </p>
                        </div>
                    </CardContent>
                    <CardFooter
                        class="flex items-center justify-end gap-2 border-t border-border/60 bg-muted/10 px-5 py-3"
                    >
                        <Link
                            href="/admin/tenants"
                            class="rounded-xs border border-border px-3 py-1.5 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                        >
                            Cancelar
                        </Link>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="form.processing"
                            class="gap-1.5 rounded-xs"
                        >
                            <Loader2Icon
                                v-if="form.processing"
                                class="size-3.5 animate-spin"
                            />
                            <Save v-else class="size-3.5" />
                            <span>{{
                                form.processing
                                    ? 'Guardando...'
                                    : 'Guardar Cambios'
                            }}</span>
                        </Button>
                    </CardFooter>
                </Card>
            </form>

            <!-- Usuarios del Tenant -->
            <Card class="min-w-0 border-border/80 shadow-xs lg:col-span-8">
                <CardHeader
                    class="flex flex-row items-center justify-between gap-3 border-b border-border/60 pb-3"
                >
                    <div>
                        <div class="flex items-center gap-2">
                            <Users class="size-4 text-primary" />
                            <CardTitle
                                class="text-base font-bold text-foreground"
                            >
                                Usuarios ({{ usuarios.length }})
                            </CardTitle>
                        </div>
                        <CardDescription class="text-xs text-muted-foreground">
                            Cuentas registradas en este cliente.
                            <span v-if="tenant.max_users !== null">
                                {{ usuarios.length }} de {{ tenant.max_users }}
                                permitidas.
                            </span>
                        </CardDescription>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        class="gap-1.5 rounded-xs"
                        :disabled="sinCupoDeUsuarios"
                        :title="
                            sinCupoDeUsuarios
                                ? 'Límite alcanzado: amplíalo para agregar más'
                                : undefined
                        "
                        @click="openCreateUser"
                    >
                        <Plus class="size-3.5" />
                        <span>Nuevo Usuario</span>
                    </Button>
                </CardHeader>
                <CardContent class="overflow-x-auto p-0">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-border/60 bg-muted/30 text-xs font-bold text-muted-foreground uppercase"
                            >
                                <th class="px-4 py-2.5">Usuario</th>
                                <th class="px-4 py-2.5">DNI</th>
                                <th class="px-4 py-2.5">Rol</th>
                                <th class="px-4 py-2.5">Estado</th>
                                <th class="px-4 py-2.5 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/60">
                            <tr
                                v-for="usuario in usuarios"
                                :key="usuario.id"
                                class="transition-colors hover:bg-muted/20"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="font-semibold text-foreground">
                                        {{ usuario.name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ usuario.email }}
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 font-mono text-xs">
                                    {{ usuario.num_doc ?? '—' }}
                                </td>
                                <td class="px-4 py-2.5 text-xs">
                                    {{ usuario.rol ?? 'Sin rol' }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <Badge
                                        :variant="
                                            usuario.is_active
                                                ? 'default'
                                                : 'secondary'
                                        "
                                    >
                                        {{
                                            usuario.is_active
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}
                                    </Badge>
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <MenuAcciones :nombre="usuario.name">
                                        <DropdownMenuItem
                                            @select="openEditUser(usuario)"
                                        >
                                            <Pencil />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @select="
                                                toggleUsuarioActivo(usuario)
                                            "
                                        >
                                            <Power />
                                            {{
                                                usuario.is_active
                                                    ? 'Desactivar'
                                                    : 'Activar'
                                            }}
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            @select="openDeleteUser(usuario)"
                                        >
                                            <Trash2 />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </MenuAcciones>
                                </td>
                            </tr>
                            <tr v-if="usuarios.length === 0">
                                <td
                                    colspan="5"
                                    class="px-4 py-6 text-center text-xs text-muted-foreground"
                                >
                                    Este cliente no tiene usuarios registrados.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>

        <!-- Empresas del Tenant -->
        <Card class="min-w-0 border-border/80 shadow-xs">
            <CardHeader class="border-b border-border/60 pb-3">
                <div class="flex items-center gap-2">
                    <Building2 class="size-4 text-primary" />
                    <CardTitle class="text-base font-bold text-foreground">
                        Empresas ({{ empresas.length }})
                    </CardTitle>
                </div>
                <CardDescription class="text-xs text-muted-foreground">
                    Empresas registradas en este cliente.
                </CardDescription>
            </CardHeader>
            <CardContent class="overflow-x-auto p-0">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-border/60 bg-muted/30 text-xs font-bold text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-2.5">Empresa</th>
                            <th class="px-4 py-2.5">RUC</th>
                            <th class="px-4 py-2.5 text-center">Sedes</th>
                            <th class="px-4 py-2.5">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr v-for="empresa in empresas" :key="empresa.id">
                            <td class="px-4 py-2.5">
                                <div class="font-semibold text-foreground">
                                    {{ empresa.nombre }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ empresa.razon_social }}
                                </div>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs">
                                {{ empresa.ruc }}
                            </td>
                            <td class="px-4 py-2.5 text-center text-xs">
                                {{ empresa.sucursales_count }}
                            </td>
                            <td class="px-4 py-2.5">
                                <Badge
                                    :variant="
                                        empresa.is_active
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{
                                        empresa.is_active
                                            ? 'Activa'
                                            : 'Inactiva'
                                    }}
                                </Badge>
                            </td>
                        </tr>
                        <tr v-if="empresas.length === 0">
                            <td
                                colspan="4"
                                class="px-4 py-5 text-center text-xs text-muted-foreground"
                            >
                                Este cliente aún no registra empresas.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <!-- Modales de Usuario -->
        <TenantUserFormModal
            v-model:open="showUserModal"
            :tenant-id="tenant.id"
            :user="selectedUser"
            :roles="roles"
        />

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="Eliminar usuario"
            :description="`¿Estás seguro de eliminar a ${selectedUser?.name ?? 'este usuario'}? Esta cuenta dejará de tener acceso al tenant.`"
            confirm-label="Eliminar"
            :processing="deletingUser"
            @confirm="confirmDeleteUser"
        />
    </div>
</template>
