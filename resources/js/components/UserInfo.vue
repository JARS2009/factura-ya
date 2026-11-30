<script setup lang="ts">
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';

type Props = {
    user: User;
    showEmail?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

// Compute whether we should show the avatar image
const showAvatar = computed(
    () => props.user.avatar && props.user.avatar !== '',
);

const roleName = computed(() => {
    const r = (props.user as any)?.role;
    if (r && typeof r === 'object' && r.name) return r.name;
    if (typeof r === 'string') return r;
    return null;
});
</script>

<template>
    <Avatar
        class="h-8 w-8 shrink-0 overflow-hidden rounded-full border border-border/60 group-data-[collapsible=icon]:mx-auto"
    >
        <AvatarImage v-if="showAvatar" :src="user.avatar!" :alt="user.name" />
        <AvatarFallback
            class="flex items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary"
        >
            {{ getInitials(user.name) }}
        </AvatarFallback>
    </Avatar>

    <div
        class="grid min-w-0 flex-1 text-left text-sm leading-tight group-data-[collapsible=icon]:hidden"
    >
        <span
            class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100"
            >{{ user.name }}</span
        >
        <span class="truncate text-xs text-slate-500 dark:text-slate-400">
            {{ showEmail ? user.email : roleName || user.email }}
        </span>
    </div>
</template>
