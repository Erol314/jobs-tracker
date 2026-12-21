<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { board } from '@/routes';
import { show as showCv } from '@/routes/cv';
import { recheck } from '@/routes/jobs';
import { file as eventFile, store as storeEvent } from '@/routes/jobs/events';

type Data = {
    eligibility?: { verdict: string; reason: string; quote: string | null };
    remote_policy?: { type: string; allowed_regions: string[] };
    contract_types?: string[];
    visa_sponsorship?: string;
    relocation?: string;
    languages_required?: string[];
    salary?: {
        min: number | null;
        max: number | null;
        currency: string | null;
        period: string | null;
    };
    seniority?: string | null;
    stack?: { matched: string[]; missing: string[] };
    red_flags?: string[];
    fit_score?: number;
    summary?: string;
};

const props = defineProps<{
    job: {
        id: number;
        title: string | null;
        company: string | null;
        location_text: string | null;
        url: string | null;
        source: string;
        also_seen: { source: string; url: string }[];
        description: string;
        stage: string;
        closed_reason: string | null;
        skip_reason: string | null;
        posting_closed: boolean;
    };
    assessment: {
        model: string;
        eligibility: string | null;
        fit_score: number | null;
        data: Data | null;
    } | null;
    assessments: {
        id: number;
        model: string;
        status: string;
        error: string | null;
        created_at: string;
    }[];
    events: {
        id: number;
        type: string;
        body: string | null;
        occurred_at: string;
        has_file: boolean;
        cv_version: { id: number; number: number; label: string } | null;
    }[];
    cvVersions: { id: number; number: number; label: string }[];
    assessmentMode: 'api' | 'claude_code';
    activeCvId: number | null;
    facts: {
        id: number;
        country: string;
        can_hire: boolean;
        evidence: string | null;
        source: string;
        learned_at: string;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Board', href: board() }] },
});

const d = computed<Data>(() => props.assessment?.data ?? {});
const latest = computed(() => props.assessments[0]);
const label = (v?: string | null) => (v ?? '').replaceAll('_', ' ');
const list = (v?: string[]) => (v?.length ? v.join(', ') : '—');
const date = (v: string) => new Date(v).toLocaleDateString();
const salary = computed(() => {
    const s = d.value.salary;
    if (!s || (s.min === null && s.max === null)) return '—';
    return `${s.min ?? '?'}–${s.max ?? '?'} ${s.currency ?? ''} ${s.period ?? ''}`.trim();
});
const eligibilityClass: Record<string, string> = {
    eligible: 'bg-green-600 text-white',
    likely: 'bg-lime-500 text-white',
    unclear: 'bg-amber-500 text-white',
    not_eligible: 'bg-red-600 text-white',
};

const runCheck = (model: 'default' | 'recheck') =>
    router.post(recheck(props.job.id).url, { model }, { preserveScroll: true });

const eventForm = useForm<{
    type: string;
    body: string;
    occurred_at: string;
    cv_version_id: number | null;
    file: File | null;
}>({
    type: 'note',
    body: '',
    occurred_at: '',
    cv_version_id: props.activeCvId,
    file: null,
});
const addEvent = () =>
    eventForm
        .transform((data) => ({
            ...data,
            cv_version_id: data.type === 'cv_sent' ? data.cv_version_id : null,
        }))
        .submit(storeEvent(props.job.id), {
            preserveScroll: true,
            onSuccess: () => eventForm.reset(),
        });
const pickFile = (e: Event) =>
    (eventForm.file = (e.target as HTMLInputElement).files?.[0] ?? null);
const eventTypes = ['note', 'cv_sent', 'contact', 'interview'];
const field =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs';
</script>

