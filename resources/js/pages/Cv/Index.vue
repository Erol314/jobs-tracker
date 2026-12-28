<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CvPreview from '@/components/CvPreview.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { activate, file, index, preview, show, store } from '@/routes/cv';

type Version = {
    id: number;
    number: number;
    label: string;
    notes: string | null;
    original_name: string | null;
    text: string;
    created_at: string;
    is_active: boolean;
    has_file: boolean;
    preview: 'pdf' | 'docx' | null;
    sent_count: number;
    words: number;
};

const props = defineProps<{
    versions: Version[];
    extensions: string[];
    maxFileBytes: number;
    serverMaxBytes: number | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'CV', href: index() }] },
});

// The active version is the one Claude reads, so it is the one shown open; the rest fold away.
const current = computed(
    () => props.versions.find((v) => v.is_active) ?? props.versions[0] ?? null,
);
const others = computed(() =>
    props.versions.filter((v) => v.id !== current.value?.id),
);
const othersOpen = ref(false);
const opened = ref(new Set<number>());
const toggle = (id: number) =>
    opened.value.has(id) ? opened.value.delete(id) : opened.value.add(id);

const intro =
    'Every CV you upload is kept as a version. Claude judges jobs against the active one; ' +
    'the timeline of a job records which version you sent.';
const showForm = ref(props.versions.length === 0);
const source = ref<'file' | 'text'>('file');
const fileInput = ref<HTMLInputElement | null>(null);
const form = useForm<{
    file: File | null;
    text: string;
    label: string;
    notes: string;
    activate: boolean;
}>({ file: null, text: '', label: '', notes: '', activate: true });

const formatBytes = (bytes: number): string => {
    if (bytes >= 1024 * 1024) {
        const mb = bytes / (1024 * 1024);
        return `${bytes % (1024 * 1024) === 0 ? mb : mb.toFixed(1)} MB`;
    }
    if (bytes >= 1024) {
        const kb = bytes / 1024;
        return `${bytes % 1024 === 0 ? kb : kb.toFixed(1)} KB`;
    }
    return `${bytes} B`;
};

const effectiveLimit = computed(() =>
    props.serverMaxBytes !== null && props.serverMaxBytes < props.maxFileBytes
        ? props.serverMaxBytes
        : props.maxFileBytes,
);

const checkFileSize = (picked: File | null): string | null => {
    if (!picked) {
        return null;
    }
    if (picked.size > effectiveLimit.value) {
        return (
            `This file is ${formatBytes(picked.size)}, which is over ` +
            `the ${formatBytes(effectiveLimit.value)} limit. ` +
            'Try a smaller file or paste the text instead.'
        );
    }
    return null;
};

