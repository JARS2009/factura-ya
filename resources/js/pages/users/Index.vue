<script setup lang="ts">
import MenuAcciones from '@/components/shared/MenuAcciones.vue';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    Building2,
    MapPin,
    MessageCircle,
    MessageCircleOff,
    Pencil,
    Power,
    RotateCcw,
    Plus,
    Search,
    Shield,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import AssignEmpresasModal from '@/components/user/AssignEmpresasModal.vue';
import AssignSucursalesModal from '@/components/user/AssignSucursalesModal.vue';
import UserFormModal from '@/components/user/UserFormModal.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Empresa } from '@/types/models/empresa';
import type { Role, User, PaginatedResponse } from '@/types/models/user';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Usuarios', href: '/users' },
        ],
    },
});

const props = defineProps<{
    users: PaginatedResponse<User>;
    roles: Role[];
    empresas: Empresa[];
    filters: { search?: string; estado?: string };
    conteos: {
        todos: number;
        activos: number;
        inactivos: number;
        eliminados: number;
    };
    cupo: { usados: number; maximo: number | null };
}>();

const page = usePage();
const currentUser = computed(
    () => page.props.auth?.user as { id?: number } | null,
);

const search = ref(props.filters.search ?? '');
const showFormModal = ref(false);
const showDeleteDialog = ref(false);
const showAssignEmpresas = ref(false);
const showAssignSucursales = ref(false);
const selectedUser = ref<User | null>(null);

let searchTimeout: ReturnType<typeof setTimeout>;

const estado = ref(props.filters.estado ?? 'todos');

const tabs = computed(() => [
    { key: 'todos', label: 'Todos', count: props.conteos.todos },
    { key: 'activos', label: 'Activos', count: props.conteos.activos },
    { key: 'inactivos', label: 'Inactivos', count: props.conteos.inactivos },
    { key: 'eliminados', label: 'Eliminados', count: props.conteos.eliminados },
]);

function fetchUsers() {
    router.get(
        '/users',
        {
            search: search.value || undefined,
            estado: estado.value !== 'todos' ? estado.value : undefined,
        },
        { preserveState: true, replace: true },
    );
}

function setEstado(key: string) {
    estado.value = key;
    fetchUsers();
}

function restaurar(user: User) {
    router.post(`/users/${user.id}/restore`, {}, { preserveScroll: true });
}

function conectarWhatsapp(user: User) {
    router.post(`/users/${user.id}/whatsapp`, {}, { preserveScroll: true });
}

function desconectarWhatsapp(user: User) {
    router.delete(`/users/${user.id}/whatsapp`, { preserveScroll: true });
}

/** +51 987 654 321 */
function telefonoLegible(telefono: string): string {
    return telefono.length === 11 && telefono.startsWith('51')
        ? `+51 ${telefono.slice(2).replace(/(\d{3})(?=\d)/g, '$1 ')}`
        : `+${telefono}`;
}

function toggleActivo(user: User) {
    router.post(
        `/users/${user.id}/toggle-activo`,
        {},
        { preserveScroll: true },
    );
}

watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(fetchUsers, 300);
});

function openCreate() {
    selectedUser.value = null;
    showFormModal.value = true;
}

function openEdit(user: User) {
    selectedUser.value = user;
    showFormModal.value = true;
}

function openDelete(user: User) {
    selectedUser.value = user;
    showDeleteDialog.value = true;
}

function openAssignEmpresas(user: User) {
    selectedUser.value = user;
    showAssignEmpresas.value = true;
}

function openAssignSucursales(user: User) {
    selectedUser.value = user;
    showAssignSucursales.value = true;
}

function confirmDelete() {
    if (!selectedUser.value) return;
    router.delete(`/users/${selectedUser.value.id}`, {
        onSuccess: () => {
            showDeleteDialog.value = false;
            selectedUser.value = null;
        },
        preserveScroll: true,
    });
}

function goToPage(url: string | null) {
    if (url) router.get(url, {}, { preserveState: true });
}

