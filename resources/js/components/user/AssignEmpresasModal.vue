<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Building2, Check, Loader2, Search } from '@lucide/vue';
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
const selectedIds = ref<number[]>([]);

const filteredEmpresas = computed(() => {
    if (!search.value.trim()) return props.empresas;
    const q = search.value.toLowerCase().trim();
    return props.empresas.filter(
        (e) =>
            e.nombre.toLowerCase().includes(q) || (e.ruc && e.ruc.includes(q)),
    );
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen && props.user) {
            selectedIds.value = props.user.empresas?.map((e) => e.id) ?? [];
            search.value = '';
        }
    },
);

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
    form.transform(() => ({ empresa_ids: selectedIds.value })).post(
        `/users/${props.user.id}/assign-empresas`,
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
                    <Building2 class="size-5 text-foreground" />
                    <span>Asignar Empresas</span>
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    Selecciona las empresas a las que tendrá acceso
                    <strong>{{ user?.name }}</strong>.
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-3 py-2">
                <div class="relative">
                    <Search
                        class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        placeholder="Buscar empresa por nombre o RUC..."
                        class="rounded-xs pl-9"
                    />
                </div>

                <div
                    class="grid max-h-[min(24rem,45dvh)] grid-cols-1 content-start gap-2 overflow-y-auto rounded-xs border border-border/80 p-2 sm:grid-cols-2"
                >
                    <button
                        v-for="empresa in filteredEmpresas"
                        :key="empresa.id"
                        type="button"
                        class="flex w-full min-w-0 cursor-pointer items-center justify-between gap-2 rounded-xs border px-3 py-2.5 text-left text-sm transition-colors hover:bg-muted/60"
                        :class="
                            isSelected(empresa.id)
                                ? 'border-primary/50 bg-primary/5 font-semibold'
                                : 'border-border'
                        "
                        @click="toggle(empresa.id)"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <div
                                class="flex size-4 shrink-0 items-center justify-center rounded-none border transition-colors"
                                :class="
                                    isSelected(empresa.id)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-input'
                                "
                            >
                                <Check
                                    v-if="isSelected(empresa.id)"
                                    class="size-3 stroke-[3]"
                                />
                            </div>
                            <div class="min-w-0">
                                <p
                                    class="truncate text-xs font-semibold text-foreground"
                                >
                                    {{ empresa.nombre }}
                                </p>
                                <p
                                    class="font-mono text-[11px] text-muted-foreground"
                                >
                                    RUC: {{ empresa.ruc }}
                                </p>
                            </div>
                        </div>

                        <span
                            v-if="isSelected(empresa.id)"
                            class="shrink-0 text-[10px] font-bold tracking-wider text-emerald-600 uppercase dark:text-emerald-400"
                        >
                            Asignada
                        </span>
                    </button>

                    <div
                        v-if="filteredEmpresas.length === 0"
                        class="col-span-full p-6 text-center text-xs text-muted-foreground"
                    >
                        No se encontraron empresas.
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
