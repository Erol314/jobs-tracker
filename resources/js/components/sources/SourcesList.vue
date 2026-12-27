<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CircleCheck,
    Download,
    ExternalLink,
    Plus,
    RefreshCw,
    Search,
    Sparkles,
} from '@lucide/vue';
import HimalayasKeyWizard from '@/components/HimalayasKeyWizard.vue';
import CompanyCount from '@/components/sources/CompanyCount.vue';
import BoardLogo from '@/components/sources/BoardLogo.vue';
import BoardProgress from '@/components/sources/BoardProgress.vue';
import BoardSwitch from '@/components/sources/BoardSwitch.vue';
import KeywordStrip from '@/components/sources/KeywordStrip.vue';
import { Badge } from '@/components/ui/badge';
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
    saved,
} from '@/composables/useSources';
import { board as boardPage } from '@/routes';
import { create as createJob } from '@/routes/jobs';

defineProps<SourcesProps>();

// The stripe on each row's left edge: its state at a glance.
const stripe: Record<ReturnType<typeof health>, string> = {
    off: 'before:bg-muted-foreground/30',
    busy: 'before:bg-primary before:animate-pulse',
    error: 'before:bg-red-500',
    fresh: 'before:bg-emerald-500',
    never: 'before:bg-amber-400',
    ok: 'before:bg-primary/60',
};
</script>

<template>
    <div class="grid gap-6">
        <KeywordStrip :keywords="keywords" :max-new="maxNew" />

        <ul class="grid gap-3">
            <li
                v-for="b in boards"
                :key="b.key"
                :class="[
                    'relative grid gap-3 overflow-hidden rounded-xl border bg-card p-4 pl-6 shadow-sm',
                    'before:absolute before:inset-y-0 before:left-0 before:w-1.5',
                    'sm:grid-cols-[auto_1fr_auto] sm:items-center',
                    stripe[health(b)],
                    { 'bg-card/60': !b.enabled },
                ]"
            >
                <BoardLogo :board-key="b.key" :name="b.name" size="size-12" />

                <div class="grid min-w-0 gap-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            :href="b.homepage"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1 text-base"
                            :class="linkClass"
                            >{{ b.name }}<ExternalLink class="size-3.5"
                        /></a>
                        <Badge v-if="!b.enabled" variant="secondary">off</Badge>
                        <Badge
                            v-else-if="health(b) === 'error'"
                            variant="destructive"
                            >error</Badge
                        >
                        <Badge
                            v-else-if="health(b) === 'never'"
                            class="border-amber-300 bg-amber-100 text-amber-900"
                            >never run</Badge
                        >
                        <Link
                            v-else-if="health(b) === 'fresh'"
                            :href="boardPage()"
                            :class="[
                                'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-sm font-medium',
                                'bg-emerald-100 text-emerald-800 hover:bg-emerald-200',
                                'dark:bg-emerald-950 dark:text-emerald-300',
                            ]"
                            ><CircleCheck class="size-4" />{{
                                b.last_added
                            }}
                            new · View →</Link
                        >
                    </div>

                    <BoardProgress v-if="active(b)" :board="b" />
                    <template v-else>
                        <div
                            v-if="b.last_run_at && !b.last_error"
                            class="flex flex-wrap gap-1.5 text-xs"
                        >
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5"
                                ><Download class="size-3" />{{
                                    b.last_found
                                }}
                                fetched<template v-if="b.last_pages">
                                    from {{ pages(b.last_pages) }}</template
                                ></span
                            >
                            <span
                                v-if="b.last_matched !== null"
                                class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5"
                                ><Search class="size-3" />{{
                                    b.last_matched
                                }}
                                match your keywords</span
                            >
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5"
                                :class="
                                    b.last_added
                                        ? 'bg-primary/15 font-medium text-primary'
                                        : 'bg-muted'
                                "
                                ><Sparkles class="size-3" />{{
                                    b.last_added
                                }}
                                new</span
                            >
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ saved(b) }}
                            <template v-if="b.last_run_at">
                                · last run {{ ago(b.last_run_at) }}</template
                            >
                        </p>
                        <p v-if="b.last_error" class="text-sm text-red-600">
                            {{ b.last_error }}
                        </p>
                    </template>
                </div>

                <div class="flex items-center gap-4">
                    <Button
                        :disabled="!b.enabled || !keywords.length || active(b)"
                        @click="fetchNow(b)"
                    >
                        <Spinner v-if="active(b)" /><RefreshCw v-else />{{
                            active(b) ? 'Fetching…' : 'Fetch now'
                        }}
                    </Button>
                    <BoardSwitch :board="b" show-label />
                </div>

                <CompanyCount
                    v-if="b.companies"
                    :board="b.key"
                    :companies="b.companies"
                    class="sm:col-span-3"
                />
                <HimalayasKeyWizard
                    v-if="b.api_key !== null"
                    :has-key="b.api_key"
                    class="sm:col-span-3"
                />
            </li>

            <li
                :class="[
                    'relative grid gap-3 overflow-hidden rounded-xl border border-dashed bg-card/60 p-4 pl-6',
                    'sm:grid-cols-[auto_1fr_auto] sm:items-center',
                ]"
            >
                <BoardLogo
                    board-key="manual"
                    name="Added by hand"
                    size="size-12"
                />
                <div>
                    <p class="text-base font-medium">Added by hand</p>
                    <p class="text-sm text-muted-foreground">
                        {{ saved(manual) }}
                    </p>
                </div>
                <Button as-child variant="outline"
                    ><Link :href="createJob()"><Plus />Add a job</Link></Button
                >
            </li>
        </ul>

        <p class="text-xs text-muted-foreground">
            Coming next: company career pages on Lever.
        </p>
    </div>
</template>
