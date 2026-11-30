<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import LogoFactuNext from '@/components/shared/LogoFactuNext.vue';
import { home } from '@/routes';
</script>

<template>
    <Link
        :href="home()"
        class="inline-flex items-center rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
    >
        <LogoFactuNext />
    </Link>
</template>
