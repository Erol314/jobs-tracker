<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { diffWordsWithSpace } from 'diff';
import { computed, ref } from 'vue';
import CvPreview from '@/components/CvPreview.vue';
import CvUnread from '@/components/CvUnread.vue';
import type { Unread } from '@/components/CvUnread.vue';
import InputError from '@/components/InputError.vue';
import RecheckJobs from '@/components/RecheckJobs.vue';
import type { RecheckSummary } from '@/components/RecheckJobs.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { plural } from '@/lib/plural';
import { useActivityReload } from '@/composables/useActivity';
import { show as showJob } from '@/routes/jobs';
import { activate, destroy, file, index, show, update } from '@/routes/cv';

type Ref = { id: number; number: number; label: string };
const props = defineProps<{
    version: Ref & {
        notes: string | null;
        text: string;
        skills: string[] | null;
        original_name: string | null;
        created_at: string;
        updated_at: string;
        is_active: boolean;
        has_file: boolean;
        preview: 'pdf' | 'docx' | null;
        unread: Unread | null;
    };
    versions: Ref[];
    compare: (Ref & { text: string }) | null;
    sent: {
        job_id: number;
        title: string | null;
        company: string | null;
        occurred_at: string;
    }[];
    /** Only on the page of the active version: the jobs judged with another CV. */
    recheck: RecheckSummary | null;
}>();

// What Claude found in the CV shows up once it has read it.
useActivityReload({ only: ['version', 'recheck'] });

defineOptions({
    layout: { breadcrumbs: [{ title: 'CV', href: index() }] },
});

const date = (v: string) => new Date(v).toLocaleDateString();
const errors = computed(() => usePage().props.errors as Record<string, string>);

const compareId = ref<number | ''>(props.compare?.id ?? '');
const pickCompare = () =>
    router.get(
        show(props.version.id).url,
        compareId.value ? { compare: compareId.value } : {},
        { preserveScroll: true, preserveState: true },
    );

// Older version on the left of the diff, so green always means "added later".
const diff = computed(() => {
    const c = props.compare;
    if (!c) return null;
    const [older, newer] =
        c.number < props.version.number
            ? [c, props.version]
            : [props.version, c];
    return {
        older,
        newer,
        parts: diffWordsWithSpace(older.text, newer.text),
    };
});

const editing = ref(false);
const form = useForm({
    label: props.version.label,
    notes: props.version.notes ?? '',
    text: props.version.text,
    skills: (props.version.skills ?? []).join(', '),
});
const save = () =>
    form.submit(update(props.version.id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
    });

const makeActive = () =>
    router.post(activate(props.version.id).url, {}, { preserveScroll: true });
