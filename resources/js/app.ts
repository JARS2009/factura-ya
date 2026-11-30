import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializePreventDragClose } from '@/lib/preventDragClose';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name === 'context/Select':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// Recargar suavemente la página si la sesión o el token CSRF expiraron (HTTP 419)
router.on('httpException', (event) => {
    if (event.detail.response?.status === 419) {
        event.preventDefault();
        window.location.reload();
    }
});

// Interceptor global de fetch: si cualquier request recibe 419, recargar la página
const _originalFetch = window.fetch;
window.fetch = async function (...args: Parameters<typeof fetch>) {
    const response = await _originalFetch.apply(this, args);

    if (response.status === 419) {
        window.location.reload();

        return new Promise(() => {});
    }

    return response;
};

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Evita cerrar modales al arrastrar el mouse desde dentro hacia fuera...
initializePreventDragClose();
