<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { applyExisting, edit, update } from '@/routes/automation-settings';

type RuleRow = {
    key: string;
    mode: string;
    modes: string[];
    default_mode: string;
    fit?: number;
    days?: number;
};

const props = defineProps<{ rules: RuleRow[]; existing: number }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Automation', href: edit() }] },
});

// What each rule watches for and what it does. {n} is where the rule's number input goes.
const TEXT: Record<string, { when: string; move: string; note?: string }> = {
    eligible_fit: {
        when: 'A check says eligible, fit ≥ {n}, working hours fit your timezone',
        move: 'Inbox → To apply',
    },
    likely_fit: {
        when: 'A check says likely eligible, fit ≥ {n}',
        move: 'Inbox → To apply',
    },
    application_sent: {
        when: 'You log "CV sent", or a "thanks for applying" email arrives',
        move: 'Inbox / To apply → Applied',
        note: 'While this is on, the mail check also looks for emails from companies in To apply.',
    },
    acknowledged: {
        when: 'A "thanks for applying" email for a job in Applied',
        move: 'step: Acknowledged',
    },
    interview: {
        when: 'An interview or test-task email',
        move: '→ Interviewing · Screening call / Test task',
    },
    offer: {
        when: 'An offer email',
        move: '→ Offer · Received',
        note: 'Only suggested while the job is in Interviewing.',
    },
    rejection: {
        when: 'A rejection email',
        move: '→ Closed · rejected',
        note: 'Only suggested while the job is in Interviewing or Offer.',
    },
    stale_inbox: {
        when: '{n} days untouched in the Inbox',
        move: '→ Closed · not interested',
    },
    ghosted: {
        when: '{n} days in Applied without a reply',
        move: '→ Closed · ghosted',
    },
    apply_reminder: {
        when: '{n} days in To apply',
        move: 'a reminder on the card, nothing moves',
    },
};

const GROUPS: { title: string; hint?: string; keys: string[] }[] = [
    {
        title: 'When a check finishes',
        keys: ['eligible_fit', 'likely_fit'],
    },
    {
        title: 'When you apply, or an email arrives',
        hint: 'Email rules need a connected mailbox (Settings → Email).',
        keys: [
            'application_sent',
            'acknowledged',
            'interview',
            'offer',
            'rejection',
        ],
    },
    {
        title: 'Over time',
        hint: 'Checked once a day.',
        keys: ['stale_inbox', 'ghosted', 'apply_reminder'],
    },
];

const INTRO =
    'Rules that move jobs between stages for you. Suggest shows the move on the card or reply, ' +
    "and you make it with one click. Auto makes the move, writes it on the job's timeline, " +
    'and the card offers Undo for a day.';

const MODE_TITLE: Record<string, string> = {
    off: 'Off',
    suggest: 'Suggest',
    auto: 'Auto',
    on: 'On',
};

const byKey = Object.fromEntries(props.rules.map((r) => [r.key, r]));

const form = useForm({
    rules: Object.fromEntries(
        props.rules.map((r) => [
            r.key,
            {
                mode: r.mode,
                ...(r.fit !== undefined ? { fit: r.fit } : {}),
                ...(r.days !== undefined ? { days: r.days } : {}),
            },
        ]),
    ) as Record<string, { mode: string; fit?: number; days?: number }>,
});

const numberKey = (key: string) =>
    byKey[key]?.fit !== undefined ? 'fit' : 'days';
const parts = (key: string) => TEXT[key].when.split('{n}');
const error = (key: string, field: string) =>
    (form.errors as Record<string, string>)[`rules.${key}.${field}`];

const save = () => form.put(update().url, { preserveScroll: true });
const runExisting = () =>
    router.post(applyExisting().url, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Automation" />

    <div class="flex flex-col space-y-6">
        <Heading variant="small" title="Automation" :description="INTRO" />

        <p class="text-sm text-muted-foreground">
            Rules never put a job back into a stage you moved it out of, never
            touch auto-skipped jobs, and never move a job out of Interviewing or
            Offer on their own.
        </p>

        <form class="grid gap-8" @submit.prevent="save">
            <section
                v-for="group in GROUPS"
                :key="group.title"
                class="grid gap-3"
            >
                <div>
                    <h3 class="text-sm font-semibold">{{ group.title }}</h3>
                    <p v-if="group.hint" class="text-xs text-muted-foreground">
                        {{ group.hint }}
                    </p>
                </div>
                <div
                    v-for="key in group.keys"
                    :key="key"
                    class="grid gap-2 rounded-md border bg-card p-3 text-sm"
                    :data-test="`rule-${key}`"
                >
                    <div class="flex flex-wrap items-center gap-x-1 gap-y-2">
                        <span>{{ parts(key)[0] }}</span>
                        <input
                            v-if="parts(key).length > 1"
                            v-model.number="form.rules[key][numberKey(key)]"
                            type="number"
                            :min="numberKey(key) === 'fit' ? 0 : 1"
                            :max="numberKey(key) === 'fit' ? 100 : 365"
                            class="h-7 w-16 rounded-md border bg-background px-2 text-sm"
                            :aria-label="`${key} ${numberKey(key)}`"
                            :data-test="`rule-${key}-number`"
                        />
                        <span v-if="parts(key).length > 1">{{
                            parts(key)[1]
                        }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-muted-foreground">{{
                            TEXT[key].move
                        }}</span>
                        <div
                            class="ml-auto inline-flex overflow-hidden rounded-md border"
                            role="radiogroup"
                            :aria-label="`Mode for ${TEXT[key].when}`"
                        >
                            <button
                                v-for="mode in byKey[key].modes"
                                :key="mode"
                                type="button"
                                role="radio"
                                :aria-checked="form.rules[key].mode === mode"
                                class="px-2.5 py-1 text-xs font-medium not-first:border-l"
                                :class="
                                    form.rules[key].mode === mode
                                        ? 'bg-primary text-primary-foreground'
                                        : 'hover:bg-muted'
                                "
                                :data-test="`rule-${key}-${mode}`"
                                @click="form.rules[key].mode = mode"
                            >
                                {{ MODE_TITLE[mode] }}
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="TEXT[key].note"
                        class="text-xs text-muted-foreground"
                    >
                        {{ TEXT[key].note }}
                    </p>
                    <InputError
                        :message="
                            error(key, 'mode') ?? error(key, numberKey(key))
                        "
                    />
                </div>
                <div
                    v-if="group.keys.includes('eligible_fit')"
                    class="flex flex-wrap items-center gap-3 text-sm"
                >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        :disabled="existing === 0 || form.isDirty"
                        data-test="apply-existing"
                        @click="runExisting"
                        >Apply to the jobs already in the Inbox ({{
                            existing
                        }})</Button
                    >
                    <span class="text-xs text-muted-foreground">{{
                        form.isDirty
                            ? 'Save first: this uses the saved rules.'
                            : 'Rules only run on new checks; this runs them once on the Inbox.'
                    }}</span>
                </div>
            </section>

            <Button :disabled="form.processing" class="justify-self-start"
                >Save</Button
            >
        </form>
    </div>
</template>
