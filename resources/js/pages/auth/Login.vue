<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { ArrowBigUp, ArrowRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Iniciar sesión',
        description: 'Ingresa tus datos para continuar.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

// En el dominio central solo se ingresa con correo; en un cliente, también con DNI.
const page = usePage();
const esCentral = computed(() => page.props.isCentral);

const mayusculasActivas = ref(false);

function detectarMayusculas(evento: KeyboardEvent): void {
    mayusculasActivas.value = evento.getModifierState?.('CapsLock') ?? false;
}
</script>

<template>
    <Head title="Iniciar sesión" />

    <div
        v-if="status"
        role="status"
        class="mb-5 rounded-md bg-emerald-500/10 px-3 py-2 text-sm font-medium text-emerald-700 dark:text-emerald-400"
    >
        {{ status }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-2">
            <Label for="email">
                {{ esCentral ? 'Correo electrónico' : 'DNI o correo' }}
            </Label>
            <Input
                id="email"
                type="text"
                name="email"
                class="h-11"
                required
                v-focus
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                :aria-invalid="errors.email ? true : undefined"
                :placeholder="
                    esCentral
                        ? 'tucorreo@empresa.com'
                        : 'DNI (8 dígitos) o correo'
                "
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="password">Contraseña</Label>
            <PasswordInput
                id="password"
                name="password"
                class="h-11"
                required
                autocomplete="current-password"
                placeholder="Tu contraseña"
                :aria-invalid="errors.password ? true : undefined"
                @keydown="detectarMayusculas"
                @keyup="detectarMayusculas"
                @blur="mayusculasActivas = false"
            />
            <p
                v-if="mayusculasActivas"
                role="status"
                class="flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-400"
            >
                <ArrowBigUp class="size-3.5" />
                Bloq Mayús está activado
            </p>
            <InputError :message="errors.password" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <Label for="remember" class="flex items-center gap-2 font-normal">
                <Checkbox id="remember" name="remember" />
                <span>Recordarme</span>
            </Label>
            <TextLink v-if="canResetPassword" :href="request()" class="text-sm">
                ¿Olvidaste tu contraseña?
            </TextLink>
        </div>

        <Button
            type="submit"
            size="lg"
            class="group w-full"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            {{ processing ? 'Ingresando…' : 'Ingresar' }}
            <ArrowRight
                v-if="!processing"
                class="transition-transform group-hover:translate-x-0.5"
            />
        </Button>
    </Form>

    <PasskeyVerify class="mt-5" separator="o" separator-position="top" />

    <p class="mt-6 text-center text-sm text-muted-foreground">
        ¿No tienes una cuenta? Pídela a tu administrador.
    </p>
</template>