function getInitials(name: string): string {
    return name
        .split(' ')
        .map((n) => n[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}
</script>

<template>
    <Head title="Usuarios" />

    <div class="flex h-full flex-1 flex-col gap-6 p-2.5 sm:p-3.5 lg:p-4">
        <!-- Encabezado y Botón Crear -->
        <div
            class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex size-11 items-center justify-center rounded-xs bg-primary text-primary-foreground shadow-xs"
                >
                    <Users class="size-6" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="text-xl font-extrabold tracking-tight text-foreground sm:text-2xl"
                        >
                            Gestión de Usuarios
                        </h1>
                        <Badge
                            variant="secondary"
                            class="rounded-xs font-mono text-xs font-semibold"
                        >
                            {{ users.total }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Administra los roles, accesos a empresas y sedes para el
                        personal del sistema.
                        <span v-if="cupo.maximo !== null" class="font-semibold">
                            {{ cupo.usados }} de {{ cupo.maximo }} usuarios del
                            plan.
                        </span>
                    </p>
                </div>
            </div>

            <Button
                type="button"
                class="cursor-pointer gap-2 rounded-xs bg-primary text-primary-foreground shadow-xs hover:bg-primary/90"
                @click="openCreate"
            >
                <Plus class="size-4 stroke-[2.5]" />
                <span>Nuevo Usuario</span>
            </Button>
        </div>

        <!-- Pestañas de estado -->
        <div class="flex gap-1 border-b border-border/60">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                class="-mb-px flex cursor-pointer items-center gap-2 border-b-2 px-4 py-2 text-sm font-semibold transition"
                :class="
                    estado === tab.key
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="setEstado(tab.key)"
            >
                {{ tab.label }}
                <Badge
                    variant="secondary"
                    class="rounded-xs font-mono text-[10px]"
                    >{{ tab.count }}</Badge
                >
            </button>
        </div>

        <!-- Filtros y Búsqueda -->
        <div class="flex items-center gap-3">
            <div class="relative w-full max-w-sm">
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    placeholder="Buscar por nombre, email o DNI..."
                    class="rounded-xs bg-card pl-9 shadow-2xs"
                />
            </div>
        </div>

        <!-- Tabla de Usuarios -->
        <div
            class="overflow-hidden rounded-xs border border-border/80 bg-card shadow-xs"
        >
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-border/60 bg-muted/40 text-xs font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            <th class="px-5 py-3.5">Usuario</th>
                            <th class="px-5 py-3.5">DNI / Documento</th>
                            <th class="px-5 py-3.5">Rol</th>
                            <th class="px-5 py-3.5">Empresas Asignadas</th>
                            <th class="px-5 py-3.5">Sucursales</th>
                            <th class="px-5 py-3.5 text-center">Estado</th>
                            <th class="px-5 py-3.5 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60 text-foreground">
                        <tr
                            v-for="user in users.data"
                            :key="user.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <!-- Usuario -->
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="flex size-10 shrink-0 items-center justify-center rounded-xs border border-primary/20 bg-primary/10 text-xs font-bold text-primary"
                                    >
                                        {{ getInitials(user.name) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-bold text-foreground"
                                        >
                                            {{ user.name }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{ user.email }}
                                        </p>
                                        <p
                                            v-if="user.telefono"
                                            class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground"
                                        >
                                            <MessageCircle
                                                class="size-3"
                                                :class="
                                                    user.whatsapp_conectado_at
                                                        ? 'text-primary'
                                                        : ''
                                                "
                                            />
                                            <span class="font-mono">{{
                                                telefonoLegible(user.telefono)
                                            }}</span>
                                            <span
                                                v-if="
                                                    user.whatsapp_conectado_at
                                                "
                                                class="font-semibold text-primary"
                                                >· WhatsApp conectado</span
                                            >
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <!-- DNI / Documento -->
                            <td
                                class="px-5 py-4 font-mono text-xs text-muted-foreground"
                            >
                                {{ user.num_doc || '—' }}
                            </td>

                            <!-- Rol -->
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center gap-1 rounded-xs px-2.5 py-0.5 text-[11px] font-bold tracking-wider uppercase"
                                    :class="
                                        user.role?.slug === 'super-admin'
                                            ? 'border border-purple-200/70 bg-purple-50 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300'
                                            : user.role?.slug === 'admin'
                                              ? 'border border-blue-200/70 bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300'
                                              : 'border border-zinc-200 bg-zinc-100 text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300'
                                    "
                                >
                                    <Shield class="size-3" />
                                    <span>{{
                                        user.role?.name || 'Sin Rol'
                                    }}</span>
                                </span>
                            </td>

                            <!-- Empresas Asignadas -->
                            <td class="px-5 py-4">
                                <div class="flex max-w-[200px] flex-wrap gap-1">
                                    <span
                                        v-if="user.role?.slug === 'super-admin'"
                                        class="inline-block rounded-xs border border-purple-200/60 bg-purple-50 px-2 py-0.5 text-[11px] font-semibold text-purple-700 dark:bg-purple-950/50 dark:text-purple-300"
                                    >
                                        ★ Todas las empresas
                                    </span>
                                    <template
                                        v-else-if="
                                            user.empresas &&
                                            user.empresas.length > 0
                                        "
                                    >
                                        <span
                                            v-for="emp in user.empresas.slice(
                                                0,
                                                2,
                                            )"
                                            :key="emp.id"
                                            class="inline-block max-w-[140px] truncate rounded-xs border border-border/60 bg-muted/80 px-2 py-0.5 text-[11px] font-medium text-foreground"
                                        >
                                            {{ emp.nombre }}
                                        </span>
                                        <span
                                            v-if="user.empresas.length > 2"
                                            class="inline-block rounded-xs bg-muted px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground"
                                        >
                                            +{{ user.empresas.length - 2 }}
                                        </span>
                                    </template>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground italic"
                                    >
                                        Ninguna
                                    </span>
                                </div>
                            </td>

                            <!-- Sucursales Asignadas -->
                            <td class="px-5 py-4">
                                <div class="flex max-w-[200px] flex-wrap gap-1">
                                    <span
                                        v-if="user.role?.slug === 'super-admin'"
                                        class="inline-block rounded-xs border border-emerald-200/60 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"
                                    >
                                        ★ Todas las sedes
                                    </span>
                                    <template
                                        v-else-if="
                                            user.sucursales &&
                                            user.sucursales.length > 0
                                        "
                                    >
                                        <span
                                            v-for="suc in user.sucursales.slice(
                                                0,
                                                2,
                                            )"
                                            :key="suc.id"
                                            class="inline-block max-w-[140px] truncate rounded-xs border border-emerald-200/60 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"
                                        >
                                            {{ suc.nombre }}
                                        </span>
                                        <span
                                            v-if="user.sucursales.length > 2"
                                            class="inline-block rounded-xs bg-muted px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground"
                                        >
                                            +{{ user.sucursales.length - 2 }}
                                        </span>
                                    </template>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground italic"
                                    >
                                        Ninguna
                                    </span>
                                </div>
                            </td>

                            <!-- Estado -->
                            <td class="px-5 py-4 text-center">
                                <span
                                    class="inline-flex items-center rounded-xs px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                    :class="
                                        user.is_active
                                            ? 'border border-emerald-200/60 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                            : 'border border-rose-200/60 bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300'
                                    "
                                >
                                    {{ user.is_active ? 'Activo' : 'Inactivo' }}
                                </span>
                            </td>

                            <!-- Acciones -->
                            <td class="px-5 py-4 text-right">
                                <MenuAcciones :nombre="user.name">
                                    <DropdownMenuItem
                                        v-if="estado === 'eliminados'"
                                        @select="restaurar(user)"
                                    >
                                        <RotateCcw />
                                        Restaurar
                                    </DropdownMenuItem>
                                    <template v-else>
                                        <DropdownMenuItem
                                            @select="openEdit(user)"
                                        >
                                            <Pencil />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="!user.whatsapp_conectado_at"
                                            @select="conectarWhatsapp(user)"
                                        >
                                            <MessageCircle />
                                            Conectar por WhatsApp
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="user.whatsapp_conectado_at"
                                            @select="desconectarWhatsapp(user)"
                                        >
                                            <MessageCircleOff />
                                            Desconectar WhatsApp
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @select="openAssignEmpresas(user)"
                                        >
                                            <Building2 />
                                            Asignar empresas
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @select="openAssignSucursales(user)"
                                        >
                                            <MapPin />
                                            Asignar sucursales
                                        </DropdownMenuItem>
                                        <!-- Nadie puede desactivarse ni eliminarse a sí mismo -->
                                        <template
                                            v-if="user.id !== currentUser?.id"
                                        >
                                            <DropdownMenuItem
                                                @select="toggleActivo(user)"
                                            >
                                                <Power />
                                                {{
                                                    user.is_active
                                                        ? 'Desactivar'
                                                        : 'Activar'
                                                }}
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                @select="openDelete(user)"
                                            >
                                                <Trash2 />
                                                Eliminar
                                            </DropdownMenuItem>
                                        </template>
                                    </template>
                                </MenuAcciones>
                            </td>
                        </tr>

                        <tr v-if="users.data.length === 0">
                            <td
                                colspan="7"
                                class="py-12 text-center text-muted-foreground"
                            >
                                <Users
                                    class="mx-auto mb-2 size-8 text-muted-foreground/60"
                                />
                                <p class="text-sm font-semibold">
                                    No se encontraron usuarios registrados.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginación -->
            <div
                v-if="users.last_page > 1"
                class="flex items-center justify-between border-t border-border/60 bg-muted/20 px-5 py-3"
            >
                <p class="text-xs text-muted-foreground">
                    Mostrando página
                    <span class="font-bold">{{ users.current_page }}</span> de
                    <span class="font-bold">{{ users.last_page }}</span>
                </p>
                <div class="flex items-center gap-1.5">
                    <button
                        v-for="(link, i) in users.links"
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

    <!-- Modales de Usuarios -->
    <UserFormModal
        :open="showFormModal"
        :user="selectedUser"
        :roles="roles"
        @update:open="(val) => (showFormModal = val)"
    />

    <AssignEmpresasModal
        :open="showAssignEmpresas"
        :user="selectedUser"
        :empresas="empresas"
        @update:open="(val) => (showAssignEmpresas = val)"
    />

    <AssignSucursalesModal
        :open="showAssignSucursales"
        :user="selectedUser"
        :empresas="empresas"
        @update:open="(val) => (showAssignSucursales = val)"
    />

    <ConfirmDialog
        :open="showDeleteDialog"
        :title="`¿Eliminar usuario ${selectedUser?.name}?`"
        description="El usuario perderá acceso al sistema y sus asignaciones serán eliminadas."
        confirm-label="Sí, Eliminar"
        variant="destructive"
        @update:open="(val) => (showDeleteDialog = val)"
        @confirm="confirmDelete"
    />
</template>
