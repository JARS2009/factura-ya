import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });

    // Límite del plan del cliente: puede llegar de cualquier formulario o botón.
    router.on('error', (event) => {
        const limite = event.detail.errors.limite;

        if (limite) {
            toast.error(limite);
        }
    });

    // Mensajes `->with('success' | 'error', ...)` de los controladores (prop compartida `flash`).
    router.on('success', (event) => {
        const flash = event.detail.page.props.flash as
            | { success?: string | null; error?: string | null }
            | undefined;

        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }
    });
}
