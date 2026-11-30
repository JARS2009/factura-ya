<script setup lang="ts">
import { Check, ChevronsUpDown, Loader2, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { cn } from '@/lib/utils';

export interface Option {
    value: string | number;
    label: string;
}

const props = withDefaults(
    defineProps<{
        options: Option[];
        modelValue?: string | number | null;
        placeholder?: string;
        disabled?: boolean;
        class?: string;
        loading?: boolean;
        asyncSearch?: boolean;
    }>(),
    {
        placeholder: 'Selecciona...',
        disabled: false,
        loading: false,
        asyncSearch: false,
    }
);

const emit = defineEmits<{
    'update:modelValue': [value: any];
    'search': [query: string];
}>();

const open = ref(false);
const search = ref('');
const searchInput = ref<HTMLInputElement | null>(null);

const selectedLabel = computed(() => {
    if (props.modelValue === undefined || props.modelValue === null || props.modelValue === '') {
        return null;
    }

    return props.options.find(o => String(o.value) === String(props.modelValue))?.label ?? null;
});

const filteredOptions = computed(() => {
    if (props.asyncSearch) { return props.options; }
    if (!search.value) { return props.options; }

    return props.options.filter(o =>
        o.label.toLocaleLowerCase().includes(search.value.toLocaleLowerCase())
    );
});

watch(open, async (newVal) => {
    if (newVal) {
        search.value = '';
        if (props.asyncSearch) { emit('search', ''); }
        await nextTick();
        searchInput.value?.focus();
    }
});

function onSearchInput(val: string) {
    search.value = val;
    if (props.asyncSearch) { emit('search', val); }
}

function select(option: Option) {
    emit('update:modelValue', option.value);
    open.value = false;
    search.value = '';
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <!-- Trigger -->
        <PopoverTrigger as-child>
            <button
                type="button"
                :disabled="props.disabled"
                :title="selectedLabel ?? props.placeholder"
                :class="cn(
                    'flex h-8 w-full items-center justify-between rounded-xs border border-input bg-background px-3 py-1.5 text-xs shadow-xs focus:outline-none focus:ring-1 focus:ring-primary disabled:cursor-not-allowed disabled:opacity-50 text-left cursor-pointer transition-colors',
                    props.class
                )"
            >
                <span :class="selectedLabel ? 'text-foreground font-medium' : 'text-muted-foreground'" class="truncate mr-2">
                    {{ selectedLabel ?? props.placeholder }}
                </span>
                <ChevronsUpDown class="h-3.5 w-3.5 shrink-0 opacity-50" />
            </button>
        </PopoverTrigger>

        <!-- Dropdown Portalizado -->
        <PopoverPortal>
            <PopoverContent
                :side-offset="4"
                align="start"
                class="z-[200] min-w-[var(--reka-popper-anchor-width)] w-auto max-w-[min(420px,90vw)] overflow-hidden rounded-xs border border-border bg-popover text-popover-foreground shadow-md data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2"
            >
                <!-- Buscador -->
                <div class="flex items-center border-b border-border px-2 bg-popover">
                    <Loader2 v-if="props.loading" class="mr-2 h-3.5 w-3.5 shrink-0 animate-spin text-muted-foreground" />
                    <Search v-else class="mr-2 h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                    <input
                        ref="searchInput"
                        :value="search"
                        type="text"
                        placeholder="Buscar opción..."
                        class="flex h-8 w-full bg-transparent py-1.5 text-xs outline-none placeholder:text-muted-foreground text-foreground"
                        @input="onSearchInput(($event.target as HTMLInputElement).value)"
                        @keydown.escape="open = false"
                        @keydown.stop
                    />
                </div>

                <!-- Opciones -->
                <div class="max-h-60 overflow-y-auto p-1 bg-popover">
                    <div v-if="filteredOptions.length === 0" class="px-3 py-2 text-xs text-muted-foreground text-center">
                        Sin resultados.
                    </div>
                    <button
                        v-for="option in filteredOptions"
                        :key="option.value"
                        type="button"
                        :title="option.label"
                        class="relative flex w-full cursor-pointer items-center rounded-xs py-1.5 pl-2 pr-7 text-xs outline-none hover:bg-accent hover:text-accent-foreground text-left transition-colors"
                        :class="String(option.value) === String(props.modelValue) ? 'bg-accent/50 text-accent-foreground font-bold' : 'text-foreground'"
                        @click="select(option)"
                    >
                        <span class="whitespace-normal break-words leading-snug">{{ option.label }}</span>
                        <span v-if="String(option.value) === String(props.modelValue)" class="absolute right-2 flex h-3.5 w-3.5 items-center justify-center shrink-0 text-primary">
                            <Check class="h-3.5 w-3.5" />
                        </span>
                    </button>
                </div>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
