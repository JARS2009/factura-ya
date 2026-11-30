<script setup lang="ts">
import { Check, CircleDot, Loader2, MapPin, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Establecimiento, PuntoGuia } from '@/types/models/guia';

/** Punto de partida o de llegada, a mano o eligiendo un establecimiento declarado en SUNAT. */
const props = defineProps<{
    extremo: 'partida' | 'llegada';
    establecimientos: Establecimiento[];
    puedeConsultar: boolean;
    consultando: boolean;
    /** Entre establecimientos propios SUNAT exige el código del local. */
    pideCodigo: boolean;
    aviso: string;
    error?: string;
}>();

const emit = defineEmits<{ consultar: [] }>();

const punto = defineModel<PuntoGuia>({ required: true });

const titulo = computed(() =>
    props.extremo === 'partida' ? 'Punto de partida' : 'Punto de llegada',
);
const variasDirecciones = computed(() => props.establecimientos.length > 1);

const elegido = computed(() =>
    props.establecimientos.find(
        (e) =>
            e.codigo === punto.value.cod_local &&
            e.direccion === punto.value.direccion,
    ),
);

const abierto = ref(false);
const filtro = ref('');
const filtrados = computed(() => {
    const texto = filtro.value.trim().toLocaleLowerCase();

    return props.establecimientos.filter((e) =>
        `${e.codigo} ${e.tipo} ${e.direccion} ${e.ubigeo}`
            .toLocaleLowerCase()
            .includes(texto),
    );
});

function abrir(): void {
    filtro.value = '';
    abierto.value = true;
}

/** Quien pide las direcciones quiere elegir: si llegan varias, se muestran. */
const esperando = ref(false);

function consultar(): void {
    esperando.value = true;
    emit('consultar');
}

watch(
    () => props.establecimientos,
    (lista) => {
        if (esperando.value && lista.length) {
            esperando.value = false;

            if (lista.length > 1) {
                abrir();
            }
        }
    },
);

function elegir(establecimiento: Establecimiento): void {
    punto.value = {
        ubigeo: establecimiento.ubigeo,
        direccion: establecimiento.direccion,
        cod_local: establecimiento.codigo,
    };
    abierto.value = false;
}

function escribirDireccion(evento: Event): void {
    punto.value.direccion = (
        evento.target as HTMLTextAreaElement
    ).value.replace(/\n/g, ' ');
}
</script>

