<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { Clock, ExternalLink } from '@lucide/vue';
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import ApplyBlockedNotice from '@/components/ApplyBlockedNotice.vue';
import type { ApplyBlocked } from '@/components/ApplyBlockedNotice.vue';
import BlockCompany from '@/components/BlockCompany.vue';
import CopyValue from '@/components/CopyValue.vue';
import CoverLetterPanel from '@/components/CoverLetterPanel.vue';
import type { CoverLetter } from '@/components/CoverLetterPanel.vue';
import InputError from '@/components/InputError.vue';
import PinnedBar from '@/components/PinnedBar.vue';
import PostingDescription from '@/components/PostingDescription.vue';
import ReplySuggestion from '@/components/ReplySuggestion.vue';
import type { ReplyRow } from '@/types';
import WaitingReplies from '@/components/WaitingReplies.vue';
import StepPicker from '@/components/StepPicker.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { useActivityReload } from '@/composables/useActivity';
import { useInView } from '@/composables/useInView';
import { boardReturn, markReturning } from '@/lib/boardReturn';
import { eligibilityClass, STAGES, stageLabel } from '@/lib/stages';
import {
    effectiveUploadLimit,
    FILE_FIELD_CLASS,
    fileSizeError,
    formatBytes,
} from '@/lib/uploadLimit';
import { board } from '@/routes';
import { show as showCv } from '@/routes/cv';
import { checkNow, recheck, stage as moveStage } from '@/routes/jobs';
import { file as eventFile, store as storeEvent } from '@/routes/jobs/events';

type Requirement = {
    text: string;
    importance: 'must' | 'important' | 'nice';
    category: string;
    match: 'strong' | 'partial' | 'none';
    evidence: string | null;
};
const importanceOrder = { must: 0, important: 1, nice: 2 };
const matchMark = { strong: '✓', partial: '◐', none: '✗' };
const matchClass = {
    strong: 'text-success',
    partial: 'text-warning',
    none: 'text-danger',
};

type Data = {
    eligibility?: { verdict: string; reason: string; quote: string | null };
    remote_policy?: { type: string; allowed_regions: string[] };
    contract_types?: string[];
    visa_sponsorship?: string;
    relocation?: string;
    // Names only in checks from before languages carried a level.
    languages_required?: (
        | string
        | { language: string; level: string | null; required: boolean }
    )[];
    salary?: {
        min: number | null;
        max: number | null;
        currency: string | null;
        period: string | null;
    };
    seniority?: string | null;
    employment_type?: string | null;
    stack?: { matched: string[]; missing: string[] };
    requirements?: Requirement[];
    domain_overlap?: string[];
    fit?: {
        score: number;
        source: 'requirements' | 'claude';
        base: number | null;
        domain_bonus: number;
        red_flag_penalty: number;
        missing_must: number;
        cap: number | null;
    };
    red_flags?: string[];
    timezone_requirement?: {
        utc_from: number | null;
        utc_to: number | null;
        quote: string | null;
    };
    location?: {
        reason: string | null;
        distance_km: number | null;
        timezone_mismatch: boolean;
        priority: boolean;
        notes?: string[];
    };
    fit_score?: number;
    summary?: string;
};

