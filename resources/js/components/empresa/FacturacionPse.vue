<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CheckCircle2, CloudCog, Loader2 } from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { aTexto, aFecha } from '@/lib/vencimiento';
import type { EstadoPse } from '@/types/models/empresa';

const props = defineProps<{ empresaId: number; pse: EstadoPse }>();

const accion = ref<'registrar' | 'alta' | null>(null);
const errores = ref<Record<string, string>>({});
const alta = reactive({ sol_usuario: '', sol_clave: '', fecha_inicio: '' });

const procesando = computed(() => props.pse.estado === 'procesando');
const vinculado = computed(() =>
    ['vinculado', 'ya_vigente'].includes(props.pse.estado ?? ''),
);

/** SUNAT admite como mínimo el día siguiente, según la hora de Lima. */
const fechaMinima = computed(() => {
    const hoyLima = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'America/Lima',
    }).format(new Date());
    const fecha = aFecha(hoyLima);
    fecha.setDate(fecha.getDate() + 1);

    return aTexto(fecha);
});

const etiquetas: Record<string, string> = {
    procesando: 'En proceso',
    vinculado: 'Vinculado',
    ya_vigente: 'Ya vigente',
    credenciales_invalidas: 'Credenciales inválidas',
    error_sunat: 'Error de SUNAT',
    captcha_requerido: 'SUNAT pidió captcha',
    error: 'Error',
};

function enviar(
    nombre: 'registrar' | 'alta',
    datos: Record<string, string | null>,
): void {
    router.post(`/empresas/${props.empresaId}/pse/${nombre}`, datos, {
        // Solo se refresca el estado del PSE: no se pierde lo que se está editando.
        only: ['pse', 'flash', 'errors'],
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            accion.value = nombre;
            errores.value = {};
        },
        onSuccess: () => {
            alta.sol_clave = '';
        },
        onError: (recibidos) => {
            errores.value = recibidos;
        },
        onFinish: () => {
            accion.value = null;
        },
    });
}

// Mientras SUNAT procesa el alta se consulta el estado cada 5 segundos.
let temporizador: ReturnType<typeof setTimeout> | undefined;

function programarConsulta(): void {
    clearTimeout(temporizador);

    if (!procesando.value) {
        return;
    }

    temporizador = setTimeout(() => {
        router.reload({ only: ['pse'], onFinish: programarConsulta });
    }, 5000);
}

watch(procesando, programarConsulta, { immediate: true });
onBeforeUnmount(() => clearTimeout(temporizador));
</script>

<template>
    <div class="space-y-3">
        <p
            v-if="!pse.disponible"
            class="rounded-xs border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300"
        >
            El PSE aún no está habilitado en la plataforma. Contacta a tu
            proveedor.
        </p>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div
                class="space-y-3 rounded-xs border border-border/70 bg-muted/10 p-4"
            >
                <p class="flex items-center gap-2 text-xs font-bold">
                    <CloudCog class="size-3.5 text-primary" />
                    1. Registrar la empresa en Facturalo
                </p>
                <p class="text-[11px] text-muted-foreground">
                    Usa el RUC guardado y la dirección, ubigeo, departamento,
                    provincia y distrito de la sucursal principal.
                </p>
                <p
                    v-if="pse.registrada"
                    class="flex items-center gap-1.5 text-xs font-semibold text-emerald-600"
                >
                    <CheckCircle2 class="size-4" /> Empresa registrada
                </p>
                <Button
                    type="button"
                    size="sm"
                    :variant="pse.registrada ? 'outline' : 'default'"
                    :disabled="!pse.disponible || accion !== null"
                    @click="enviar('registrar', {})"
                >
                    <Loader2
                        v-if="accion === 'registrar'"
                        class="size-4 animate-spin"
                    />
                    {{
                        pse.registrada
                            ? 'Sincronizar sucursales'
                            : 'Registrar empresa'
                    }}
                </Button>
            </div>

            <div
                class="space-y-3 rounded-xs border border-border/70 bg-muted/10 p-4"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs font-bold">2. Alta PSE en SUNAT</p>
                    <span
                        v-if="pse.estado"
                        class="text-[10px] font-bold text-muted-foreground uppercase"
                    >
                        {{ etiquetas[pse.estado] ?? pse.estado }}
                    </span>
                </div>
                <p class="text-[11px] text-muted-foreground">
                    Solo se necesita para producción: en pruebas se emite sin
                    ella.
                </p>
                <p v-if="pse.mensaje" class="text-[11px] text-muted-foreground">
                    {{ pse.mensaje }}
                </p>
                <p
                    v-if="pse.fecha_inicio"
                    class="text-[11px] text-muted-foreground"
                >
                    Fecha de inicio:
                    {{ aFecha(pse.fecha_inicio).toLocaleDateString('es-PE') }}
                </p>

                <div v-if="pse.registrada && !vinculado" class="space-y-2.5">
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <div class="space-y-1">
                            <Label for="pse_sol_usuario" class="text-[11px]"
                                >Usuario SOL principal</Label
                            >
                            <Input
                                id="pse_sol_usuario"
                                v-model="alta.sol_usuario"
                                autocomplete="off"
                                maxlength="50"
                                :disabled="procesando"
                                @keydown.enter.prevent
                            />
                            <InputError :message="errores.sol_usuario" />
                        </div>
                        <div class="space-y-1">
                            <Label for="pse_sol_clave" class="text-[11px]"
                                >Clave SOL</Label
                            >
                            <Input
                                id="pse_sol_clave"
                                v-model="alta.sol_clave"
                                type="password"
                                autocomplete="new-password"
                                maxlength="100"
                                :disabled="procesando"
                                @keydown.enter.prevent
                            />
                            <InputError :message="errores.sol_clave" />
                        </div>
                        <div class="space-y-1">
                            <Label for="pse_fecha" class="text-[11px]"
                                >Fecha de inicio</Label
                            >
                            <Input
                                id="pse_fecha"
                                v-model="alta.fecha_inicio"
                                type="date"
                                :min="fechaMinima"
                                :disabled="procesando"
                                @keydown.enter.prevent
                            />
                            <InputError :message="errores.fecha_inicio" />
                        </div>
                    </div>
                    <p class="text-[10px] text-muted-foreground">
                        La Clave SOL principal se envía a Facturalo y este
                        sistema no la guarda.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="
                            !pse.disponible ||
                            procesando ||
                            accion !== null ||
                            !alta.sol_usuario ||
                            !alta.sol_clave
                        "
                        @click="
                            enviar('alta', {
                                sol_usuario: alta.sol_usuario,
                                sol_clave: alta.sol_clave,
                                fecha_inicio: alta.fecha_inicio || null,
                            })
                        "
                    >
                        <Loader2
                            v-if="procesando || accion === 'alta'"
                            class="size-4 animate-spin"
                        />
                        {{ procesando ? 'Registrando…' : 'Registrar PSE' }}
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
