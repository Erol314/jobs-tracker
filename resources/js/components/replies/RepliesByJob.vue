<script setup lang="ts">
import { BellRing, Inbox, Mail, MailQuestion } from '@lucide/vue';
import { computed } from 'vue';
import CategoryBadge from '@/components/replies/CategoryBadge.vue';
import CompanyAvatar from '@/components/replies/CompanyAvatar.vue';
import JobLink from '@/components/replies/JobLink.vue';
import OpenInMail from '@/components/replies/OpenInMail.vue';
import SuggestionBar from '@/components/replies/SuggestionBar.vue';
import type { RepliesProps, ReplyRow } from '@/composables/useReplies';
import { dateShort, look, stageLabel } from '@/composables/useReplies';

const props = defineProps<RepliesProps>();

// The story of each application: its replies as a timeline under the job, jobs needing an answer first.
const groups = computed(() => {
    const byJob = new Map<
        number,
        { job: NonNullable<ReplyRow['job']>; rows: ReplyRow[] }
    >();
    const rows = [
        ...props.pending,
        ...props.recent.map((r) => ({ ...r, suggested_stage: null })),
    ];
    for (const r of rows) {
        if (!r.job) continue;
        const g = byJob.get(r.job.id) ?? { job: r.job, rows: [] };
        g.rows.push(r);
        byJob.set(r.job.id, g);
    }
    return [...byJob.values()]
        .map((g) => ({
            ...g,
            rows: g.rows.sort((a, b) =>
                b.received_at.localeCompare(a.received_at),
            ),
        }))
        .sort((a, b) => {
            const pa = a.rows.some((r) => r.suggested_stage) ? 1 : 0;
            const pb = b.rows.some((r) => r.suggested_stage) ? 1 : 0;
            return (
                pb - pa ||
                b.rows[0]!.received_at.localeCompare(a.rows[0]!.received_at)
            );
        });
});

const stats = computed(() => [
    { label: 'To review', value: props.pending.length, icon: BellRing },
    { label: 'Not read yet', value: props.waiting.length, icon: Inbox },
    {
        label: 'Applications with replies',
        value: groups.value.length,
        icon: Mail,
    },
    { label: 'Not matched', value: props.unmatched.length, icon: MailQuestion },
]);
</script>

<template>
    <div class="grid grid-cols-1 gap-6">
        <dl
            class="grid grid-cols-2 gap-px overflow-hidden rounded-2xl bg-primary/20 shadow-sm md:grid-cols-4"
            data-test="replies-stats"
        >
            <div
                v-for="(s, i) in stats"
                :key="s.label"
                class="flex items-center gap-3 p-4"
                :class="
                    i === 0 && s.value
                        ? 'bg-primary text-primary-foreground'
                        : 'bg-primary/5'
                "
            >
                <component :is="s.icon" class="size-5 shrink-0" />
                <div class="min-w-0">
                    <dd class="text-2xl leading-none font-bold tabular-nums">
                        {{ s.value }}
                    </dd>
                    <dt class="mt-1 text-xs">{{ s.label }}</dt>
                </div>
            </div>
        </dl>

        <p
            v-if="!groups.length"
            class="rounded-2xl border border-dashed p-4 text-sm text-muted-foreground"
        >
            No replies to your applications in the last 30 days.
        </p>

        <article
            v-for="g in groups"
            :key="g.job.id"
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
            :class="{
                'border-primary/40 ring-1 ring-primary/15': g.rows.some(
                    (r) => r.suggested_stage,
                ),
            }"
            data-test="reply-group"
        >
            <header
                class="flex items-center gap-3 border-b bg-muted/40 px-4 py-3"
            >
                <CompanyAvatar :name="g.job.company ?? '?'" />
                <div class="grid min-w-0 flex-1 grid-cols-1">
                    <span class="font-semibold">{{ g.job.company }}</span>
                    <JobLink :job="g.job" class="text-sm" />
                </div>
                <span
                    class="rounded-full border bg-background px-2.5 py-0.5 text-xs font-medium"
                    title="The job's stage now"
                    >{{ stageLabel(g.job.stage) }}</span
                >
            </header>
            <ol class="relative grid grid-cols-1 gap-4 p-4 pl-10">
                <span
                    class="absolute top-6 bottom-6 left-[1.4rem] w-px bg-border"
                    aria-hidden="true"
                />
                <li
                    v-for="r in g.rows"
                    :key="r.id"
                    class="relative grid grid-cols-1 gap-2"
                    data-test="reply"
                >
                    <span
                        class="absolute top-1.5 -left-[1.4rem] size-3 rounded-full ring-4 ring-card"
                        :class="look(r).dot"
                        aria-hidden="true"
                    />
                    <div class="flex flex-wrap items-center gap-2">
                        <CategoryBadge :reply="r" />
                        <span class="text-sm text-muted-foreground"
                            >{{ r.from }} · {{ dateShort(r.received_at) }}</span
                        >
                        <OpenInMail :reply="r" compact class="ml-auto" />
                    </div>
                    <p class="text-sm wrap-anywhere">
                        {{ r.summary ?? r.subject }}
                    </p>
                    <SuggestionBar :reply="r" />
                </li>
            </ol>
        </article>

        <section v-if="unmatched.length" class="grid grid-cols-1 gap-2">
            <h2
                class="flex items-center gap-2 text-sm font-semibold text-muted-foreground"
            >
                <MailQuestion class="size-4" /> Not about any application
            </h2>
            <ul class="divide-y rounded-2xl border bg-card text-sm">
                <li
                    v-for="r in unmatched"
                    :key="r.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5"
                    data-test="reply"
                >
                    <CompanyAvatar :name="r.from" size="size-7 text-[10px]" />
                    <span class="min-w-0 font-medium wrap-anywhere">{{
                        r.from
                    }}</span>
                    <span
                        class="min-w-0 flex-1 basis-48 truncate text-muted-foreground"
                        :title="r.summary ?? r.subject ?? undefined"
                        >{{ r.summary ?? r.subject }}</span
                    >
                    <span v-if="r.error" class="text-destructive">{{
                        r.error
                    }}</span>
                    <span class="text-xs text-muted-foreground">{{
                        dateShort(r.received_at)
                    }}</span>
                    <OpenInMail :reply="r" compact />
                </li>
            </ul>
        </section>
    </div>
</template>
