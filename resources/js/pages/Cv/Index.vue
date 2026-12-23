<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { activate, index, show, store } from '@/routes/cv';

type Version = {
    id: number;
    number: number;
    label: string;
    notes: string | null;
    original_name: string | null;
    created_at: string;
    is_active: boolean;
    sent_count: number;
    words: number;
};

const props = defineProps<{ versions: Version[]; extensions: string[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'CV', href: index() }] },
});

const source = ref<'file' | 'text'>('file');
const fileInput = ref<HTMLInputElement | null>(null);
const form = useForm<{
    file: File | null;
    text: string;
    label: string;
    notes: string;
    activate: boolean;
}>({ file: null, text: '', label: '', notes: '', activate: true });

const pickFile = (e: Event) =>
    (form.file = (e.target as HTMLInputElement).files?.[0] ?? null);
const submit = () =>
    form
        .transform((data) => ({
            ...data,
            file: source.value === 'file' ? data.file : null,
            text: source.value === 'text' ? data.text : '',
        }))
        .submit(store(), {
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                if (fileInput.value) fileInput.value.value = '';
            },
        });

const accept = props.extensions.map((e) => `.${e}`).join(',');
const date = (v: string) => new Date(v).toLocaleDateString();
const makeActive = (v: Version) =>
    router.post(activate(v.id).url, {}, { preserveScroll: true });
const textarea =
    'w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';
const tab = (on: boolean) =>
    on
        ? 'rounded-md bg-primary px-3 py-1 text-sm text-primary-foreground'
        : 'rounded-md px-3 py-1 text-sm text-muted-foreground hover:bg-muted';
</script>

<template>
    <Head title="CV" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-4">
        <Heading
            title="CV versions"
            description="Every CV you upload is kept as a version. Claude judges jobs against the active one; the timeline of a job records which version you sent."
        />

        <form
            class="grid gap-4 rounded-lg border bg-card p-4"
            @submit.prevent="submit"
        >
            <div class="flex items-center justify-between gap-4">
                <h2 class="font-medium">New version</h2>
                <div class="flex gap-1">
                    <button
                        type="button"
                        :class="tab(source === 'file')"
                        @click="source = 'file'"
                    >
                        Upload file
                    </button>
                    <button
                        type="button"
                        :class="tab(source === 'text')"
                        @click="source = 'text'"
                    >
                        Paste text
                    </button>
                </div>
            </div>

            <div v-if="source === 'file'" class="grid gap-2">
                <Label for="cv-file"
                    >CV file ({{ extensions.join(', ') }}, max 10 MB)</Label
                >
                <input
                    id="cv-file"
                    ref="fileInput"
                    type="file"
                    :accept="accept"
                    class="text-sm"
                    @change="pickFile"
                />
                <p class="text-xs text-muted-foreground">
                    The text is extracted for Claude and the file is kept as you
                    uploaded it. A scanned PDF has no text: paste it instead.
                    Old .doc files: save as .docx or PDF first.
                </p>
                <InputError :message="form.errors.file" />
            </div>
            <div v-else class="grid gap-2">
                <Label for="cv-text">CV text or Markdown</Label>
                <textarea
                    id="cv-text"
                    v-model="form.text"
                    rows="12"
                    :class="textarea"
                />
                <InputError :message="form.errors.text" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="cv-label">Label</Label>
                    <Input
                        id="cv-label"
                        v-model="form.label"
                        placeholder="Full-stack EN, Dec 2026 (defaults to the file name)"
                    />
                    <InputError :message="form.errors.label" />
                </div>
                <div class="grid gap-2">
                    <Label for="cv-notes">What changed</Label>
                    <Input
                        id="cv-notes"
                        v-model="form.notes"
                        placeholder="Added React project, shorter summary"
                    />
                    <InputError :message="form.errors.notes" />
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.activate" type="checkbox" />
                Make it the active CV (the one Claude judges jobs against)
            </label>
            <div>
                <Button :disabled="form.processing">Save version</Button>
            </div>
        </form>

        <section class="grid gap-2">
            <h2 class="font-medium">Versions</h2>
            <ul class="divide-y rounded-lg border bg-card">
                <li
                    v-for="v in versions"
                    :key="v.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 p-3 text-sm"
                >
                    <Link
                        :href="show(v.id)"
                        class="min-w-0 flex-1 hover:underline"
                    >
                        <span class="font-medium">v{{ v.number }}</span>
                        · {{ v.label }}
                        <span
                            v-if="v.notes"
                            class="block truncate text-muted-foreground"
                            >{{ v.notes }}</span
                        >
                    </Link>
                    <Badge v-if="v.is_active">Active</Badge>
                    <span class="text-muted-foreground">
                        {{ date(v.created_at) }} · {{ v.words }} words
                        <template v-if="v.original_name">
                            · {{ v.original_name }}</template
                        >
                        <template v-if="v.sent_count">
                            · sent {{ v.sent_count }}×</template
                        >
                    </span>
                    <Button
                        v-if="!v.is_active"
                        size="sm"
                        variant="outline"
                        @click="makeActive(v)"
                        >Make active</Button
                    >
                </li>
                <li
                    v-if="!versions.length"
                    class="p-3 text-sm text-muted-foreground"
                >
                    No CV yet. Upload one so Claude can judge jobs.
                </li>
            </ul>
        </section>
    </div>
</template>
