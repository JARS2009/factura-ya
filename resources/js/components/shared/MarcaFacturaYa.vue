<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ReceiptText } from '@lucide/vue';
import { home } from '@/routes';
</script>

<template>
    <Link
        :href="home()"
        class="inline-flex items-center gap-2.5 rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
    >
        <span
            class="flex size-9 items-center justify-center rounded-md bg-primary text-primary-foreground"
        >
            <ReceiptText class="size-5" />
        </span>
        <span class="text-lg font-semibold tracking-tight">Factura Ya</span>
    </Link>
</template>