const pickFile = (e: Event) => {
    form.file = (e.target as HTMLInputElement).files?.[0] ?? null;
    form.clearErrors('file');
    const error = checkFileSize(form.file);
    if (error) {
        form.setError('file', error);
    }
};
const submit = () => {
    if (source.value === 'file') {
        const error = checkFileSize(form.file);
        if (error) {
            form.setError('file', error);
            return;
        }
    }
    form.transform((data) => ({
        ...data,
        file: source.value === 'file' ? data.file : null,
        text: source.value === 'text' ? data.text : '',
    })).submit(store(), {
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            showForm.value = false;
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};

const accept = props.extensions.map((e) => `.${e}`).join(',');
const date = (v: string) => new Date(v).toLocaleDateString();
const makeActive = (v: Version) =>
    router.post(activate(v.id).url, {}, { preserveScroll: true });
const textarea =
    'w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';
const fileField = [
    'block w-full cursor-pointer rounded-md border border-dashed border-input',
    'bg-background/50 p-2 text-sm text-muted-foreground transition-colors',
    'hover:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
    'focus-visible:outline-none',
    'file:mr-3 file:cursor-pointer file:rounded-md file:border',
    'file:border-input file:bg-secondary file:px-3 file:py-1.5 file:text-sm',
    'file:font-medium file:text-secondary-foreground file:shadow-xs',
    'file:transition-colors hover:file:bg-accent',
    'hover:file:text-accent-foreground',
].join(' ');
const tab = (on: boolean) =>
    on
        ? 'rounded-md bg-primary px-3 py-1 text-sm text-primary-foreground'
        : 'rounded-md px-3 py-1 text-sm text-muted-foreground hover:bg-muted';
</script>

<template>
    <Head title="CV" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-8 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="CV versions" :description="intro" />
            <Button v-if="!showForm" @click="showForm = true"
                >New version</Button
            >
        </div>

        <form
            v-if="showForm"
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
                    >CV file ({{ extensions.join(', ') }}, max
                    {{ formatBytes(effectiveLimit) }})</Label
                >
                <input
                    id="cv-file"
                    ref="fileInput"
                    type="file"
                    :accept="accept"
                    :class="fileField"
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
            <label class="flex cursor-pointer items-center gap-2 text-sm">
                <input
                    v-model="form.activate"
                    type="checkbox"
                    class="cursor-pointer"
                />
                Make it the active CV (the one Claude judges jobs against)
            </label>
            <div class="flex gap-2">
                <Button :disabled="form.processing">Save version</Button>
                <Button
                    v-if="versions.length"
                    type="button"
                    variant="outline"
                    @click="showForm = false"
                    >Cancel</Button
                >
            </div>
        </form>

        <section
            v-if="current"
            class="grid gap-3 rounded-lg border bg-card p-4"
        >
            <div class="flex flex-wrap items-start gap-x-4 gap-y-2">
                <div class="min-w-0 flex-1">
                    <h2 class="font-medium">
                        v{{ current.number }} · {{ current.label }}
                        <Badge v-if="current.is_active" class="ml-1"
                            >Active</Badge
                        >
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ date(current.created_at) }} · {{ current.words }}
                        words
                        <template v-if="current.sent_count">
                            · sent {{ current.sent_count }}×</template
                        >
                    </p>
                    <p v-if="current.notes" class="mt-1 text-sm">
                        {{ current.notes }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="current.preview === 'pdf'"
                        as-child
                        size="sm"
                        variant="outline"
                    >
                        <a :href="preview(current.id).url" target="_blank"
                            >Open full screen</a
                        >
                    </Button>
                    <Button
                        v-if="current.has_file"
                        as-child
                        size="sm"
                        variant="outline"
                    >
                        <a :href="file(current.id).url">Download</a>
                    </Button>
                    <Button as-child size="sm" variant="outline">
                        <Link :href="show(current.id)"
                            >Details and changes</Link
                        >
                    </Button>
                </div>
            </div>
            <p v-if="!current.is_active" class="text-sm text-muted-foreground">
                No version is active, so Claude has no CV to judge jobs against.
            </p>
            <CvPreview :key="current.id" :version="current" />
        </section>

        <Collapsible
            v-if="others.length"
            v-model:open="othersOpen"
            class="grid gap-2"
        >
            <CollapsibleTrigger
                class="flex items-center gap-2 text-left font-medium hover:underline"
            >
                Other versions ({{ others.length }})
                <span class="text-sm font-normal text-muted-foreground">{{
                    othersOpen ? 'hide' : 'show'
                }}</span>
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul class="divide-y rounded-lg border bg-card">
                    <li v-for="v in others" :key="v.id" class="grid gap-3 p-3">
                        <div
                            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"
                        >
                            <Link
                                :href="show(v.id)"
                                class="min-w-0 flex-1 hover:underline"
                            >
                                <span class="font-medium">v{{ v.number }}</span>
                                · {{ v.label }}
                                <Badge
                                    v-if="current && v.number > current.number"
                                    variant="secondary"
                                    class="ml-1"
                                    >Newer than active</Badge
                                >
                                <span
                                    v-if="v.notes"
                                    class="block truncate text-muted-foreground"
                                    >{{ v.notes }}</span
                                >
                            </Link>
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
                                size="sm"
                                variant="ghost"
                                :aria-expanded="opened.has(v.id)"
                                @click="toggle(v.id)"
                                >{{
                                    opened.has(v.id) ? 'Hide' : 'Preview'
                                }}</Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="makeActive(v)"
                                >Make active</Button
                            >
                        </div>
                        <CvPreview v-if="opened.has(v.id)" :version="v" />
                    </li>
                </ul>
            </CollapsibleContent>
        </Collapsible>

        <p v-if="!versions.length" class="text-sm text-muted-foreground">
            No CV yet. Upload one so Claude can judge jobs.
        </p>
    </div>
</template>
