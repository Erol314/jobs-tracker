import { ref } from 'vue';
import { setCookie, updateTheme } from '@/composables/useAppearance';
import type { Appearance } from '@/composables/useAppearance';
import { activeThemeId } from '@/themes/registry';

// Which theme (resources/js/themes) the page wears. Light / dark / system is a separate choice, in useAppearance.

const KEY = 'theme';
/** Where the theme's stylesheet is, for the other tabs: they switch along without asking the server. */
const CSS_KEY = 'theme-css';

const theme = ref(activeThemeId());

/** Puts a theme on the page: its stylesheet loads first, then the attribute its rules hang on, so nothing shows half
 * done. */
function applyTheme(id: string, stylesheet: string | null): void {
    const root = document.documentElement;
    const old = document.querySelectorAll('link[data-theme-css]');
    const done = () => {
        old.forEach((link) => link.remove());
        root.dataset.theme = id;
        theme.value = id;
        // A theme without a dark look turns dark mode off while it is on.
        updateTheme(
            (localStorage.getItem('appearance') as Appearance | null) ??
                'system',
        );
    };
    if (!stylesheet) return done();

    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = stylesheet;
    link.dataset.themeCss = '';
    link.addEventListener('load', done, { once: true });
    link.addEventListener('error', () => link.remove(), { once: true });
    document.head.append(link);
}

export function useTheme() {
    function pickTheme(id: string, stylesheet: string | null): void {
        localStorage.setItem(CSS_KEY, stylesheet ?? '');
        localStorage.setItem(KEY, id);
        setCookie(KEY, id);
        applyTheme(id, stylesheet);
    }

    return { theme, pickTheme };
}

/** A theme picked in another tab is put on in this one too. */
export function initializeThemeSync(): void {
    if (typeof window === 'undefined') return;
    window.addEventListener('storage', (event) => {
        if (event.key !== KEY || !event.newValue) return;
        applyTheme(event.newValue, localStorage.getItem(CSS_KEY) || null);
    });
}