<template>
    <div class="flex gap-2.5">
        <!-- Riel que une la partida con la llegada -->
        <div class="flex flex-col items-center" aria-hidden="true">
            <span
                class="flex size-6 shrink-0 items-center justify-center rounded-full border border-primary"
                :class="
                    extremo === 'partida'
                        ? 'text-primary'
                        : 'bg-primary text-primary-foreground'
                "
            >
                <CircleDot v-if="extremo === 'partida'" class="size-3.5" />
                <MapPin v-else class="size-3.5" />
            </span>
            <span
                v-if="extremo === 'partida'"
                class="mt-1 w-px flex-1 bg-border"
            />
        </div>

        <div class="min-w-0 flex-1 space-y-2 pb-1">
            <div class="flex min-h-8 flex-wrap items-center gap-2">
                <p class="text-xs font-bold">{{ titulo }}</p>
                <Badge v-if="elegido" variant="outline">
                    {{ elegido.codigo }} · {{ elegido.tipo }}
                </Badge>

                <Button
                    v-if="variasDirecciones"
                    type="button"
                    :variant="elegido ? 'ghost' : 'default'"
                    size="sm"
                    class="ml-auto"
                    @click="abrir"
                >
                    <MapPin class="size-4" />
                    {{
                        elegido
                            ? 'Cambiar dirección'
                            : `Elegir entre ${establecimientos.length}`
                    }}
                </Button>
                <Button
                    v-else-if="puedeConsultar"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="ml-auto"
                    :disabled="consultando"
                    :aria-label="`Direcciones SUNAT para el ${titulo.toLowerCase()}`"
                    @click="consultar"
                >
                    <Loader2 v-if="consultando" class="size-4 animate-spin" />
                    <Search v-else class="size-4" />
                    Direcciones SUNAT
                </Button>
            </div>

            <div class="grid grid-cols-12 items-start gap-2">
                <div class="col-span-6 space-y-1 sm:col-span-2">
                    <Label class="text-[11px] text-muted-foreground"
                        >Ubigeo</Label
                    >
                    <Input
                        v-model="punto.ubigeo"
                        maxlength="6"
                        inputmode="numeric"
                        class="h-8 font-mono"
                        :aria-label="`Ubigeo del ${titulo.toLowerCase()}`"
                    />
                </div>
                <div
                    v-if="pideCodigo"
                    class="col-span-6 space-y-1 sm:col-span-2"
                >
                    <Label class="text-[11px] text-muted-foreground"
                        >Cód. local</Label
                    >
                    <Input
                        v-model="punto.cod_local"
                        maxlength="4"
                        class="h-8 font-mono"
                        :aria-label="`Código de establecimiento del ${titulo.toLowerCase()}`"
                    />
                </div>
                <div
                    class="col-span-12 space-y-1"
                    :class="pideCodigo ? 'sm:col-span-8' : 'sm:col-span-10'"
                >
                    <Label class="text-[11px] text-muted-foreground"
                        >Dirección</Label
                    >
                    <textarea
                        :value="punto.direccion"
                        rows="2"
                        maxlength="150"
                        class="field-sizing-content min-h-[3.25rem] w-full resize-none rounded-xs border border-input bg-transparent px-3 py-1.5 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                        :aria-label="`Dirección del ${titulo.toLowerCase()}`"
                        @input="escribirDireccion"
                        @keydown.enter.prevent
                    />
                </div>
            </div>

            <p v-if="aviso" class="text-xs text-amber-700 dark:text-amber-300">
                {{ aviso }}
            </p>
            <InputError :message="error" />
        </div>

        <Dialog v-model:open="abierto">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ titulo }}</DialogTitle>
                    <DialogDescription class="text-xs">
                        {{ establecimientos.length }} establecimientos
                        declarados en SUNAT.
                    </DialogDescription>
                </DialogHeader>

                <Input
                    v-model="filtro"
                    placeholder="Filtrar por dirección, tipo, código o ubigeo..."
                    aria-label="Filtrar establecimientos"
                />

                <ul class="max-h-[55vh] space-y-1.5 overflow-y-auto">
                    <li
                        v-for="establecimiento in filtrados"
                        :key="`${establecimiento.codigo}-${establecimiento.direccion}`"
                    >
                        <button
                            type="button"
                            class="w-full cursor-pointer rounded-xs border px-3 py-2 text-left transition-colors hover:border-primary/50 hover:bg-primary/5"
                            :class="
                                establecimiento === elegido
                                    ? 'border-primary bg-primary/5'
                                    : 'border-border/80'
                            "
                            :aria-pressed="establecimiento === elegido"
                            @click="elegir(establecimiento)"
                        >
                            <span class="flex items-center gap-2">
                                <Badge variant="secondary" class="font-mono">{{
                                    establecimiento.codigo
                                }}</Badge>
                                <span class="text-xs font-semibold">{{
                                    establecimiento.tipo
                                }}</span>
                                <span
                                    class="ml-auto font-mono text-[11px] text-muted-foreground"
                                    >{{ establecimiento.ubigeo }}</span
                                >
                                <Check
                                    v-if="establecimiento === elegido"
                                    class="size-4 text-primary"
                                />
                            </span>
                            <span class="mt-1 block text-sm">{{
                                establecimiento.direccion
                            }}</span>
                        </button>
                    </li>
                </ul>
                <p
                    v-if="!filtrados.length"
                    class="py-4 text-center text-xs text-muted-foreground"
                >
                    Ninguna dirección coincide.
                </p>
            </DialogContent>
        </Dialog>
    </div>
</template>
