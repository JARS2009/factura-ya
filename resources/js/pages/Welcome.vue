<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ReceiptText } from '@lucide/vue';
import { Button } from '@/components/ui/button';
</script>

<template>
    <Head title="Inicio" />

    <div
        class="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground"
    >
        <div
            class="flex size-14 items-center justify-center rounded-lg bg-primary text-primary-foreground"
        >
            <ReceiptText class="size-7" />
        </div>
        <div class="space-y-2">
            <h1 class="text-3xl font-bold tracking-tight">
                {{ $page.props.name }}
            </h1>
            <p class="max-w-md text-sm text-muted-foreground">
                Sistema de facturación. Cada cliente ingresa desde su propio
                subdominio.
            </p>
        </div>
        <!-- En el dominio raíz, /login redirige al panel de administración. -->
        <Button as-child>
            <a href="/login">Panel de administración</a>
        </Button>
    </div>
</template>
