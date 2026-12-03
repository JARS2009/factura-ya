<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CloudCog,
    Loader2Icon,
    MessageCircle,
    Save,
    SearchCheck,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Clave = 'facturalo_user_token' | 'apiperu_token' | 'whatsapp_token';

interface EstadoToken {
    origen: 'panel' | 'entorno' | null;
    actualizado: string | null;
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Configuración', href: '/admin/configuracion' }],
    },
});

defineProps<{ estado: Record<Clave, EstadoToken> }>();

const servicios = [
    {
        clave: 'facturalo_user_token',
        titulo: 'PSE Facturalo',
        detalle:
            'Token de tu cuenta de Facturalo. Con él se registran las empresas de todos los clientes y se hace el Alta PSE.',
        etiqueta: 'Token de cuenta',
        ejemplo: 'user_sk_...',
        icono: CloudCog,
        enlace: 'https://console.facturalo.pe/register',
        textoEnlace: 'Crear cuenta en Facturalo',
    },
    {
        clave: 'apiperu_token',
        titulo: 'Consulta de DNI y RUC',
        detalle:
            'Token de ApiPeru. Autocompleta nombres, razón social y direcciones.',
        etiqueta: 'Token de ApiPeru',
        ejemplo: 'Pega el token',
        icono: SearchCheck,
        enlace: 'https://apiperu.dev',
        textoEnlace: 'Ir a ApiPeru',
    },
    {
        clave: 'whatsapp_token',
        titulo: 'WhatsApp',
        detalle:
            'Clave de la API del servicio de WhatsApp. Con ella se envían los comprobantes y se verifican los mensajes que llegan para emitir por WhatsApp.',
        etiqueta: 'Clave de la API',
        ejemplo: 'wa_...',
        icono: MessageCircle,
        enlace: '/admin/ia',
        textoEnlace: 'Claves de IA para entender los mensajes',
    },
] as const;

const form = useForm<Record<Clave, string>>({
    facturalo_user_token: '',
    apiperu_token: '',
    whatsapp_token: '',
});

const claveAQuitar = ref<Clave | null>(null);
const quitando = ref(false);

function guardar(): void {
    form.put('/admin/configuracion', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function quitar(): void {
    if (!claveAQuitar.value) {
        return;
    }

    quitando.value = true;
    router.delete(`/admin/configuracion/${claveAQuitar.value}`, {
        preserveScroll: true,
        onSuccess: () => {
            claveAQuitar.value = null;
        },
        onFinish: () => {
            quitando.value = false;
        },
    });
}

function etiquetaEstado(estado: EstadoToken): string {
    if (estado.origen === 'panel') {
        return 'Configurado';
    }

    return estado.origen === 'entorno'
        ? 'Tomado del servidor (.env)'
        : 'Sin configurar';
}
</script>

<template>
    <Head title="Configuración" />

    <div class="flex-1 space-y-5 p-2.5 sm:p-3.5 lg:p-4">
        <div class="space-y-1 border-b border-border/60 pb-4">
            <h1 class="text-2xl font-extrabold tracking-tight text-foreground">
                Configuración
            </h1>
            <p class="text-xs text-muted-foreground">
                Servicios externos de la plataforma. Valen para todos los
                clientes.
            </p>
        </div>

        <form class="space-y-4" @submit.prevent="guardar">
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card
                    v-for="servicio in servicios"
                    :key="servicio.clave"
                    class="rounded-xs"
                >
                    <CardHeader>
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <component
                                    :is="servicio.icono"
                                    class="size-4 text-primary"
                                />
                                {{ servicio.titulo }}
                            </CardTitle>
                            <Badge
                                :variant="
                                    estado[servicio.clave].origen
                                        ? 'default'
                                        : 'outline'
                                "
                            >
                                {{ etiquetaEstado(estado[servicio.clave]) }}
                            </Badge>
                        </div>
                        <CardDescription class="text-xs">
                            {{ servicio.detalle }}
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="space-y-2">
                        <Label :for="servicio.clave" class="text-xs">
                            {{ servicio.etiqueta }}
                        </Label>
                        <Input
                            :id="servicio.clave"
                            v-model="form[servicio.clave]"
                            type="password"
                            autocomplete="new-password"
                            maxlength="255"
                            class="font-mono"
                            :placeholder="
                                estado[servicio.clave].origen === 'panel'
                                    ? 'Guardado (vacío lo conserva)'
                                    : servicio.ejemplo
                            "
                        />
                        <InputError :message="form.errors[servicio.clave]" />

                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <a
                                :href="servicio.enlace"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-xs font-semibold text-primary hover:underline"
                            >
                                {{ servicio.textoEnlace }}
                            </a>
                            <Button
                                v-if="estado[servicio.clave].origen === 'panel'"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="claveAQuitar = servicio.clave"
                            >
                                <Trash2 class="size-3.5" />
                                Quitar token
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="flex justify-end">
                <Button type="submit" :disabled="form.processing">
                    <Loader2Icon
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />
                    <Save v-else class="size-4" />
                    Guardar configuración
                </Button>
            </div>
        </form>

        <ConfirmDialog
            :open="claveAQuitar !== null"
            title="¿Quitar el token?"
            description="Los clientes dejarán de poder usar este servicio, salvo que el servidor tenga otro token en su .env."
            confirm-label="Quitar"
            :processing="quitando"
            @update:open="claveAQuitar = null"
            @confirm="quitar"
        />
    </div>
</template>
