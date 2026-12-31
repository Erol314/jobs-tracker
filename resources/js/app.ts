import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeThemeSync } from '@/composables/useTheme';
import { initializeWallpaperSync } from '@/composables/useWallpaper';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Jobs Tracker';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        if (name === 'Welcome') return null;
        if (name.startsWith('auth/')) return AuthLayout;
        if (name.startsWith('settings/')) return [AppLayout, SettingsLayout];

        return AppLayout;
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
        color: 'var(--primary)',
    },
});

// This will set light / dark mode on page load...
initializeTheme();
initializeThemeSync();
initializeWallpaperSync();

// This will listen for flash toast data from the server...
initializeFlashToast();

// A form that was not saved: straight to the first field that needs another look.
router.on('error', () => {
    setTimeout(() => {
        const wrong = document.querySelectorAll<HTMLElement>(
            '[aria-invalid=true]',
        );
        [...wrong].find((el) => el.checkVisibility())?.focus();
    });
});
