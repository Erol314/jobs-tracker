// Served by vite.config.ts from the themes' CSS: each theme's looks, by id (see lib/themePreviews.ts).
declare module 'virtual:theme-previews' {
    import type { ThemeLooks } from '@/lib/themePreviews';

    const previews: Record<string, ThemeLooks>;
    export default previews;
}
