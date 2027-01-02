import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { globSync } from 'node:fs';
import { defineConfig, lazyPlugins, type Plugin } from 'vite-plus';
import { readThemeFiles } from './resources/js/lib/themeCss';
import { previewsFrom } from './resources/js/lib/themePreviews';

// The colours of every theme's looks, for the theme cards in Settings, read from the themes' CSS
// (lib/themePreviews.ts). The dev server reads them again when a theme file is added, changed or removed, and the
// open page updates: without that, a theme added while `composer dev` runs got a blank card until a restart.
const PREVIEWS = 'virtual:theme-previews';
const THEME_FILE =
    /resources\/(css\/app\.css|js\/themes\/[^/]+\/theme\.(css|json))$/;
const themePreviews: Plugin = {
    name: 'theme-previews',
    resolveId: (id) => (id === PREVIEWS ? `\0${PREVIEWS}` : undefined),
    load: (id) => {
        if (id !== `\0${PREVIEWS}`) return undefined;
        const { appCss, themeCssById, themeManifests } = readThemeFiles();
        return `export default ${JSON.stringify(previewsFrom(appCss, themeCssById, themeManifests))};`;
    },
    configureServer: (server) => {
        server.watcher.on('all', (_event, file) => {
            const previews = server.moduleGraph.getModuleById(`\0${PREVIEWS}`);
            if (previews && THEME_FILE.test(file.replaceAll('\\', '/')))
                void server.reloadModule(previews);
        });
    },
};

// The demo in the browser (demo-wasm/) serves the app under a path, not at the root. Wayfinder's URLs and the board
// logos start with "/", so they get the path the page gives in window.__APP_BASE__ (resources/views/app.blade.php).
// Before the TypeScript transform, which changes the quotes.
const WASM = process.env.WASM_DEMO === '1';
const BASED = /resources\/js\/(routes|actions)\/|composables\/useSources\.ts$/;
const wasmBase: Plugin = {
    name: 'wasm-base',
    enforce: 'pre',
    transform: (code, id) =>
        BASED.test(id)
            ? code.replace(
                  /(url: |: )'\/(?=[a-z.{]|')/g,
                  "$1(globalThis.__APP_BASE__ ?? '') + '/",
              )
            : undefined,
};

export default defineConfig({
    // Asset URLs relative to the file that loads them (CSS fonts, lazy chunks), not /build/ at the root
    ...(WASM ? { base: './' } : {}),
    plugins: lazyPlugins(() => [
        ...(WASM ? [wasmBase] : []),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.ts',
                // Each theme's stylesheet is a file of its own, sent only to those who picked that theme.
                ...globSync('resources/js/themes/*/theme.css'),
            ],
            refresh: true,
            // Not in tests: when the test runner closes, it deletes the font list that a running `composer dev` serves.
            fonts: process.env.VITEST
                ? []
                : [
                      bunny('Instrument Sans', {
                          weights: [400, 500, 600],
                      }),
                  ],
        }),
        inertia(),
        themePreviews,
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    test: {
        include: ['resources/js/**/*.test.ts', 'scripts/**/*.test.mjs'],
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
        // Type-aware rules: what the compiler allows but is usually a bug (a promise nobody awaits, `any`
        // leaking in). They read .ts and .mjs files only: oxlint 1.94 skips .vue files for these (a floating
        // promise in a <script setup> is not reported), so .vue code relies on vue-tsc. Types that both use
        // live in .ts files: a type imported from a .vue file reads as `error` here.
        rules: {
            'typescript/no-floating-promises': 'error',
            'typescript/no-misused-promises': 'error',
            'typescript/await-thenable': 'error',
            'typescript/no-unsafe-assignment': 'error',
            'typescript/no-unsafe-member-access': 'error',
            'typescript/no-unsafe-call': 'error',
            'typescript/no-unsafe-return': 'error',
            'typescript/no-unsafe-argument': 'error',
            'typescript/switch-exhaustiveness-check': 'error',
            'typescript/no-unnecessary-type-assertion': 'error',
            'typescript/no-unnecessary-condition': 'error',
            'typescript/no-base-to-string': 'error',
            'typescript/restrict-template-expressions': 'error',
            // Size and complexity, set at today's worst so new code can't be harder to read than what is
            // there (boardSearch.ts: clauseMatches 20, the file 424 lines; useTwoFactorAuth 73 lines).
            // In .vue files they see the <script> only, not the template. Lower them as code gets split.
            complexity: ['error', 20],
            'max-depth': ['error', 4],
            'max-params': ['error', 4],
            'max-lines-per-function': [
                'error',
                { max: 73, skipBlankLines: true, skipComments: true },
            ],
            'max-lines': [
                'error',
                { max: 424, skipBlankLines: true, skipComments: true },
            ],
        },
        overrides: [
            {
                // The dev scripts are plain JavaScript: with no type annotations every parameter is `any`,
                // so the no-unsafe-* rules would flag nearly every line. The promise rules still apply.
                // demo-wasm/ calls the php-wasm builder's untyped files too.
                files: ['scripts/**/*.mjs', 'demo-wasm/**/*.{mjs,js}'],
                rules: {
                    'typescript/no-unsafe-assignment': 'off',
                    'typescript/no-unsafe-member-access': 'off',
                    'typescript/no-unsafe-call': 'off',
                    'typescript/no-unsafe-return': 'off',
                    'typescript/no-unsafe-argument': 'off',
                    // Browser scenarios and screenshot tooling: long and linear, run only by hand.
                    complexity: 'off',
                    'max-params': 'off',
                    'max-lines-per-function': 'off',
                },
            },
            {
                // A describe() block holds all its tests, so its length says nothing about readability.
                files: ['**/*.test.ts'],
                rules: { 'max-lines-per-function': 'off' },
            },
        ],
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'database/data/**', // a verbatim copy of Anthropic's price page
            'resources/data/**',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
