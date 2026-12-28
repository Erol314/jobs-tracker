<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    ExternalLink,
    Plus,
    RefreshCw,
} from '@lucide/vue';
import HimalayasKeyWizard from '@/components/HimalayasKeyWizard.vue';
import CompanyCount from '@/components/sources/CompanyCount.vue';
import BoardLogo from '@/components/sources/BoardLogo.vue';
import BoardProgress from '@/components/sources/BoardProgress.vue';
import BoardSwitch from '@/components/sources/BoardSwitch.vue';
import KeywordStrip from '@/components/sources/KeywordStrip.vue';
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

const host = (url: string) => new URL(url).host.replace(/^www\./, '');
</script>

<template>
    <div class="grid gap-6">
        <KeywordStrip :keywords="keywords" :max-new="maxNew" />

        <div class="grid gap-4 md:grid-cols-2">
            <article
                v-for="b in boards"
                :key="b.key"
                :data-test="`board-${b.key}`"
                :class="[
                    'flex flex-col gap-4 rounded-2xl border bg-card p-5',
                    'shadow-sm transition-shadow hover:shadow-md',
                    {
                        'opacity-70': !b.enabled,
                        'border-danger/50': health(b) === 'error',
                        'border-primary/50 ring-1 ring-primary/20':
                            health(b) === 'fresh',
                    },
                ]"
            >
                <header class="flex items-start gap-3">
                    <BoardLogo
                        :board-key="b.key"
                        :name="b.name"
                        size="size-12"
                    />
                    <div class="min-w-0 flex-1">
                        <h3 class="text-lg leading-tight font-semibold">
                            {{ b.name }}
                        </h3>
                        <a
                            :href="b.homepage"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1 text-sm"
                            :class="linkClass"
                            >{{ host(b.homepage)
                            }}<ExternalLink class="size-3.5"
                        /></a>
                    </div>
                    <BoardSwitch :board="b" show-label />
                </header>

                <BoardProgress v-if="active(b)" :board="b" />
                <dl v-else class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-muted/60 p-2">
                        <dt class="text-xs text-muted-foreground">Fetched</dt>
                        <dd class="text-xl font-semibold tabular-nums">
                            {{ b.last_found ?? '–' }}
                        </dd>
                        <dd
                            v-if="b.last_pages"
                            class="text-xs text-muted-foreground"
                        >
                            from {{ pages(b.last_pages) }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 p-2">
                        <dt class="text-xs text-muted-foreground">
                            Match keywords
                        </dt>
                        <dd class="text-xl font-semibold tabular-nums">
                            {{ b.last_matched ?? '–' }}
                        </dd>
                    </div>
                    <div
                        class="rounded-xl p-2"
                        :class="
                            b.last_added
                                ? 'bg-primary/15 text-primary'
                                : 'bg-muted/60'
                        "
                    >
                        <dt
                            class="text-xs"
                            :class="b.last_added ? '' : 'text-muted-foreground'"
                        >
                            New
                        </dt>
                        <dd class="text-xl font-semibold tabular-nums">
                            {{ b.last_added ?? '–' }}
                        </dd>
                    </div>
                </dl>

                <p
                    v-if="b.last_error && !active(b)"
                    :class="[
                        'flex items-start gap-2 rounded-lg p-2 text-sm',
                        'bg-danger-soft text-danger',
                    ]"
                >
                    <CircleAlert class="mt-0.5 size-4 shrink-0" />{{
                        b.last_error
                    }}
                </p>

                <p class="text-sm text-muted-foreground">
                    {{ saved(b) }} ·
                    {{
                        b.last_run_at
                            ? `last run ${ago(b.last_run_at)}`
                            : 'never run'
                    }}
                </p>

                <div class="mt-auto flex flex-wrap items-center gap-2">
                    <Button
                        :disabled="!b.enabled || !keywords.length || active(b)"
                        @click="fetchNow(b)"
                    >
                        <Spinner v-if="active(b)" /><RefreshCw v-else />{{
                            active(b) ? 'Fetching…' : 'Fetch now'
                        }}
                    </Button>
                    <Link
                        v-if="health(b) === 'fresh'"
                        :href="boardPage()"
                        class="inline-flex items-center gap-1 text-sm"
                        :class="linkClass"
                        ><CircleCheck class="size-4" />See the
                        {{ b.last_added }} new jobs →</Link
                    >
                </div>

                <CompanyCount
                    v-if="b.companies"
                    :board="b.key"
                    :companies="b.companies"
                />
                <HimalayasKeyWizard
                    v-if="b.api_key !== null"
                    :has-key="b.api_key"
                    class="border-t pt-4"
                />
            </article>

            <article
                class="flex flex-col gap-4 rounded-2xl border border-dashed bg-card/60 p-5"
            >
                <header class="flex items-start gap-3">
                    <BoardLogo
                        board-key="manual"
                        name="Added by hand"
                        size="size-12"
                    />
                    <div>
                        <h3 class="text-lg leading-tight font-semibold">
                            Added by hand
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            {{ saved(manual) }}
                        </p>
                    </div>
                </header>
                <p class="text-sm text-muted-foreground">
                    Found a job somewhere else? Paste its link or text and
                    Claude checks it at once.
                </p>
                <div class="mt-auto">
                    <Button as-child variant="outline"
                        ><Link :href="createJob()"
                            ><Plus />Add a job</Link
                        ></Button
                    >
                </div>
            </article>
        </div>

        <p class="text-xs text-muted-foreground">
            Coming next: company career pages on Lever.
        </p>
    </div>
</template>
