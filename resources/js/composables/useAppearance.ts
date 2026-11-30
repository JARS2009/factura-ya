import type { ComputedRef, Ref } from 'vue';
import { computed, onMounted, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export const DEFAULT_PRIMARY_COLOR = '#dc2626'; // Rojo rubí

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    primaryColor: Ref<string>;
    customBaseTheme: Ref<'light' | 'dark' | 'system'>;
    isCustomColorActive: ComputedRef<boolean>;
    updateAppearance: (value: Appearance) => void;
    updateCustomBaseTheme: (base: 'light' | 'dark' | 'system') => void;
    updatePrimaryColor: (hex: string) => void;
    resetPrimaryColor: () => void;
};

export function getContrastForeground(hexColor: string): string {
    const cleanHex = hexColor.replace('#', '');
    if (cleanHex.length !== 6) return '#ffffff';
    const r = parseInt(cleanHex.substring(0, 2), 16) || 0;
    const g = parseInt(cleanHex.substring(2, 4), 16) || 0;
    const b = parseInt(cleanHex.substring(4, 6), 16) || 0;
    // Standard YIQ brightness calculation
    const yiq = (r * 299 + g * 587 + b * 114) / 1000;
    return yiq >= 150 ? '#0a0a0a' : '#ffffff';
}

export function applyPrimaryColor(hexColor: string | null): void {
    if (typeof document === 'undefined') {
        return;
    }

    if (!hexColor) {
        document.documentElement.style.removeProperty('--primary');
        document.documentElement.style.removeProperty('--primary-foreground');
        document.documentElement.style.removeProperty('--ring');
        document.documentElement.style.removeProperty('--sidebar-primary');
        document.documentElement.style.removeProperty(
            '--sidebar-primary-foreground',
        );
        document.documentElement.style.removeProperty('--color-primary');
        document.documentElement.style.removeProperty(
            '--color-primary-foreground',
        );
        document.documentElement.style.removeProperty('--color-ring');
        return;
    }

    const fg = getContrastForeground(hexColor);
    document.documentElement.style.setProperty('--primary', hexColor);
    document.documentElement.style.setProperty('--primary-foreground', fg);
    document.documentElement.style.setProperty('--ring', hexColor);
    document.documentElement.style.setProperty('--sidebar-primary', hexColor);
    document.documentElement.style.setProperty(
        '--sidebar-primary-foreground',
        fg,
    );
    document.documentElement.style.setProperty('--color-primary', hexColor);
    document.documentElement.style.setProperty(
        '--color-primary-foreground',
        fg,
    );
    document.documentElement.style.setProperty('--color-ring', hexColor);
}

export function updateTheme(
    value: Appearance,
    customBase: 'light' | 'dark' | 'system' = 'light',
): void {
    if (typeof window === 'undefined') {
        return;
    }

    if (value === 'system') {
        const mediaQueryList = window.matchMedia(
            '(prefers-color-scheme: dark)',
        );
        const systemTheme = mediaQueryList.matches ? 'dark' : 'light';

        document.documentElement.classList.toggle(
            'dark',
            systemTheme === 'dark',
        );
    } else if (value === 'custom') {
        if (customBase === 'system') {
            const systemTheme = window.matchMedia(
                '(prefers-color-scheme: dark)',
            ).matches
                ? 'dark'
                : 'light';
            document.documentElement.classList.toggle(
                'dark',
                systemTheme === 'dark',
            );
        } else {
            document.documentElement.classList.toggle(
                'dark',
                customBase === 'dark',
            );
        }
    } else {
        document.documentElement.classList.toggle('dark', value === 'dark');
    }
}

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const deleteCookie = (name: string) => {
    if (typeof document === 'undefined') {
        return;
    }
    document.cookie = `${name}=;path=/;max-age=0;SameSite=Lax`;
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

export const getStoredAppearance = (): Appearance | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem('appearance') as Appearance | null;
};

