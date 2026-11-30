<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import MarcaFactuNext from '@/components/shared/MarcaFactuNext.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const negocio = computed(() => page.props.currentTenant?.name);
</script>

<template>
    <header class="border-b bg-card">
        <div
            class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:px-6"
        >
            <div class="flex min-w-0 items-center gap-3">
                <MarcaFactuNext
                    class="shrink-0 text-[2rem] sm:text-[2.25rem]"
                />
                <span
                    v-if="negocio"
                    class="hidden truncate border-l pl-3 text-sm text-muted-foreground sm:block"
                >
                    {{ negocio }}
                </span>
            </div>

            <DropdownMenu v-if="usuario">
                <DropdownMenuTrigger
                    class="flex max-w-60 cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 max-sm:[&>div]:hidden"
                    :aria-label="`Cuenta de ${usuario.name}`"
                >
                    <UserInfo :user="usuario" />
                    <ChevronDown
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="min-w-56">
                    <UserMenuContent :user="usuario" />
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </header>
</template>
