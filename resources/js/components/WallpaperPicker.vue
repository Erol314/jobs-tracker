<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    filesOf,
    NO_WALLPAPER,
    useWallpaper,
} from '@/composables/useWallpaper';
import type { Wallpaper, WallpaperFiles } from '@/composables/useWallpaper';
import { fileSizeError } from '@/lib/uploadLimit';
import { destroy, store } from '@/routes/appearance/wallpaper';

/** The presets with their files, the current choice and the owner's own picture (if any), from the server. */
const props = defineProps<{
    wallpapers: Wallpaper[];
    current: string;
    upload: WallpaperFiles | null;
    oldUpload: boolean;
    maxFileBytes: number;
    serverMaxBytes: number | null;
}>();

/** The owner's own picture (app/Support/Wallpapers.php). */
const UPLOAD = 'upload';

const { wallpaper, pickWallpaper } = useWallpaper(props.current);

const option = (checked: boolean) => [
    'grid w-32 gap-1.5 rounded-lg border p-1.5 text-left text-xs font-medium transition-colors',
    checked
        ? 'border-primary bg-card ring-2 ring-primary'
        : 'bg-card text-muted-foreground hover:text-foreground',
];
const THUMB = 'block h-16 rounded-md bg-cover bg-center';

const fileInput = ref<HTMLInputElement | null>(null);
const form = useForm<{ file: File | null }>({ file: null });

/** Uploads the picked file at once and shows it: the server keeps a sharp copy and a blurred one. */
function uploadFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    if (!file) return;
    const error = fileSizeError(file, props.maxFileBytes, props.serverMaxBytes);
    if (error) {
        form.setError('file', error);
        return;
    }
    form.file = file;
    form.submit(store(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (page) => {
            form.reset();
            const files = page.props.upload as WallpaperFiles | null;
            if (files) pickWallpaper(UPLOAD, files);
        },
    });
}

/** Deletes the owner's picture; if it was showing, the first preset takes its place. */
function remove(): void {
    router.visit(destroy(), {
        preserveScroll: true,
        onSuccess: () => {
            if (wallpaper.value !== UPLOAD) return;
            const first = props.wallpapers[0];
            if (first) {
                pickWallpaper(first.id, filesOf(first));
            } else {
                pickWallpaper(NO_WALLPAPER, null);
            }
        },
    });
}
</script>

<template>
    <div class="space-y-3">
        <div
            class="flex flex-wrap gap-2"
            role="radiogroup"
            aria-label="Background"
        >
            <button
                type="button"
                role="radio"
                :aria-checked="wallpaper === NO_WALLPAPER"
                data-test="wallpaper-none"
                :class="option(wallpaper === NO_WALLPAPER)"
                @click="pickWallpaper(NO_WALLPAPER, null)"
            >
                <!-- The theme's own background, as the theme draws it. -->
                <span
                    :class="THUMB"
                    :style="{ background: 'var(--theme-wallpaper)' }"
                />
                Theme's own
            </button>
            <button
                v-for="w in wallpapers"
                :key="w.id"
                type="button"
                role="radio"
                :aria-checked="wallpaper === w.id"
                :data-test="`wallpaper-${w.id}`"
                :class="option(wallpaper === w.id)"
                @click="pickWallpaper(w.id, filesOf(w))"
            >
                <span
                    :class="[THUMB, 'dark:hidden']"
                    :style="{ backgroundImage: `url('${w.light}')` }"
                />
                <span
                    :class="[THUMB, 'hidden dark:block']"
                    :style="{ backgroundImage: `url('${w.dark}')` }"
                />
                {{ w.label }}
            </button>
            <button
                v-if="upload"
                type="button"
                role="radio"
                :aria-checked="wallpaper === UPLOAD"
                data-test="wallpaper-upload"
                :class="option(wallpaper === UPLOAD)"
                @click="pickWallpaper(UPLOAD, upload)"
            >
                <span
                    :class="[THUMB, 'dark:hidden']"
                    :style="{ backgroundImage: `url('${upload.light}')` }"
                />
                <span
                    :class="[THUMB, 'hidden dark:block']"
                    :style="{ backgroundImage: `url('${upload.dark}')` }"
                />
                Your picture
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <input
                ref="fileInput"
                type="file"
                accept=".jpg,.jpeg,.png,.webp"
                class="hidden"
                data-test="wallpaper-file"
                @change="uploadFile"
            />
            <Button
                variant="outline"
                size="sm"
                :disabled="form.processing"
                @click="fileInput?.click()"
            >
                {{
                    form.processing
                        ? 'Uploading…'
                        : upload
                          ? 'Replace your picture'
                          : 'Upload a picture'
                }}
            </Button>
            <Button
                v-if="upload"
                variant="ghost"
                size="sm"
                data-test="wallpaper-remove"
                @click="remove"
            >
                Remove it
            </Button>
        </div>
        <p class="text-sm text-muted-foreground">
            JPEG, PNG or WebP, shown as it is, up to 2560 pixels wide; the
            original file is not kept.
        </p>
        <p
            v-if="oldUpload"
            class="text-sm text-muted-foreground"
            data-test="wallpaper-old-upload"
        >
            The picture you uploaded earlier was kept only pale and blurred.
            Upload it again to see it sharp.
        </p>
        <InputError :message="form.errors.file" />
    </div>
</template>
