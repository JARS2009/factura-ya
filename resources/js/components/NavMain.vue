<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
    title?: string;
}>();

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel v-if="title">{{ title }}</SidebarGroupLabel>
        <SidebarMenu class="space-y-1">
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="
                        item.activeUrl
                            ? isCurrentOrParentUrl(item.activeUrl)
                            : isCurrentUrl(item.href)
                    "
                    :tooltip="item.title"
                >
                    <Link
                        :href="item.href"
                        class="flex w-full items-center gap-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:gap-0"
                    >
                        <component
                            :is="item.icon"
                            class="size-5 shrink-0 group-data-[collapsible=icon]:mx-auto"
                        />
                        <span
                            class="truncate group-data-[collapsible=icon]:hidden"
                            >{{ item.title }}</span
                        >
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
            <!-- Entradas con formato propio dentro del mismo grupo -->
            <slot />
        </SidebarMenu>
    </SidebarGroup>
</template>
