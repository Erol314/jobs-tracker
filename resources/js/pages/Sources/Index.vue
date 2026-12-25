<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import { watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import HimalayasKeyWizard from '@/components/HimalayasKeyWizard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { board as boardPage } from '@/routes';
import { edit as editProfile } from '@/routes/job-profile';
import { index, run, update } from '@/routes/sources';

type Board = {
    key: string;
    name: string;
    homepage: string;
    enabled: boolean;
    last_run_at: string | null;
    last_found: number | null;
    last_matched: number | null;
    last_added: number | null;
    last_error: string | null;
    jobs: number;
    kept: number;
    status: 'idle' | 'queued' | 'running';
    progress: { step: string; percent: number } | null;
    worker_missing: boolean;
    api_key: boolean | null;
};

const props = defineProps<{
    boards: Board[];
    manual: { jobs: number; kept: number };
    keywords: string[];
    maxNew: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sources', href: index() }] },
});

const ago = (v: string) => {
    const minutes = Math.round((Date.now() - new Date(v).getTime()) / 60000);
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes} min ago`;
    const hours = Math.round(minutes / 60);
    return hours < 48 ? `${hours} h ago` : `${Math.round(hours / 24)} days ago`;
};
const saved = (s: { jobs: number; kept: number }) =>
    `${s.jobs} jobs saved` +
    (s.jobs > s.kept ? `, ${s.jobs - s.kept} of them auto-skipped` : '');
const toggle = (b: Board) =>
    router.patch(
        update(b.key).url,
        { enabled: !b.enabled },
        { preserveScroll: true },
    );
const fetchNow = (b: Board) =>
    router.post(run(b.key).url, {}, { preserveScroll: true });

const active = (b: Board) => b.status !== 'idle';
const recent = (b: Board) =>
    !!b.last_run_at &&
    Date.now() - new Date(b.last_run_at).getTime() < 60 * 60 * 1000;

// Reload only the boards every 1.5 s while one is fetching; stop when all are idle.
const poll = usePoll(
    1500,
    { only: ['boards'] },
    { autoStart: false, keepAlive: false },
);
watch(
    () => props.boards.some(active),
    (fetching) => (fetching ? poll.start() : poll.stop()),
    { immediate: true },
);

// A board that just finished gets a toast with its result.
watch(
    () => props.boards,
    (now, before) => {
        for (const b of now) {
            const was = before?.find((x) => x.key === b.key);
            if (!was || !active(was) || active(b)) continue;
            if (b.last_error) {
                toast.error(`${b.name}: ${b.last_error}`);
            } else if (b.last_added) {
                toast.success(`${b.name}: ${b.last_added} new jobs`, {
                    action: {
                        label: 'View',
                        onClick: () => router.visit(boardPage()),
                    },
                });
            } else {
                toast(`${b.name}: no new jobs this time`);
            }
        }
    },
);
</script>

<template>
    <Head title="Sources" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4">
        <Heading
            title="Sources"
            description="Where jobs come from. Enabled boards are checked every 6 hours while the app runs (composer dev)."
        />

        <p
            v-if="!keywords.length"
            class="rounded-md border border-amber-500/50 bg-amber-500/10 p-3 text-sm"
        >
            Add <strong>must-have keywords</strong> on your
            <Link :href="editProfile()" class="underline">job profile</Link>
            first. Boards are only searched for postings that mention one of
            them; without keywords nothing is fetched.
        </p>
        <p v-else class="text-sm text-muted-foreground">
            Keeping postings that mention:
            <span class="font-medium text-foreground">{{
                keywords.join(', ')
            }}</span>
            (<Link :href="editProfile()" class="underline">change</Link>). At
            most {{ maxNew }} new jobs per board per run. Remote jobs limited to
            countries you can't work from are not kept; must-not keywords and
            companies known not to hire in your country go to auto-skipped.
        </p>

        <ul class="divide-y rounded-lg border bg-card">
            <li
                v-for="b in boards"
                :key="b.key"
                class="grid gap-2 p-4 sm:grid-cols-[1fr_auto] sm:items-center"
            >
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <a
                            :href="b.homepage"
                            target="_blank"
                            rel="noopener"
                            class="font-medium hover:underline"
                            >{{ b.name }}</a
                        >
                        <Badge v-if="!b.enabled" variant="secondary">off</Badge>
                        <Badge v-else-if="active(b)" variant="secondary"
                            ><Spinner class="size-3" />{{
                                b.status === 'queued' ? 'Queued' : 'Fetching…'
                            }}</Badge
                        >
                        <Badge v-else-if="b.last_error" variant="destructive"
                            >error</Badge
                        >
                        <Link
                            v-else-if="b.last_added && recent(b)"
                            :href="boardPage()"
                            class="inline-flex items-center gap-1 text-sm font-medium text-green-700 hover:underline dark:text-green-400"
                            ><CircleCheck class="size-4" />{{
                                b.last_added
                            }}
                            new · View →</Link
                        >
                    </div>
                    <div v-if="active(b) && b.progress" class="mt-2 grid gap-1">
                        <p class="text-sm">
                            {{ b.progress.step
                            }}<span
                                v-if="b.worker_missing"
                                class="text-amber-600"
                            >
                                — still waiting: is
                                <code class="font-mono">composer dev</code>
                                running?</span
                            >
                        </p>
                        <div
                            class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-primary transition-[width] duration-700"
                                :class="{
                                    'w-1/4 animate-pulse':
                                        b.status === 'queued',
                                }"
                                :style="
                                    b.status === 'running'
                                        ? {
                                              width: `${Math.max(4, b.progress.percent)}%`,
                                          }
                                        : undefined
                                "
                            />
                        </div>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        {{ saved(b) }}
                        <template v-if="b.last_run_at">
                            · last run {{ ago(b.last_run_at) }}
                            <template v-if="!b.last_error"
                                >: {{ b.last_found }} fetched<template
                                    v-if="b.last_matched !== null"
                                >
                                    · {{ b.last_matched }} mention your
                                    keywords</template
                                >
                                · {{ b.last_added }} new</template
                            >
                        </template>
                        <template v-else> · never run</template>
                    </p>
                    <p
                        v-if="b.last_error && !active(b)"
                        class="text-sm text-red-600"
                    >
                        {{ b.last_error }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="!b.enabled || !keywords.length || active(b)"
                        @click="fetchNow(b)"
                        ><Spinner v-if="active(b)" />{{
                            active(b) ? 'Fetching…' : 'Fetch now'
                        }}</Button
                    >
                    <Button size="sm" variant="ghost" @click="toggle(b)">{{
                        b.enabled ? 'Turn off' : 'Turn on'
                    }}</Button>
                </div>
                <HimalayasKeyWizard
                    v-if="b.api_key !== null"
                    :has-key="b.api_key"
                    class="sm:col-span-2"
                />
            </li>
            <li class="p-4">
                <span class="font-medium">Added by hand</span>
                <p class="text-sm text-muted-foreground">
                    {{ saved(manual) }}
                </p>
            </li>
        </ul>

        <p class="text-xs text-muted-foreground">
            Coming next: company career pages on Greenhouse, Lever and Ashby.
        </p>
    </div>
</template>
