<script setup lang="ts">
import {
    CheckCircle2,
    Clock,
    Loader2,
    Printer,
    RefreshCw,
    XCircle,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { dinero } from '@/lib/facturacion';
import type { ComprobanteResumen } from '@/types/models/comprobante';

const props = defineProps<{
    comprobante: ComprobanteResumen | null;
    reintentando: boolean;
}>();

defineEmits<{ reintentar: [comprobante: ComprobanteResumen] }>();

const abierto = defineModel<boolean>('abierto', { required: true });

const estado = computed(() => {
    switch (props.comprobante?.estado) {
        case 'aceptado':
            return {
                texto: 'Aceptado',
                icono: CheckCircle2,
                clase: 'text-emerald-600',
            };
        case 'rechazado':
            return {
                texto: 'Rechazado',
                icono: XCircle,
                clase: 'text-destructive',
            };
        default:
            return {
                texto: 'Pendiente de respuesta',
                icono: Clock,
                clase: 'text-amber-600',
            };
    }
});
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent v-if="comprobante" class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <component
                        :is="estado.icono"
                        class="size-5"
                        :class="estado.clase"
                    />
                    {{
                        comprobante.tipo_documento === '01'
                            ? 'Factura'
                            : 'Boleta'
                    }}
                    {{ comprobante.numero }}
                </DialogTitle>
                <DialogDescription>
                    <span class="font-semibold" :class="estado.clase">{{
                        estado.texto
                    }}</span>
                    · {{ comprobante.cliente }} ·
                    {{ dinero(comprobante.total, comprobante.moneda) }}
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="comprobante.entorno === 'beta'"
                class="rounded-xs border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300"
            >
                Emitido en pruebas: no tiene valor tributario.
            </p>

            <p v-if="comprobante.mensaje" class="text-sm">
                <span
                    v-if="comprobante.codigo && comprobante.codigo !== '0'"
                    class="font-mono text-xs text-muted-foreground"
                    >{{ comprobante.codigo }} ·
                </span>
                {{ comprobante.mensaje }}
            </p>
            <ul
                v-if="comprobante.notas.length"
                class="list-inside list-disc text-xs text-muted-foreground"
            >
                <li v-for="nota in comprobante.notas" :key="nota">
                    {{ nota }}
                </li>
            </ul>
            <p
                v-if="comprobante.estado === 'pendiente'"
                class="text-xs text-muted-foreground"
            >
                El número queda reservado. Reintentar no crea otro comprobante.
            </p>
            <p
                v-if="comprobante.estado === 'rechazado'"
                class="text-xs text-muted-foreground"
            >
                Corrige el dato observado y emite uno nuevo: saldrá con el
                siguiente número.
            </p>

            <div class="grid grid-cols-2 gap-2">
                <Button v-if="comprobante.estado !== 'rechazado'" as-child>
                    <a
                        :href="comprobante.ticket_url"
                        target="_blank"
                        rel="noopener"
                    >
                        <Printer class="size-4" /> Ticket
                    </a>
                </Button>
                <Button as-child variant="outline">
                    <a
                        :href="comprobante.pdf_url"
                        target="_blank"
                        rel="noopener"
                    >
                        <img
                            src="/pdf.svg"
                            alt="PDF"
                            class="size-5 object-contain"
                        />
                        PDF A4
                    </a>
                </Button>
                <Button v-if="comprobante.xml_url" as-child variant="outline">
                    <a :href="comprobante.xml_url" download>
                        <img
                            src="/xml_cpe.svg"
                            alt="XML"
                            class="size-5 object-contain"
                        />
                        XML
                    </a>
                </Button>
                <Button v-if="comprobante.cdr_url" as-child variant="outline">
                    <a :href="comprobante.cdr_url" download>
                        <img
                            src="/cdr.svg"
                            alt="CDR"
                            class="size-5 object-contain"
                        />
                        CDR
                    </a>
                </Button>
                <Button
                    v-if="comprobante.reintentar_url"
                    type="button"
                    variant="outline"
                    :disabled="reintentando"
                    @click="$emit('reintentar', comprobante)"
                >
                    <Loader2 v-if="reintentando" class="size-4 animate-spin" />
                    <RefreshCw v-else class="size-4" />
                    Reintentar envío
                </Button>
            </div>

            <Button type="button" variant="secondary" @click="abierto = false">
                Nuevo comprobante
            </Button>
        </DialogContent>
    </Dialog>
</template>
