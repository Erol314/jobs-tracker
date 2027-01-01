<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowRight, ExternalLink, Pencil, Plus, RefreshCw } from '@lucide/vue';
import { computed } from 'vue';
import HimalayasKeyWizard from '@/components/HimalayasKeyWizard.vue';
import CompanyCount from '@/components/sources/CompanyCount.vue';
import BoardLogo from '@/components/sources/BoardLogo.vue';
import BoardProgress from '@/components/sources/BoardProgress.vue';
import BoardSwitch from '@/components/sources/BoardSwitch.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { SourcesProps } from '@/composables/useSources';
import {
    active,
    ago,
    fetchNow,
    health,
    linkClass,
    pages,
} from '@/composables/useSources';
import { board as boardPage } from '@/routes';
import { edit as editProfile } from '@/routes/job-profile';
import { create as createJob } from '@/routes/jobs';
import { runAll } from '@/routes/sources';

const props = defineProps<SourcesProps>();

const on = computed(() => props.boards.filter((b) => b.enabled));
const saved = computed(
    () => props.boards.reduce((n, b) => n + b.jobs, 0) + props.manual.jobs,
);
const kept = computed(
    () => props.boards.reduce((n, b) => n + b.kept, 0) + props.manual.kept,
);
const lastNew = computed(() =>
    props.boards.reduce((n, b) => n + (b.last_added ?? 0), 0),
);
const anyActive = computed(() => props.boards.some(active));
// One request: Inertia cancels a visit when the next one starts, so one per board would lose all but the last.
const fetchAll = () => router.post(runAll().url, {}, { preserveScroll: true });

const dot: Record<ReturnType<typeof health>, [string, string]> = {
    off: ['bg-muted-foreground/40', 'Off'],
    busy: ['bg-primary animate-pulse', 'Fetching'],
    error: ['bg-danger', 'Error'],
    fresh: ['bg-success', 'New jobs'],
    never: ['bg-warning', 'Never run'],
    ok: ['bg-primary/60', 'Up to date'],
};
</script>