const remove = () => {
    if (confirm(`Delete CV v${props.version.number} and its file?`)) {
        router.delete(destroy(props.version.id).url);
    }
};
const field =
    'w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <Head :title="`CV v${version.number}`" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">
                    v{{ version.number }} · {{ version.label }}
                    <Badge v-if="version.is_active" class="ml-2 align-middle"
                        >Active</Badge
                    >
                </h1>
                <p class="text-sm text-muted-foreground">
                    Added {{ date(version.created_at) }}
                    <template v-if="version.updated_at !== version.created_at">
                        · text edited {{ date(version.updated_at) }}</template
                    >
                    <template v-if="version.has_file">
                        ·
                        <a :href="file(version.id).url" class="underline">{{
                            version.original_name
                        }}</a>
                    </template>
                </p>
                <p v-if="version.notes && !editing" class="mt-1 text-sm">
                    {{ version.notes }}
                </p>
                <div
                    v-if="version.skills?.length && !editing"
                    class="mt-2 flex flex-wrap gap-1"
                >
                    <Badge
                        v-for="skill in version.skills"
                        :key="skill"
                        variant="outline"
                        >{{ skill }}</Badge
                    >
                </div>
            </div>
            <div class="flex gap-2">
                <Button v-if="!version.is_active" size="sm" @click="makeActive"
                    >Make active</Button
                >
                <Button
                    v-if="!editing"
                    size="sm"
                    variant="outline"
                    @click="editing = true"
                    >Edit</Button
                >
                <Button
                    v-if="!version.is_active"
                    size="sm"
                    variant="destructive"
                    @click="remove"
                    >Delete</Button
                >
            </div>
        </header>
        <InputError :message="errors.version" />

        <section
            v-if="version.unread && !editing"
            class="rounded-lg border bg-card p-4"
        >
            <CvUnread :cv-id="version.id" :unread="version.unread" />
        </section>

        <section
            v-if="recheck?.outdated && !editing"
            :class="[
                'flex flex-wrap items-center justify-between gap-3',
                'rounded-lg border bg-card p-4 text-sm',
            ]"
            data-test="cv-recheck"
        >
            <p class="min-w-0 flex-1 basis-60">
                Claude judges jobs against this version.
                {{ recheck.outdated }} of {{ plural(recheck.total, 'job') }} in
                the Inbox and To apply were not checked with it yet.
            </p>
            <RecheckJobs :recheck="recheck" />
        </section>

        <form
            v-if="editing"
            class="grid gap-4 rounded-lg border bg-card p-4"
            @submit.prevent="save"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="label">Label</Label>
                    <Input id="label" v-model="form.label" />
                    <InputError :message="form.errors.label" />
                </div>
                <div class="grid gap-2">
                    <Label for="notes">What changed</Label>
                    <Input id="notes" v-model="form.notes" />
                    <InputError :message="form.errors.notes" />
                </div>
            </div>
            <div class="grid gap-2">
                <Label for="skills">Skills (comma-separated)</Label>
                <Input id="skills" v-model="form.skills" />
                <p class="text-xs text-muted-foreground">
                    Empty it to have Claude read the whole CV again (skills,
                    residence, languages, domains).
                </p>
                <InputError :message="form.errors.skills" />
            </div>
            <div class="grid gap-2">
                <Label for="text">Text Claude reads</Label>
                <p class="text-xs text-muted-foreground">
                    Fix extraction glitches here. For a new version of your CV,
                    upload it as a new version instead, so the history stays
                    true.
                </p>
                <textarea
                    id="text"
                    v-model="form.text"
                    rows="24"
                    :class="[field, 'font-mono']"
                />
                <InputError :message="form.errors.text" />
            </div>
            <div class="flex gap-2">
                <Button :disabled="form.processing">Save</Button>
                <Button
                    type="button"
                    variant="outline"
                    @click="(form.reset(), (editing = false))"
                    >Cancel</Button
                >
            </div>
        </form>

        <template v-else>
            <div class="flex items-center gap-2 text-sm">
                <Label for="compare">Compare with</Label>
                <select
                    id="compare"
                    v-model="compareId"
                    class="rounded-md border border-input bg-card px-2 py-1"
                    @change="pickCompare"
                >
                    <option value="">—</option>
                    <option
                        v-for="v in versions.filter((v) => v.id !== version.id)"
                        :key="v.id"
                        :value="v.id"
                    >
                        v{{ v.number }} · {{ v.label }}
                    </option>
                </select>
            </div>

            <section v-if="diff" class="rounded-lg border bg-card p-4">
                <h2 class="mb-3 text-sm text-muted-foreground">
                    Changes from v{{ diff.older.number }} to v{{
                        diff.newer.number
                    }}:
                    <span class="bg-success-soft px-1 text-success">added</span>
                    <span class="bg-danger-soft px-1 text-danger line-through"
                        >removed</span
                    >
                </h2>
                <pre class="font-sans text-sm whitespace-pre-wrap"><template
                    v-for="(part, i) in diff.parts"
                    :key="i"
                ><ins
                    v-if="part.added"
                    class="bg-success-soft text-success no-underline"
                >{{ part.value }}</ins><del
                    v-else-if="part.removed"
                    class="bg-danger-soft text-danger"
                >{{ part.value }}</del><span v-else>{{ part.value }}</span></template></pre>
            </section>

            <section v-else class="rounded-lg border bg-card p-4">
                <CvPreview :key="version.id" :version="version" />
            </section>
        </template>

        <section class="rounded-lg border bg-card p-4">
            <h2 class="font-medium">Sent with this version</h2>
            <ul class="mt-2 space-y-1 text-sm">
                <li v-for="s in sent" :key="`${s.job_id}-${s.occurred_at}`">
                    <span class="text-muted-foreground">{{
                        date(s.occurred_at)
                    }}</span>
                    ·
                    <Link :href="showJob(s.job_id)" class="underline">{{
                        s.title ?? 'Untitled job'
                    }}</Link>
                    <template v-if="s.company"> · {{ s.company }}</template>
                </li>
                <li v-if="!sent.length" class="text-muted-foreground">
                    Not sent yet. Mark it in a job's timeline with "cv sent".
                </li>
            </ul>
        </section>
    </div>
</template>
