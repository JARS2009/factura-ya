import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Rol del usuario autenticado. Las restricciones reales se validan en el servidor
 * (middleware); aquí solo se ocultan opciones que el rol no puede usar.
 */
export function useRol() {
    const page = usePage();
    const slug = computed(
        () =>
            (
                page.props.auth as
                    | { user?: { role?: { slug?: string } } }
                    | undefined
            )?.user?.role?.slug ?? null,
    );

    return {
        rolSlug: slug,
        esAdministrador: computed(() => slug.value === 'administrador'),
        esSuperAdmin: computed(() => slug.value === 'super-admin'),
    };
}