<template>
    <Head :title="job.title ?? 'Job'" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4">
        <header class="flex flex-wrap items-start gap-3">
            <div class="flex-1">
                <h1 class="text-xl font-semibold">
                    {{ job.title ?? 'Untitled job' }}
                </h1>
                <div class="text-muted-foreground">
                    {{ job.company ?? '—' }} ·
                    {{ job.location_text ?? 'location unknown' }}
                </div>
                <div class="mt-2 flex flex-wrap gap-1">
                    <Badge variant="secondary"
                        >{{ label(job.stage)
                        }}{{
                            job.closed_reason
                                ? ': ' + label(job.closed_reason)
                                : ''
                        }}</Badge
                    >
                    <Badge v-if="job.skip_reason" variant="destructive"
                        >auto-skipped: {{ label(job.skip_reason) }}</Badge
                    >
                    <Badge v-if="job.posting_closed" variant="destructive"
                        >posting closed</Badge
                    >
                </div>
            </div>
            <div class="flex flex-col items-end gap-1 text-sm">
                <a
                    v-if="job.url"
                    :href="job.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="underline"
                    >Open posting</a
                >
                <span class="text-muted-foreground"
                    >{{ job.source === 'added by hand' ? '' : 'via '
                    }}{{ job.source }}</span
                >
                <a
                    v-for="s in job.also_seen"
                    :key="s.url"
                    :href="s.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-muted-foreground underline"
                    >also on {{ s.source }}</a
                >
            </div>
        </header>

        <section class="rounded-lg border p-4">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-medium">Assessment</h2>
                <Badge
                    v-if="assessment?.eligibility"
                    :class="eligibilityClass[assessment.eligibility]"
                    >{{ label(assessment.eligibility) }}</Badge
                >
                <Badge
                    v-if="
                        assessment?.fit_score !== null &&
                        assessment?.fit_score !== undefined
                    "
                    variant="outline"
                    >fit {{ assessment.fit_score }}</Badge
                >
                <span v-if="assessment" class="text-xs text-muted-foreground"
                    >by {{ assessment.model }}</span
                >
                <div class="ml-auto flex gap-2">
                    <Button
                        v-if="latest?.status === 'failed'"
                        size="sm"
                        variant="outline"
                        @click="runCheck('default')"
                        >Retry</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="
                            latest?.status === 'queued' ||
                            latest?.status === 'waiting'
                        "
                        @click="runCheck('recheck')"
                        >{{
                            assessmentMode === 'api'
                                ? 'Re-check with Opus'
                                : 'Check again in Claude Code'
                        }}</Button
                    >
                </div>
            </div>

            <p
                v-if="latest?.status === 'queued'"
                class="mt-2 text-sm text-muted-foreground"
            >
                Assessing… {{ latest.error ?? '' }}
            </p>
            <p
                v-if="latest?.status === 'waiting'"
                class="mt-2 text-sm text-muted-foreground"
            >
                Waiting for Claude Code: run
                <code class="font-mono">/mcp__jobs-tracker__check-jobs</code>
                in Claude Code.
            </p>
            <p
                v-if="latest?.status === 'failed'"
                class="mt-2 text-sm text-red-600"
            >
                {{ latest.error }}
            </p>

            <template v-if="assessment">
                <p class="mt-3 text-sm">{{ d.eligibility?.reason }}</p>
                <blockquote
                    v-if="d.eligibility?.quote"
                    class="mt-2 border-l-2 pl-3 text-sm text-muted-foreground italic"
                >
                    “{{ d.eligibility.quote }}”
                </blockquote>
                <p v-if="d.summary" class="mt-3 text-sm">{{ d.summary }}</p>

                <dl
                    class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2"
                >
                    <div>
                        <dt class="text-muted-foreground">Remote policy</dt>
                        <dd>
                            {{ label(d.remote_policy?.type) || '—' }}
                            {{
                                d.remote_policy?.allowed_regions?.length
                                    ? '(' +
                                      d.remote_policy.allowed_regions.join(
                                          ', ',
                                      ) +
                                      ')'
                                    : ''
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Contract</dt>
                        <dd>{{ list(d.contract_types) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            Visa sponsorship / relocation
                        </dt>
                        <dd>
                            {{ d.visa_sponsorship ?? '—' }} /
                            {{ d.relocation ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            Languages required
                        </dt>
                        <dd>{{ list(d.languages_required) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Salary</dt>
                        <dd>{{ salary }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Seniority</dt>
                        <dd>{{ d.seniority ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Stack matched</dt>
                        <dd>{{ list(d.stack?.matched) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Stack missing</dt>
                        <dd>{{ list(d.stack?.missing) }}</dd>
                    </div>
                </dl>
                <ul
                    v-if="d.red_flags?.length"
                    class="mt-3 list-disc pl-5 text-sm text-red-600"
                >
                    <li v-for="flag in d.red_flags" :key="flag">{{ flag }}</li>
                </ul>
            </template>
        </section>

        <section v-if="facts.length" class="rounded-lg border p-4">
            <h2 class="font-medium">What we know about {{ job.company }}</h2>
            <ul class="mt-2 space-y-1 text-sm">
                <li v-for="fact in facts" :key="fact.id">
                    <span
                        :class="
                            fact.can_hire ? 'text-green-600' : 'text-red-600'
                        "
                        >{{ fact.can_hire ? 'Can' : 'Cannot' }} hire in
                        {{ fact.country }}</span
                    >
                    — {{ fact.evidence }}
                    <span class="text-muted-foreground"
                        >({{ fact.source }}, {{ date(fact.learned_at) }})</span
                    >
                </li>
            </ul>
        </section>

        <section class="rounded-lg border p-4">
            <h2 class="font-medium">Timeline</h2>
            <form
                class="mt-3 grid gap-3 sm:grid-cols-[10rem_1fr]"
                @submit.prevent="addEvent"
            >
                <div class="grid gap-1">
                    <Label for="event-type">Type</Label>
                    <select
                        id="event-type"
                        v-model="eventForm.type"
                        :class="field"
                    >
                        <option v-for="t in eventTypes" :key="t" :value="t">
                            {{ label(t) }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1">
                    <Label for="event-body">Details</Label>
                    <Input
                        id="event-body"
                        v-model="eventForm.body"
                        :placeholder="
                            eventForm.type === 'cv_sent'
                                ? 'Where / to whom'
                                : 'What happened'
                        "
                    />
                    <InputError
                        :message="
                            eventForm.errors.body || eventForm.errors.type
                        "
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="event-date">When</Label>
                    <Input
                        id="event-date"
                        v-model="eventForm.occurred_at"
                        type="date"
                    />
                </div>
                <div v-if="eventForm.type === 'cv_sent'" class="grid gap-1">
                    <Label for="event-cv">CV version</Label>
                    <select
                        id="event-cv"
                        v-model="eventForm.cv_version_id"
                        :class="field"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="v in cvVersions"
                            :key="v.id"
                            :value="v.id"
                        >
                            v{{ v.number }} · {{ v.label }}
                        </option>
                    </select>
                    <InputError :message="eventForm.errors.cv_version_id" />
                </div>
                <div v-if="eventForm.type === 'cv_sent'" class="grid gap-1">
                    <Label for="event-file"
                        >Or a one-off file (pdf, doc, docx)</Label
                    >
                    <input
                        id="event-file"
                        type="file"
                        accept=".pdf,.doc,.docx"
                        class="text-sm"
                        @change="pickFile"
                    />
                    <InputError :message="eventForm.errors.file" />
                </div>
                <div class="sm:col-span-2">
                    <Button size="sm" :disabled="eventForm.processing"
                        >Add to timeline</Button
                    >
                </div>
            </form>

            <ol class="mt-4 space-y-2 text-sm">
                <li v-for="event in events" :key="event.id" class="flex gap-3">
                    <span class="w-24 shrink-0 text-muted-foreground">{{
                        date(event.occurred_at)
                    }}</span>
                    <span class="font-medium">{{ label(event.type) }}</span>
                    <Link
                        v-if="event.cv_version"
                        :href="showCv(event.cv_version.id)"
                        class="underline"
                        >v{{ event.cv_version.number }} ·
                        {{ event.cv_version.label }}</Link
                    >
                    <span>{{ event.body }}</span>
                    <a
                        v-if="event.has_file"
                        :href="eventFile(event.id).url"
                        class="underline"
                        >file</a
                    >
                </li>
                <li v-if="!events.length" class="text-muted-foreground">
                    Nothing yet.
                </li>
            </ol>
        </section>

        <section class="rounded-lg border p-4">
            <h2 class="font-medium">Checks</h2>
            <ul class="mt-2 space-y-1 text-sm">
                <li v-for="a in assessments" :key="a.id">
                    {{ date(a.created_at) }} · {{ a.model }} · {{ a.status
                    }}<span v-if="a.error" class="text-muted-foreground">
                        — {{ a.error }}</span
                    >
                </li>
            </ul>
        </section>

        <section class="rounded-lg border p-4">
            <h2 class="font-medium">Original description</h2>
            <p class="mt-2 text-sm whitespace-pre-line">
                {{ job.description }}
            </p>
        </section>
    </div>
</template>
