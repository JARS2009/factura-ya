<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, Loader2, MapPin, Search, Store } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import type { Empresa } from '@/types/models/empresa';
import type { Sucursal } from '@/types/models/sucursal';
import type { User } from '@/types/models/user';

const props = defineProps<{
    open: boolean;
    user: User | null;
    empresas: Empresa[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const search = ref('');
const selectedEmpresaId = ref<string>('');
const selectedIds = ref<number[]>([]);
const sucursales = ref<Sucursal[]>([]);
const cargandoSucursales = ref(false);

const filteredSucursales = computed(() => {
    if (!search.value.trim()) return sucursales.value;
    const q = search.value.toLowerCase().trim();
    return sucursales.value.filter(
        (s) =>
            s.nombre.toLowerCase().includes(q) ||
            (s.codigo && s.codigo.toLowerCase().includes(q)),
    );
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen && props.user) {
            selectedIds.value = props.user.sucursales?.map((s) => s.id) ?? [];
            search.value = '';
            // Si hay empresas, preseleccionar la primera
            if (props.empresas.length > 0) {
                selectedEmpresaId.value = String(props.empresas[0].id);
            }
        }
    },
);

watch(selectedEmpresaId, async (empresaId) => {
    if (!empresaId) {
        sucursales.value = [];
        return;
    }
    cargandoSucursales.value = true;
    try {
        const response = await fetch(
            `/api/users/sucursales-by-empresa/${empresaId}`,
        );
        sucursales.value = await response.json();
    } catch {
        sucursales.value = [];
    } finally {
        cargandoSucursales.value = false;
    }
});

function toggle(id: number) {
    const idx = selectedIds.value.indexOf(id);
    if (idx === -1) {
        selectedIds.value.push(id);
    } else {
        selectedIds.value.splice(idx, 1);
    }
}

function isSelected(id: number): boolean {
    return selectedIds.value.includes(id);
}

const form = useForm({});

function submit() {
    if (!props.user) return;
    form.transform(() => ({ sucursal_ids: selectedIds.value })).post(
        `/users/${props.user.id}/assign-sucursales`,
        {
            onSuccess: () => emit('update:open', false),
            preserveScroll: true,
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-lg font-bold">
                    <MapPin class="size-5 text-foreground" />
                    <span>Asignar Sucursales</span>
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    Selecciona las sucursales donde podrá operar
                    <strong>{{ user?.name }}</strong>.
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-3 py-2">
                <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2">
                    <!-- Filtro por Empresa -->
                    <div class="space-y-1">
                        <label class="text-xs font-semibold text-foreground"
                            >Empresa</label
                        >
                        <select
                            v-model="selectedEmpresaId"
                            class="h-9.5 w-full rounded-xs border border-input bg-background px-3 py-2 text-sm text-foreground shadow-2xs transition-all focus:ring-2 focus:ring-primary focus:outline-none"
                        >
                            <option
                                v-for="e in empresas"
                                :key="e.id"
                                :value="String(e.id)"
                            >
                                {{ e.nombre }}
                            </option>
                        </select>
                    </div>

                    <!-- Buscador de sucursal -->
                    <div class="relative">
                        <Search
                            class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            placeholder="Buscar sucursal..."
                            class="rounded-xs pl-9"
                        />
                    </div>
                </div>

                <div
                    class="grid max-h-[min(24rem,45dvh)] grid-cols-1 content-start gap-2 overflow-y-auto rounded-xs border border-border/80 p-2 sm:grid-cols-2"
                >
                    <div
                        v-if="cargandoSucursales"
                        class="col-span-full p-6 text-center text-xs text-muted-foreground"
                    >
                        <Loader2
                            class="mx-auto mb-1 size-5 animate-spin text-primary"
                        />
                        Cargando sucursales...
                    </div>

                    <button
                        v-else
                        v-for="sucursal in filteredSucursales"
                        :key="sucursal.id"
                        type="button"
                        class="flex w-full min-w-0 cursor-pointer items-center justify-between gap-2 rounded-xs border px-3 py-2.5 text-left text-sm transition-colors hover:bg-muted/60"
                        :class="
                            isSelected(sucursal.id)
                                ? 'border-primary/50 bg-primary/5 font-semibold'
                                : 'border-border'
                        "
                        @click="toggle(sucursal.id)"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <div
                                class="flex size-4 shrink-0 items-center justify-center rounded-none border transition-colors"
                                :class="
                                    isSelected(sucursal.id)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-input'
                                "
                            >
                                <Check
                                    v-if="isSelected(sucursal.id)"
                                    class="size-3 stroke-[3]"
                                />
                            </div>
                            <div class="min-w-0">
                                <p
                                    class="truncate text-xs font-semibold text-foreground"
                                >
                                    {{ sucursal.nombre }}
                                </p>
                                <p
                                    class="font-mono text-[11px] text-muted-foreground"
                                >
                                    {{
                                        sucursal.codigo
                                            ? `Cód: ${sucursal.codigo}`
                                            : 'Sede'
                                    }}
                                    <span
                                        v-if="sucursal.es_principal"
                                        class="font-semibold text-emerald-600"
                                    >
                                        (Principal)</span
                                    >
                                </p>
                            </div>
                        </div>

                        <span
                            v-if="isSelected(sucursal.id)"
                            class="shrink-0 text-[10px] font-bold tracking-wider text-emerald-600 uppercase dark:text-emerald-400"
                        >
                            Asignada
                        </span>
                    </button>

                    <div
                        v-if="
                            !cargandoSucursales &&
                            filteredSucursales.length === 0
                        "
                        class="col-span-full p-6 text-center text-xs text-muted-foreground"
                    >
                        No hay sucursales disponibles en esta empresa.
                    </div>
                </div>
            </div>

            <DialogFooter>
                <Button
                    variant="outline"
                    class="rounded-xs"
                    :disabled="form.processing"
                    @click="emit('update:open', false)"
                >
                    Cancelar
                </Button>
                <Button
                    type="button"
                    :disabled="form.processing"
                    class="cursor-pointer gap-1.5 rounded-xs bg-primary text-primary-foreground hover:bg-primary/90"
                    @click="submit"
                >
                    <Loader2
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />
                    <Check v-else class="size-4" />
                    <span>Guardar Asignación</span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
