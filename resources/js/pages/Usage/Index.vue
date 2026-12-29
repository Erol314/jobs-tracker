<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import SpendChart from '@/components/usage/SpendChart.vue';
import { actionOf, tokens } from '@/lib/aiActions';
import { usd } from '@/lib/usd';
import { show as showJob } from '@/routes/jobs';
import { usage } from '@/routes';
import { edit as editSpend } from '@/routes/ai-spend-settings';

type Sums = { name: string; cost: number; calls: number; tokens: number };

const props = defineProps<{
    period: 'today' | '7d' | '30d' | 'month';
    from: string;
    totals: {
        cost: number;
        calls: number;
        tokens: number;
        jobs: number;
        unpriced: number;
    };
    unpriced_models: string[];
    days: { date: string; action: string; cost: number }[];
    actions: Sums[];
    boards: {
        source: string;
        name: string;
        cost: number;
        jobs: number;
        eligible: number;
    }[];
    models: Sums[];
    recent: {
        id: number;
        action: string;
        via: string;
        model: string;
        cost_usd: number | null;
        tokens: number;
        duration_ms: number | null;
        stop_reason: string | null;
        error: string | null;
        shared_by: number;
        created_at: string;
        job: {
            id: number;
            title: string | null;
            company: string | null;
        } | null;
    }[];
    claudeCode: boolean;
    pricesCheckedAt: string | null;
}>();

// Prices are read daily; a week without a reading means the costs may be off.
const STALE_DAYS = 7;
const pricesStale = computed(
    () =>
        props.pricesCheckedAt === null ||
        Date.now() - new Date(props.pricesCheckedAt).getTime() >
            STALE_DAYS * 86_400_000,
);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Usage', href: usage() }] },
});

const periods = [
    { key: 'today', label: 'Today' },
    { key: '7d', label: '7 days' },
    { key: '30d', label: '30 days' },
    { key: 'month', label: 'This month' },
] as const;

const today = new Date().toISOString().slice(0, 10);

const tiles = computed(() => [
    { label: 'Spent', value: usd(props.totals.cost) },
    {
        label: 'Calls to Claude',
        value: Math.round(props.totals.calls).toLocaleString('en-US'),
    },
    { label: 'Tokens', value: tokens(props.totals.tokens) },
    {
        label: 'Per checked job',
        value:
            props.totals.jobs > 0
                ? usd(
                      props.days
                          .filter((d) =>
                              ['check', 'recheck'].includes(d.action),
                          )
                          .reduce((s, d) => s + d.cost, 0) / props.totals.jobs,
                  )
                : '—',
    },
]);

const jobLink = 'block truncate text-xs text-muted-foreground hover:underline';

const calls = (n: number) => (Number.isInteger(n) ? String(n) : n.toFixed(1));

const when = (at: string) =>
    new Date(at).toLocaleString('en-GB', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });

const seconds = (ms: number | null) =>
    ms === null ? '' : `${(ms / 1000).toFixed(ms < 10_000 ? 1 : 0)} s`;

/** A stop before the end of the answer: a token limit or a refusal, worth a look. */
const cutOff = (r: (typeof props.recent)[number]) =>
    r.stop_reason !== null && r.stop_reason !== 'end_turn';
</script>