<template>
    <div class="grid grid-cols-1 gap-6">
        <section
            data-slot="sources-summary"
            :class="[
                'grid gap-5 rounded-2xl p-6 shadow-md',
                'bg-gradient-to-br from-primary to-primary/75 text-primary-foreground',
            ]"
        >
            <div class="flex flex-wrap items-end justify-between gap-4">
                <dl class="flex flex-wrap gap-8">
                    <div>
                        <dt class="text-sm opacity-80">Boards on</dt>
                        <dd class="text-3xl font-semibold tabular-nums">
                            {{ on.length
                            }}<span class="text-lg opacity-70"
                                >/{{ boards.length }}</span
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm opacity-80">Jobs saved</dt>
                        <dd class="text-3xl font-semibold tabular-nums">
                            {{ saved }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm opacity-80">Kept, not skipped</dt>
                        <dd class="text-3xl font-semibold tabular-nums">
                            {{ kept }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm opacity-80">New, last runs</dt>
                        <dd class="text-3xl font-semibold tabular-nums">
                            {{ lastNew }}
                        </dd>
                    </div>
                </dl>
                <Button
                    variant="secondary"
                    size="lg"
                    :disabled="!keywords.length || anyActive || !on.length"
                    title="Skips boards fetched since the last scheduled run. Their own Fetch now still works."
                    data-test="fetch-all"
                    @click="fetchAll"
                >
                    <Spinner v-if="anyActive" /><RefreshCw v-else />{{
                        anyActive ? 'Fetching…' : 'Fetch all now'
                    }}
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-sm">
                <template v-if="keywords.length">
                    <span class="opacity-80"
                        >Keeping postings that mention</span
                    >
                    <span
                        v-for="k in keywords"
                        :key="k"
                        class="rounded-full border border-primary-foreground/50 px-2.5 py-0.5 font-medium"
                        >{{ k }}</span
                    >
                </template>
                <span v-else class="font-medium"
                    >No must-have keywords yet: nothing will be fetched.</span
                >
                <Link
                    :href="editProfile()"
                    :class="[
                        'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 font-medium',
                        'border border-primary-foreground/40 hover:bg-primary-foreground/15',
                    ]"
                    ><Pencil class="size-3.5" />{{
                        keywords.length ? 'Edit' : 'Add keywords'
                    }}</Link
                >
            </div>
        </section>

        <p class="-mt-2 text-xs text-muted-foreground">
            At most {{ maxNew }} new jobs per board per run. Remote jobs limited
            to countries you can't work from are not kept; must-not keywords and
            companies known not to hire in your country go to auto-skipped.
        </p>

        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div
                :class="[
                    'hidden grid-cols-[1fr_7rem_7rem_7rem_auto] gap-4 border-b bg-muted/40 px-4 py-2 sm:grid',
                    'text-xs font-medium text-muted-foreground uppercase',
                ]"
            >
                <span>Board</span><span class="text-right">Fetched</span
                ><span class="text-right">Match</span
                ><span class="text-right">New</span><span class="w-40" />
            </div>
            <div
                v-for="b in boards"
                :key="b.key"
                class="grid gap-3 border-b px-4 py-3 last:border-b-0"
                :class="{ 'bg-muted/30': !b.enabled }"
            >
                <div
                    class="grid items-center gap-4 sm:grid-cols-[1fr_7rem_7rem_7rem_auto]"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <BoardLogo :board-key="b.key" :name="b.name" />
                        <div class="min-w-0">
                            <a
                                :href="b.homepage"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1"
                                :class="linkClass"
                                >{{ b.name }}<ExternalLink class="size-3.5"
                            /></a>
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <span
                                    class="inline-block size-2 rounded-full"
                                    :class="dot[health(b)][0]"
                                />{{ dot[health(b)][1]
                                }}<template v-if="b.last_run_at">
                                    · {{ ago(b.last_run_at) }}</template
                                >
                                · {{ b.jobs }} saved
                            </p>
                        </div>
                    </div>
                    <span class="text-right tabular-nums"
                        >{{ b.last_found ?? '–'
                        }}<span
                            v-if="b.last_pages"
                            class="block text-xs text-muted-foreground"
                            >from {{ pages(b.last_pages) }}</span
                        ></span
                    >
                    <span class="text-right tabular-nums">{{
                        b.last_matched ?? '–'
                    }}</span>
                    <span class="text-right tabular-nums">
                        <Link
                            v-if="health(b) === 'fresh'"
                            :href="boardPage()"
                            :class="[
                                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold',
                                'bg-success-soft text-success hover:bg-success-soft/70',
                            ]"
                            >{{ b.last_added }}<ArrowRight class="size-3.5"
                        /></Link>
                        <template v-else>{{ b.last_added ?? '–' }}</template>
                    </span>
                    <div class="flex w-40 items-center justify-end gap-3">
                        <Button
                            size="icon"
                            variant="outline"
                            :title="`Fetch ${b.name} now`"
                            :aria-label="`Fetch ${b.name} now`"
                            :disabled="
                                !b.enabled || !keywords.length || active(b)
                            "
                            @click="fetchNow(b)"
                        >
                            <Spinner v-if="active(b)" /><RefreshCw
                                v-else
                                class="text-primary"
                            />
                        </Button>
                        <BoardSwitch :board="b" show-label />
                    </div>
                </div>
                <BoardProgress v-if="active(b)" :board="b" />
                <p
                    v-if="b.last_error && !active(b)"
                    class="text-sm text-danger"
                >
                    {{ b.last_error }}
                </p>
                <CompanyCount
                    v-if="b.companies"
                    :board="b.key"
                    :companies="b.companies"
                />
                <HimalayasKeyWizard
                    v-if="b.api_key !== null"
                    :has-key="b.api_key"
                />
            </div>
            <div class="flex items-center gap-3 bg-muted/20 px-4 py-3">
                <BoardLogo board-key="manual" name="Added by hand" />
                <div class="flex-1">
                    <p class="font-medium">Added by hand</p>
                    <p class="text-xs text-muted-foreground">
                        {{ manual.jobs }} saved
                    </p>
                </div>
                <Link
                    :href="createJob()"
                    class="inline-flex items-center gap-1 text-sm"
                    :class="linkClass"
                    ><Plus class="size-4" />Add a job</Link
                >
            </div>
        </div>
    </div>
</template>
