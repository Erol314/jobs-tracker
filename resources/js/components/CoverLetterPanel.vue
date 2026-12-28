<script setup lang="ts">
import { router, useForm, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { update as updateLetter } from '@/routes/cover-letters';
import { store as storeLetter } from '@/routes/jobs/cover-letters';

export type CoverLetter = {
    id: number;
    status: 'queued' | 'waiting' | 'done' | 'failed';
    running: boolean;
    model: string;
    notes: string | null;
    language: string | null;
    length: 'short' | 'medium';
    text: string | null;
    generated_text: string | null;
    error: string | null;
    created_at: string;
    data: {
        language: string | null;
        claims: { sentence: string; cv_evidence: string }[];
        gaps: string[];
        posting_asks: string[];
    } | null;
    cv_version: { id: number; number: number; label: string } | null;
};

const props = defineProps<{
    jobId: number;
    letter: CoverLetter | null;
    highlight: boolean;
}>();

const field =
    'w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs';
const languages = ['English', 'German', 'French', 'Spanish', 'Dutch'];

const form = useForm({
    notes: props.letter?.notes ?? '',
    language: props.letter?.language ?? '',
    length: props.letter?.length ?? 'short',
});
const write = () =>
    form.post(storeLetter(props.jobId).url, { preserveScroll: true });

const busy = computed(
    () => props.letter?.status === 'queued' || !!props.letter?.running,
);

// Reload the letter every 3 s while Claude writes it, so it shows up on its own.
const poll = usePoll(
    3000,
    { only: ['coverLetter'] },
    { autoStart: false, keepAlive: false },
);
watch(busy, (on) => (on ? poll.start() : poll.stop()), { immediate: true });

// The owner's copy of the letter; reset when a new letter arrives.
const text = ref(props.letter?.text ?? '');
watch(
    () => [props.letter?.id, props.letter?.status],
    () => (text.value = props.letter?.text ?? ''),
);
const edited = computed(() => text.value !== (props.letter?.text ?? ''));
const save = () =>
    router.patch(
        updateLetter(props.letter!.id).url,
        { text: text.value },
        { preserveScroll: true },
    );

const copied = ref(false);
const copy = async () => {
    await navigator.clipboard.writeText(text.value);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
const download = () => {
    const url = URL.createObjectURL(
        new Blob([text.value], { type: 'text/plain' }),
    );
    const a = document.createElement('a');
    a.href = url;
    a.download = `cover-letter-${props.jobId}.txt`;
    a.click();
    URL.revokeObjectURL(url);
};
const when = (v: string) => new Date(v).toLocaleString();
</script>

<template>
    <section
        :class="[
            'rounded-lg border bg-card p-4',
            highlight ? 'border-primary' : '',
        ]"
        data-test="cover-letter"
    >
        <h2 class="font-medium">Cover letter</h2>
        <p class="mt-1 text-sm text-muted-foreground">
            Claude writes it from this posting and your CV, using only what your
            CV shows.
        </p>

        <form
            class="mt-3 grid gap-3 sm:grid-cols-[1fr_10rem_8rem_auto] sm:items-end"
            @submit.prevent="write"
        >
            <div class="grid gap-1">
                <Label for="letter-notes">Notes for this letter</Label>
                <input
                    id="letter-notes"
                    v-model="form.notes"
                    :class="field"
                    placeholder="e.g. mention I use their product daily"
                />
            </div>
            <div class="grid gap-1">
                <Label for="letter-language">Language</Label>
                <input
                    id="letter-language"
                    v-model="form.language"
                    list="letter-languages"
                    :class="field"
                    placeholder="Same as the posting"
                />
                <datalist id="letter-languages">
                    <option v-for="l in languages" :key="l" :value="l" />
                </datalist>
            </div>
            <div class="grid gap-1">
                <Label for="letter-length">Length</Label>
                <select id="letter-length" v-model="form.length" :class="field">
                    <option value="short">Short</option>
                    <option value="medium">Medium</option>
                </select>
            </div>
            <Button
                type="submit"
                :disabled="form.processing || busy"
                data-test="write-letter"
                >{{ letter ? 'Write again' : 'Write cover letter' }}</Button
            >
            <InputError
                class="sm:col-span-4"
                :message="form.errors.notes ?? form.errors.language"
            />
        </form>

        <p v-if="busy" class="mt-3 text-sm text-muted-foreground">
            {{
                letter?.running
                    ? 'Claude Code is writing the letter… It usually takes a minute or two.'
                    : 'Claude is writing the letter…'
            }}
        </p>
        <p
            v-else-if="letter?.status === 'failed'"
            class="mt-3 text-sm text-danger"
        >
            Could not write the letter: {{ letter.error }}
        </p>

        <div v-if="letter?.status === 'done'" class="mt-4 grid gap-3">
            <textarea
                v-model="text"
                rows="14"
                :class="field"
                aria-label="Cover letter"
                data-test="letter-text"
            />
            <div class="flex flex-wrap items-center gap-2">
                <Button size="sm" @click="copy">{{
                    copied ? 'Copied' : 'Copy'
                }}</Button>
                <Button size="sm" variant="outline" @click="download"
                    >Download .txt</Button
                >
                <Button v-if="edited" size="sm" variant="outline" @click="save"
                    >Save edits</Button
                >
                <span class="ml-auto text-xs text-muted-foreground"
                    >Based on CV
                    {{
                        letter.cv_version
                            ? `v${letter.cv_version.number}`
                            : 'text'
                    }}
                    · {{ letter.model }} · {{ when(letter.created_at) }}</span
                >
            </div>

            <div
                v-if="letter.data?.posting_asks.length"
                class="rounded-md border border-warning/50 bg-warning-soft p-3 text-sm"
                data-test="posting-asks"
            >
                <p class="font-medium">The posting asks applicants to:</p>
                <ul class="mt-1 list-disc pl-5">
                    <li v-for="a in letter.data.posting_asks" :key="a">
                        {{ a }}
                    </li>
                </ul>
                <p class="mt-1 text-muted-foreground">
                    Not done in the letter: add it yourself if you want to.
                </p>
            </div>
            <p
                v-if="letter.data?.gaps.length"
                class="text-sm"
                data-test="letter-gaps"
            >
                <span class="font-medium">Not in your CV, so not claimed:</span>
                {{ letter.data.gaps.join(', ') }}
            </p>
            <details
                v-if="letter.data?.claims.length"
                class="text-sm"
                data-test="letter-claims"
            >
                <summary class="cursor-pointer">
                    Where each claim comes from ({{
                        letter.data.claims.length
                    }})
                </summary>
                <ul class="mt-2 grid gap-2">
                    <li v-for="c in letter.data.claims" :key="c.sentence">
                        <p>{{ c.sentence }}</p>
                        <p class="text-muted-foreground">
                            CV: “{{ c.cv_evidence }}”
                        </p>
                    </li>
                </ul>
            </details>
        </div>
    </section>
</template>
