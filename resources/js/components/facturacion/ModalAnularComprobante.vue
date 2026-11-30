<script setup lang="ts">
import { AlertTriangle, Ban, Loader2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export interface ComprobanteAnulable {
    id: number;
    tipo_documento: string;
    tipo_label: string;
    numero: string;
    moneda: string;
    mto_imp_venta: number;
    metodo_emision: string;
}

const props = defineProps<{
    open: boolean;
    comprobante: ComprobanteAnulable | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', val: boolean): void;
    (e: 'anulado'): void;
}>();

const MOTIVOS_RAPIDOS = [
    'Error en los datos del cliente',
    'Error en el importe',
    'Operación no realizada',
    'Comprobante duplicado',
];

const motivo = ref('');
const error = ref('');
const enviando = ref(false);

watch(
    () => props.open,
    (abierto) => {
        if (abierto) {
            motivo.value = '';
            error.value = '';
        }
    },
);

function formatMoney(v: number, moneda: string): string {
    const simbolo = moneda === 'USD' ? 'US$' : 'S/';

    return `${simbolo} ${Number(v ?? 0).toFixed(2)}`;
}

async function anular(): Promise<void> {
    if (!props.comprobante || enviando.value) {
        return;
    }

    if (motivo.value.trim().length < 3) {
        error.value = 'Ingresa el motivo de la anulación (mínimo 3 caracteres).';
        return;
    }

    enviando.value = true;
    error.value = '';

    try {
        const csrfToken =
            (
                document.querySelector(
                    'meta[name="csrf-token"]',
                ) as HTMLMetaElement | null
            )?.content || '';

        const res = await fetch(
            `/facturacion/comprobantes/${props.comprobante.id}/anular`,
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ motivo: motivo.value.trim() }),
            },
        );

        const data = await res.json().catch(() => null);

        if (!res.ok || data?.success === false) {
            const validacion = data?.errors
                ? String(Object.values(data.errors)[0])
                : null;
            error.value =
                validacion ||
                data?.error ||
                data?.message ||
                'No se pudo anular el comprobante.';
            return;
        }

        if (data?.status === 'accepted') {
            toast.success(
                data?.message || 'Comprobante anulado correctamente ante SUNAT.',
            );
        } else {
            toast.info(
                data?.message ||
                    'Baja enviada a SUNAT. Consulta el estado en unos minutos.',
            );
        }

        emit('anulado');
        emit('update:open', false);
    } catch {
        error.value = 'Error de conexión. Intenta nuevamente.';
    } finally {
        enviando.value = false;
    }
}
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(v) => !enviando && emit('update:open', v)"
    >
        <DialogContent v-if="comprobante" class="rounded-xs sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-destructive">
                    <Ban class="size-5" />
                    Anular
                    {{
                        comprobante.tipo_documento === '03'
                            ? 'Boleta'
                            : 'Factura'
                    }}
                </DialogTitle>
                <DialogDescription>
                    <strong>{{ comprobante.numero }}</strong>
                    por un total de
                    <strong>{{
                        formatMoney(
                            comprobante.mto_imp_venta,
                            comprobante.moneda,
                        )
                    }}</strong
                    >.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-3 py-1 text-xs">
                <div
                    class="flex gap-2 rounded-xs border border-amber-300 bg-amber-50/70 p-3 text-amber-800 dark:border-amber-800 dark:bg-amber-950/20 dark:text-amber-300"
                >
                    <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                    <p class="leading-relaxed">
                        Se enviará una <strong>Comunicación de Baja</strong> a
                        SUNAT{{
                            comprobante.metodo_emision === 'pse'
                                ? ' mediante Facturalo PSE'
                                : ''
                        }}. Esta acción no se puede deshacer. SUNAT admite la
                        baja dentro de los 7 días calendario desde la emisión;
                        pasado ese plazo corresponde emitir una Nota de Crédito.
                    </p>
                </div>

                <div class="space-y-1.5">
                    <label for="motivo-baja" class="font-bold text-foreground">
                        Motivo de la anulación *
                    </label>
                    <textarea
                        id="motivo-baja"
                        v-model="motivo"
                        rows="3"
                        maxlength="255"
                        placeholder="Ej: Error en los datos del cliente"
                        class="w-full rounded-xs border border-input bg-background px-2.5 py-2 text-xs focus:ring-2 focus:ring-primary focus:outline-none"
                        :disabled="enviando"
                    />
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="m in MOTIVOS_RAPIDOS"
                            :key="m"
                            type="button"
                            class="cursor-pointer rounded-xs border border-border bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            :disabled="enviando"
                            @click="motivo = m"
                        >
                            {{ m }}
                        </button>
                    </div>
                </div>

                <p
                    v-if="error"
                    class="rounded-xs border border-destructive/30 bg-destructive/10 px-2.5 py-2 font-semibold text-destructive"
                >
                    {{ error }}
                </p>
            </div>

            <DialogFooter class="gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    class="cursor-pointer rounded-xs"
                    :disabled="enviando"
                    @click="emit('update:open', false)"
                >
                    Cancelar
                </Button>
                <Button
                    variant="destructive"
                    size="sm"
                    class="cursor-pointer gap-1.5 rounded-xs"
                    :disabled="enviando"
                    @click="anular"
                >
                    <Loader2 v-if="enviando" class="size-3.5 animate-spin" />
                    <Ban v-else class="size-3.5" />
                    {{ enviando ? 'Enviando a SUNAT...' : 'Anular en SUNAT' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