<template>
    <Head title="Usage" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Usage"
                description="Where Claude's tokens go: estimated cost at API prices, from every call this app makes."
            />
            <nav
                class="flex rounded-md border p-0.5 text-sm"
                aria-label="Period"
                data-test="usage-period"
            >
                <Link
                    v-for="p in periods"
                    :key="p.key"
                    :href="usage({ query: { period: p.key } })"
                    preserve-scroll
                    class="rounded px-3 py-1"
                    :class="
                        p.key === period
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-current="p.key === period ? 'page' : undefined"
                >
                    {{ p.label }}
                </Link>
            </nav>
        </div>

        <dl
            class="grid grid-cols-2 gap-3 sm:grid-cols-4"
            data-test="usage-totals"
        >
            <div
                v-for="t in tiles"
                :key="t.label"
                class="rounded-lg border bg-card p-4"
            >
                <dt class="text-xs text-muted-foreground">{{ t.label }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ t.value }}
                </dd>
            </div>
        </dl>
        <p
            v-if="pricesStale"
            class="-mt-4 rounded-md border border-warning/50 bg-warning-soft px-3 py-2 text-xs"
            data-test="usage-prices-stale"
        >
            {{
                pricesCheckedAt
                    ? `Anthropic's prices were last read on ${new Date(pricesCheckedAt).toLocaleDateString()}`
                    : "Anthropic's prices have not been read yet"
            }}, so these costs may be off.
            <Link :href="editSpend()" class="underline underline-offset-2"
                >Check them</Link
            >.
        </p>
        <p
            v-if="totals.unpriced > 0"
            class="-mt-4 rounded-md border border-warning/50 bg-warning-soft px-3 py-2 text-xs"
            data-test="usage-unpriced"
        >
            {{ totals.unpriced }} call(s) used a model whose price this app does
            not know ({{ unpriced_models.join(', ') }}); their cost is not in
            the sums.
            <Link :href="editSpend()" class="underline underline-offset-2"
                >Set its price</Link
            >
            and they are counted.
        </p>

        <section
            v-if="period !== 'today'"
            class="rounded-lg border bg-card p-4"
        >
            <h2 class="mb-3 text-sm font-medium">Spend per day</h2>
            <SpendChart :days="days" :from="from" :to="today" />
        </section>

        <div class="grid gap-6 md:grid-cols-2">
            <section
                class="rounded-lg border bg-card p-4"
                data-test="usage-actions"
            >
                <h2 class="mb-2 text-sm font-medium">By action</h2>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 font-normal">Action</th>
                            <th class="py-1 text-right font-normal">Calls</th>
                            <th class="py-1 text-right font-normal">Tokens</th>
                            <th class="py-1 text-right font-normal">Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in actions" :key="a.name" class="border-t">
                            <td class="py-1.5">
                                <span class="flex items-center gap-2">
                                    <span
                                        class="size-2.5 rounded-sm"
                                        :class="actionOf(a.name).color"
                                    />
                                    {{ actionOf(a.name).label }}
                                </span>
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ calls(a.calls) }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ tokens(a.tokens) }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ usd(a.cost) }}
                            </td>
                        </tr>
                        <tr v-if="actions.length === 0">
                            <td
                                colspan="4"
                                class="py-3 text-center text-muted-foreground"
                            >
                                No calls to Claude in this period.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section
                class="rounded-lg border bg-card p-4"
                data-test="usage-models"
            >
                <h2 class="mb-2 text-sm font-medium">By model</h2>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 font-normal">Model</th>
                            <th class="py-1 text-right font-normal">Calls</th>
                            <th class="py-1 text-right font-normal">Tokens</th>
                            <th class="py-1 text-right font-normal">Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in models" :key="m.name" class="border-t">
                            <td class="py-1.5 font-mono text-xs">
                                {{ m.name }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ calls(m.calls) }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ tokens(m.tokens) }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ usd(m.cost) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>

        <section class="rounded-lg border bg-card p-4" data-test="usage-boards">
            <h2 class="text-sm font-medium">By job board</h2>
            <p class="mb-2 text-xs text-muted-foreground">
                Checks, re-checks and letters of jobs from each board, and how
                many of those jobs Claude found eligible.
            </p>
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="py-1 font-normal">Board</th>
                        <th class="py-1 text-right font-normal">
                            Jobs checked
                        </th>
                        <th class="py-1 text-right font-normal">Eligible</th>
                        <th class="py-1 text-right font-normal">Cost</th>
                        <th class="py-1 text-right font-normal">
                            Per eligible job
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="b in boards" :key="b.source" class="border-t">
                        <td class="py-1.5">{{ b.name }}</td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ b.jobs }}
                        </td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ b.eligible }}
                        </td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ usd(b.cost) }}
                        </td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{
                                b.eligible > 0 ? usd(b.cost / b.eligible) : '—'
                            }}
                        </td>
                    </tr>
                    <tr v-if="boards.length === 0">
                        <td
                            colspan="5"
                            class="py-3 text-center text-muted-foreground"
                        >
                            No job was checked in this period.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section class="rounded-lg border bg-card p-4" data-test="usage-recent">
            <h2 class="mb-2 text-sm font-medium">Latest calls</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 font-normal">When</th>
                            <th class="py-1 font-normal">What</th>
                            <th class="py-1 font-normal">Model</th>
                            <th class="py-1 text-right font-normal">Tokens</th>
                            <th class="py-1 text-right font-normal">Time</th>
                            <th class="py-1 text-right font-normal">Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="r in recent"
                            :key="r.id"
                            class="border-t align-top"
                        >
                            <td
                                class="py-1.5 whitespace-nowrap text-muted-foreground"
                            >
                                {{ when(r.created_at) }}
                            </td>
                            <td class="py-1.5">
                                <span class="flex items-center gap-2">
                                    <span
                                        class="size-2.5 shrink-0 rounded-sm"
                                        :class="actionOf(r.action).color"
                                    />
                                    {{ actionOf(r.action).label }}
                                    <span
                                        v-if="r.via === 'claude_code'"
                                        class="text-xs text-muted-foreground"
                                        >Claude Code{{
                                            r.shared_by > 1
                                                ? ` · 1 of ${r.shared_by} in a run`
                                                : ''
                                        }}</span
                                    >
                                </span>
                                <Link
                                    v-if="r.job"
                                    :href="showJob(r.job.id)"
                                    :class="jobLink"
                                >
                                    {{ r.job.title ?? 'Job' }}
                                    <template v-if="r.job.company">
                                        · {{ r.job.company }}
                                    </template>
                                </Link>
                                <span
                                    v-if="cutOff(r)"
                                    class="mt-0.5 inline-block rounded bg-warning-soft px-1.5 text-xs text-warning"
                                    data-test="usage-cut-off"
                                    >Stopped early: {{ r.stop_reason }}</span
                                >
                                <span
                                    v-if="r.error"
                                    class="mt-0.5 block text-xs text-danger"
                                    >{{ r.error }}</span
                                >
                            </td>
                            <td class="py-1.5 font-mono text-xs">
                                {{ r.model }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ tokens(r.tokens) }}
                            </td>
                            <td
                                class="py-1.5 text-right whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ seconds(r.duration_ms) }}
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{
                                    r.cost_usd === null ? '—' : usd(r.cost_usd)
                                }}
                            </td>
                        </tr>
                        <tr v-if="recent.length === 0">
                            <td
                                colspan="6"
                                class="py-3 text-center text-muted-foreground"
                            >
                                No calls to Claude in this period.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <p class="text-xs text-muted-foreground">
            Costs are estimates at Anthropic's API prices, read from its price
            page every day (<Link
                :href="editSpend()"
                class="underline underline-offset-2"
                >see or change them in Settings › AI spend</Link
            >); on a Claude subscription, Claude Code runs are paid by the plan
            instead.
            <template v-if="claudeCode">
                Checks you run from your own Claude Code session (the MCP tools)
                are not counted: those tokens never reach this app.
            </template>
        </p>
    </div>
</template>