export const getStoredCustomBaseTheme = (): 'light' | 'dark' | 'system' => {
    if (typeof window === 'undefined') {
        return 'light';
    }

    return (
        (localStorage.getItem('custom_base_theme') as
            | 'light'
            | 'dark'
            | 'system') || 'light'
    );
};

export const getStoredPrimaryColor = (): string | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem('custom_primary_color');
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const handleSystemThemeChange = () => {
    const currentAppearance = getStoredAppearance();
    const currentBase = getStoredCustomBaseTheme();

    if (
        currentAppearance === 'system' ||
        (currentAppearance === 'custom' && currentBase === 'system') ||
        !currentAppearance
    ) {
        updateTheme(currentAppearance || 'system', currentBase);
    }
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    // Initialize theme from saved preference or default to system...
    const savedAppearance = getStoredAppearance();
    const savedCustomBase = getStoredCustomBaseTheme();
    updateTheme(savedAppearance || 'system', savedCustomBase);

    // Initialize custom primary color if present...
    const savedPrimaryColor = getStoredPrimaryColor();
    if (savedPrimaryColor) {
        applyPrimaryColor(savedPrimaryColor);
    }

    // Set up system theme change listener...
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

const appearance = ref<Appearance>('system');
const customBaseTheme = ref<'light' | 'dark' | 'system'>('light');
const primaryColor = ref<string>(DEFAULT_PRIMARY_COLOR);

export function useAppearance(): UseAppearanceReturn {
    onMounted(() => {
        const savedAppearance = getStoredAppearance();
        if (savedAppearance) {
            appearance.value = savedAppearance;
        }

        const savedCustomBase = getStoredCustomBaseTheme();
        if (savedCustomBase) {
            customBaseTheme.value = savedCustomBase;
        }

        const savedPrimaryColor = getStoredPrimaryColor();
        if (savedPrimaryColor) {
            primaryColor.value = savedPrimaryColor;
            applyPrimaryColor(savedPrimaryColor);
        }
    });

    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        if (appearance.value === 'system') {
            return prefersDark() ? 'dark' : 'light';
        }

        if (appearance.value === 'custom') {
            if (customBaseTheme.value === 'system') {
                return prefersDark() ? 'dark' : 'light';
            }
            return customBaseTheme.value === 'dark' ? 'dark' : 'light';
        }

        return appearance.value;
    });

    const isCustomColorActive = computed<boolean>(() => {
        return (
            appearance.value === 'custom' || Boolean(getStoredPrimaryColor())
        );
    });

    function updateAppearance(value: Appearance) {
        appearance.value = value;

        localStorage.setItem('appearance', value);
        setCookie('appearance', value);

        updateTheme(value, customBaseTheme.value);

        if (value === 'custom') {
            const colorToApply = primaryColor.value || DEFAULT_PRIMARY_COLOR;
            updatePrimaryColor(colorToApply);
        }
    }

    function updateCustomBaseTheme(base: 'light' | 'dark' | 'system') {
        customBaseTheme.value = base;
        localStorage.setItem('custom_base_theme', base);
        setCookie('custom_base_theme', base);

        if (appearance.value === 'custom') {
            updateTheme('custom', base);
        }
    }

    function updatePrimaryColor(hex: string) {
        if (!hex || !hex.startsWith('#')) return;
        primaryColor.value = hex;

        localStorage.setItem('custom_primary_color', hex);
        setCookie('custom_primary_color', hex);

        applyPrimaryColor(hex);
    }

    function resetPrimaryColor() {
        primaryColor.value = DEFAULT_PRIMARY_COLOR;
        localStorage.removeItem('custom_primary_color');
        deleteCookie('custom_primary_color');

        applyPrimaryColor(null);
    }

    return {
        appearance,
        resolvedAppearance,
        primaryColor,
        customBaseTheme,
        isCustomColorActive,
        updateAppearance,
        updateCustomBaseTheme,
        updatePrimaryColor,
        resetPrimaryColor,
    };
}