const props = defineProps<{
    job: {
        id: number;
        title: string | null;
        company: string | null;
        company_id: number | null;
        company_blocked: boolean;
        location_text: string | null;
        source: string;
        /** Where the job was found, best place to apply first (ApplyLinks). */
        links: { source: string; url: string }[];
        stage: string;
        closed_reason: string | null;
        step: string | null;
        skip_reason: string | null;
        posting_closed: boolean;
    };
    applyBlocked: ApplyBlocked | null;
    description: { text: string; html: string };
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
        in_batch: boolean;
        created_at: string;
        running: boolean;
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
    coverLetter: CoverLetter | null;
    assessmentMode: 'api' | 'claude_code';
    activeCvId: number | null;
    maxFileBytes: number;
    serverMaxBytes: number | null;
    pendingReplies: ReplyRow[];
    waitingReplies: ReplyRow[];
    closedReasons: string[];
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

// Back leads to the list the job was opened from, at the same spot; the bar keeps it in view on a long page.
// The browser tab holds that spot, so the server renders the plain board link first.
const back = ref({ url: board().url, label: 'Back to board' });
onMounted(() => {
    back.value = boardReturn(board().url);
    setLayoutProps({
        breadcrumbs: [
            { title: 'Board', href: back.value.url, back: true },
            { title: props.job.title ?? 'Untitled job', href: '' },
        ],
    });
});
const titleVisible = useInView(useTemplateRef<HTMLElement>('title'));

const d = computed<Data>(() => props.assessment?.data ?? {});

// Must-haves first, then the CV's gaps before its matches.
const requirements = computed(() =>
    [...(d.value.requirements ?? [])].sort(
        (a, b) =>
            importanceOrder[a.importance] - importanceOrder[b.importance] ||
            matchOrder[a.match] - matchOrder[b.match],
    ),
);
const matchOrder = { none: 0, partial: 1, strong: 2 };
// The app's own location rules (distance, working hours, priority) on top of Claude's verdict.
const locationNote = computed(() => {
    const l = d.value.location;
    if (!l) return null;
    const notes = [l.reason];
    if (l.timezone_mismatch && !l.reason)
        notes.push('Working hours outside your timezone window: ranked last.');
    if (l.distance_km !== null && !l.reason)
        notes.push(`${l.distance_km} km from home.`);
    if (l.priority) notes.push('In one of your priority countries.');
    if (l.notes?.includes('stretch role'))
        notes.push('A stretch role: above your level, within your reach.');
    const languages = l.notes?.filter((n) => n.endsWith('?')) ?? [];
    if (languages.length)
        notes.push(`Check the language level: ${languages.join(', ')}`);
    return notes.filter(Boolean).join(' ') || null;
});
const fitExplained = computed(() => {
    const f = d.value.fit;
    if (!f || f.source !== 'requirements') return null;
    const parts = [`Requirements met: ${f.base}`];
    if (f.domain_bonus) parts.push(`+${f.domain_bonus} shared domains`);
    if (f.red_flag_penalty) parts.push(`−${f.red_flag_penalty} red flags`);
    if (f.cap !== null)
        parts.push(
            `capped at ${f.cap}: ${f.missing_must} must-have(s) not in your CV`,
        );
    return `Fit ${f.score} = ${parts.join(', ')}.`;
});
const latest = computed(() => props.assessments[0]);
const label = (v?: string | null) => (v ?? '').replaceAll('_', ' ');

const openStages = STAGES.filter((s) => s.key !== 'closed');
const moveTo = (to: string, closedReason?: string) =>
    router.patch(
        moveStage(props.job.id).url,
        { stage: to, closed_reason: closedReason ?? null },
        { preserveScroll: true },
    );
const list = (v?: string[]) => (v?.length ? v.join(', ') : '—');
const languages = computed(() =>
    list(
        d.value.languages_required?.map((l) => {
            if (typeof l === 'string') return l;
            const level = l.level === 'fluent' ? 'fluent' : (l.level ?? '');
            return (
                `${l.language} ${level}`.trim() +
                (l.required ? '' : ' (a plus)')
            );
        }),
    ),
);
const date = (v: string) => new Date(v).toLocaleDateString();
const salary = computed(() => {
    const s = d.value.salary;
    if (!s || (s.min === null && s.max === null)) return '—';
    return `${s.min ?? '?'}–${s.max ?? '?'} ${s.currency ?? ''} ${s.period ?? ''}`.trim();
});

const runCheck = (model: 'default' | 'recheck') =>
    router.post(recheck(props.job.id).url, { model }, { preserveScroll: true });
const checkJobNow = () =>
    router.post(checkNow(props.job.id).url, {}, { preserveScroll: true });

// A check under way (not one in a batch: its answer takes up to a day). Its result shows up on its own.
const checking = computed(
    () =>
        (latest.value?.status === 'queued' && !latest.value.in_batch) ||
        !!latest.value?.running,
);
// What background work changes here: a check (verdict, hiring facts, a stage move and its event), a reply Claude
// sorts (which can move the job too), a cover letter. The posting and the lists to pick from stay as they are.
useActivityReload({
    only: [
        'job',
        'assessment',
        'assessments',
        'facts',
        'events',
        'pendingReplies',
        'waitingReplies',
        'coverLetter',
    ],
});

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
const eventFileLimit = computed(() =>
    effectiveUploadLimit(props.maxFileBytes, props.serverMaxBytes),
);
const addEvent = () => {
    if (eventForm.type === 'cv_sent') {
        const error = fileSizeError(
            eventForm.file,
            props.maxFileBytes,
            props.serverMaxBytes,
        );
        if (error) {
            eventForm.setError('file', error);
            return;
        }
    }
    eventForm
        .transform((data) => ({
            ...data,
            cv_version_id: data.type === 'cv_sent' ? data.cv_version_id : null,
        }))
        .submit(storeEvent(props.job.id), {
            preserveScroll: true,
            onSuccess: () => eventForm.reset(),
        });
};
const pickFile = (e: Event) => {
    eventForm.file = (e.target as HTMLInputElement).files?.[0] ?? null;
    eventForm.clearErrors('file');
    const error = fileSizeError(
        eventForm.file,
        props.maxFileBytes,
        props.serverMaxBytes,
    );
    if (error) {
        eventForm.setError('file', error);
    }
};
const eventTypes = ['note', 'cv_sent', 'contact', 'interview'];
</script>

<template>
    <Head :title="job.title ?? 'Job'" />

    <PinnedBar
        :back-url="back.url"
        :back-label="back.label"
        :show-title="!titleVisible"
        @back="markReturning"
    >
        <template #title>
            <span class="font-medium">{{ job.title ?? 'Untitled job' }}</span>
            <span v-if="job.company" class="text-muted-foreground">
                · {{ job.company }}</span
            >
        </template>
        <Badge
            v-if="assessment?.eligibility && !titleVisible"
            :class="[
                'hidden sm:inline-flex',
                eligibilityClass[assessment.eligibility],
            ]"
            >{{ label(assessment.eligibility) }}</Badge
        >
        <Button
            v-if="job.links[0]"
            as-child
            variant="ghost"
            size="sm"
            class="shrink-0"
        >
            <a
                :href="job.links[0].url"
                target="_blank"
                rel="noopener noreferrer"
                ><span class="max-[26rem]:sr-only">Open posting</span
                ><ExternalLink
            /></a>
        </Button>
    </PinnedBar>

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4">
        <header class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <h1 ref="title" class="text-xl font-semibold wrap-anywhere">
                    {{ job.title ?? 'Untitled job' }}
                </h1>
                <div class="text-muted-foreground">
                    {{ job.company ?? '—' }} ·
                    {{ job.location_text ?? 'location unknown' }}
                </div>
                <div class="mt-2 flex flex-wrap gap-1">
                    <Badge variant="secondary"
                        >{{ stageLabel(job.stage)
                        }}{{
                            job.closed_reason
                                ? ': ' + label(job.closed_reason)
                                : ''
                        }}</Badge
                    >
                    <Badge v-if="job.skip_reason" variant="destructive"
                        >auto-skipped: {{ label(job.skip_reason) }}</Badge
                    >
                    <BlockCompany
                        v-if="job.company_id && job.company"
                        :company-id="job.company_id"
                        :company-name="job.company"
                        :blocked="job.company_blocked"
                    />
                    <StepPicker
                        :job-id="job.id"
                        :stage="job.stage"
                        :step="job.step"
                    />
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="outline"
                                size="sm"
                                class="h-6 px-2 text-xs"
                                data-test="move-job"
                                >Move to…</Button
                            >
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start">
                            <DropdownMenuItem
                                v-for="s in openStages.filter(
                                    (s) => s.key !== job.stage,
                                )"
                                :key="s.key"
                                @select="moveTo(s.key)"
                                >{{ s.title }}</DropdownMenuItem
                            >
                            <DropdownMenuSub>
                                <DropdownMenuSubTrigger
                                    >Closed</DropdownMenuSubTrigger
                                >
                                <DropdownMenuSubContent>
                                    <DropdownMenuItem
                                        v-for="r in closedReasons"
                                        :key="r"
                                        class="capitalize"
                                        @select="moveTo('closed', r)"
                                        >{{ label(r) }}</DropdownMenuItem
                                    >
                                </DropdownMenuSubContent>
                            </DropdownMenuSub>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Badge v-if="job.posting_closed" variant="destructive"
                        >posting closed</Badge
                    >
                </div>
            </div>
            <div class="flex flex-col items-end gap-1 text-sm">
                <a
                    v-if="job.links[0]"
                    :href="job.links[0].url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="underline"
                    data-test="open-posting"
                    >Open posting{{
                        job.links[0].source === job.source
                            ? ''
                            : ` on ${job.links[0].source}`
                    }}</a
                >
                <span class="text-muted-foreground"
                    >{{ job.source === 'added by hand' ? '' : 'found via '
                    }}{{ job.source }}</span
                >
                <a
                    v-for="s in job.links.slice(1)"
                    :key="s.url"
                    :href="s.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-muted-foreground underline"
                    >also on {{ s.source }}</a
                >
            </div>
        </header>

        <ApplyBlockedNotice v-if="applyBlocked" :block="applyBlocked" />

        <section class="rounded-lg border bg-card p-4">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-medium">Assessment</h2>
                <Badge
                    v-if="assessment?.eligibility"
                    :class="eligibilityClass[assessment.eligibility]"
                    data-test="verdict"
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
                        :disabled="checking || latest?.status === 'waiting'"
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
                v-if="latest?.status === 'queued' && latest.in_batch"
                class="mt-2 text-sm text-muted-foreground"
                data-test="check-in-batch"
            >
                {{
                    latest.error ??
                    'Waiting for the next batch: cheaper, back within 24 hours.'
                }}
            </p>
            <p
                v-else-if="latest?.status === 'queued'"
                class="mt-2 text-sm text-muted-foreground"
            >
                Assessing… {{ latest.error ?? '' }}
            </p>
            <div
                v-if="latest?.running"
                class="mt-3 flex gap-3 rounded-md border border-info/50 bg-info-soft p-3 text-sm"
            >
                <Spinner class="mt-0.5 size-4 shrink-0 text-info" />
                <div class="space-y-1">
                    <p class="font-medium">Claude Code is checking this job…</p>
                    <p class="text-muted-foreground">
                        It usually takes a minute or two. The result appears
                        here on its own.
                    </p>
                </div>
            </div>
            <div
                v-else-if="latest?.status === 'waiting'"
                class="mt-3 flex gap-3 rounded-md border border-warning/50 bg-warning-soft p-3 text-sm"
            >
                <Clock class="mt-0.5 size-4 shrink-0 text-warning" />
                <div class="flex-1 space-y-2">
                    <p class="font-medium">Not checked yet</p>
                    <p v-if="latest.error" class="text-danger">
                        Last try: {{ latest.error }}
                    </p>
                    <Button size="sm" @click="checkJobNow">Check now</Button>
                    <p class="text-muted-foreground">
                        Runs Claude Code on this computer with your
                        subscription. Or type this in Claude Code yourself:
                        <CopyValue value="/mcp__jobs-tracker__check-jobs" />
                    </p>
                </div>
            </div>
            <p
                v-if="latest?.status === 'failed'"
                class="mt-2 text-sm text-danger"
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
                <p
                    v-if="locationNote"
                    class="mt-2 text-sm text-warning"
                    data-test="location-note"
                >
                    {{ locationNote }}
                </p>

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
                        <dd data-test="languages-required">{{ languages }}</dd>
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
                        <dt class="text-muted-foreground">Employment type</dt>
                        <dd data-test="employment-type">
                            {{ d.employment_type?.replaceAll('_', ' ') ?? '—' }}
                        </dd>
                    </div>
                    <template v-if="d.stack && !d.requirements">
                        <div>
                            <dt class="text-muted-foreground">Stack matched</dt>
                            <dd>{{ list(d.stack?.matched) }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Stack missing</dt>
                            <dd>{{ list(d.stack?.missing) }}</dd>
                        </div>
                    </template>
                    <div v-if="d.domain_overlap?.length">
                        <dt class="text-muted-foreground">Domains you share</dt>
                        <dd>{{ list(d.domain_overlap) }}</dd>
                    </div>
                </dl>

                <div v-if="requirements.length" class="mt-4">
                    <h3 class="text-sm font-medium">
                        Requirements against your CV
                    </h3>
                    <p
                        v-if="fitExplained"
                        class="text-xs text-muted-foreground"
                    >
                        {{ fitExplained }}
                    </p>
                    <ul class="mt-2 grid gap-1.5 text-sm">
                        <li
                            v-for="(r, i) in requirements"
                            :key="i"
                            class="flex gap-2"
                        >
                            <span
                                class="w-4 shrink-0 text-center"
                                :class="matchClass[r.match]"
                                :title="r.match"
                                >{{ matchMark[r.match] }}</span
                            >
                            <span class="min-w-0">
                                <Badge
                                    variant="outline"
                                    class="mr-1 align-middle text-[10px]"
                                    :class="
                                        r.importance === 'must'
                                            ? 'border-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ r.importance }}</Badge
                                >
                                {{ r.text }}
                                <span
                                    v-if="r.evidence"
                                    class="block text-xs text-muted-foreground"
                                    >{{ r.evidence }}</span
                                >
                            </span>
                        </li>
                    </ul>
                </div>
                <ul
                    v-if="d.red_flags?.length"
                    class="mt-3 list-disc pl-5 text-sm text-danger"
                >
                    <li v-for="flag in d.red_flags" :key="flag">{{ flag }}</li>
                </ul>
            </template>
        </section>

        <CoverLetterPanel
            v-if="job.stage !== 'closed' || coverLetter"
            :job-id="job.id"
            :letter="coverLetter"
            :highlight="job.stage === 'to_apply'"
        />

        <section v-if="facts.length" class="rounded-lg border bg-card p-4">
            <h2 class="font-medium">What we know about {{ job.company }}</h2>
            <ul class="mt-2 space-y-1 text-sm">
                <li v-for="fact in facts" :key="fact.id">
                    <span
                        :class="fact.can_hire ? 'text-success' : 'text-danger'"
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

        <section
            v-if="pendingReplies.length || waitingReplies.length"
            class="grid gap-2 rounded-lg border border-primary bg-card p-4"
        >
            <h2 class="font-medium">Reply from the employer</h2>
            <WaitingReplies
                :replies="waitingReplies"
                :assessment-mode="assessmentMode"
            />
            <ReplySuggestion
                v-for="r in pendingReplies"
                :key="r.id"
                :reply="r"
            />
        </section>

        <section class="rounded-lg border bg-card p-4">
            <h2 class="font-medium">Timeline</h2>
            <form
                class="mt-3 grid gap-3 sm:grid-cols-[10rem_1fr]"
                @submit.prevent="addEvent"
            >
                <div class="grid gap-1">
                    <Label for="event-type">Type</Label>
                    <NativeSelect id="event-type" v-model="eventForm.type">
                        <option v-for="t in eventTypes" :key="t" :value="t">
                            {{ label(t) }}
                        </option>
                    </NativeSelect>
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
                    <NativeSelect
                        id="event-cv"
                        v-model="eventForm.cv_version_id"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="v in cvVersions"
                            :key="v.id"
                            :value="v.id"
                        >
                            v{{ v.number }} · {{ v.label }}
                        </option>
                    </NativeSelect>
                    <InputError :message="eventForm.errors.cv_version_id" />
                </div>
                <div
                    v-if="eventForm.type === 'cv_sent'"
                    class="grid gap-1 sm:col-span-2"
                >
                    <Label for="event-file"
                        >Or a one-off file (pdf, doc, docx, max
                        {{ formatBytes(eventFileLimit) }})</Label
                    >
                    <input
                        id="event-file"
                        type="file"
                        accept=".pdf,.doc,.docx"
                        :class="FILE_FIELD_CLASS"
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

        <section class="rounded-lg border bg-card p-4">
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

        <PostingDescription :html="description.html" :text="description.text" />
    </div>
</template>
