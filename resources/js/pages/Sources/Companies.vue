<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, Plus, Search } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ago } from '@/composables/useSources';
import { index as sourcesIndex } from '@/routes/sources';
import { index, store, update } from '@/routes/sources/companies';

type Company = {
    id: number;
    name: string;
    token: string;
    origin: 'default' | 'user' | 'learned';
    enabled: boolean;
    last_fetched_at: string | null;
    gone: boolean;
    board_url: string;
};

const props = defineProps<{
    board: { key: string; name: string; example: string };
    companies: {
        data: Company[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    counts: { total: number; enabled: number; user: number; learned: number };
    q: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sources', href: sourcesIndex() }] },
});

// Search as you type, a moment after the last key.
const search = ref(props.q);
watchDebounced(
    search,
    (q) =>
        router.get(index(props.board.key).url, q ? { q } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }),
    { debounce: 250 },
);

const description = computed(
    () =>
        `${props.counts.enabled} of ${props.counts.total} companies are read, a few hundred each run, ` +
        'the ones you added first, then the learned ones. Switch off companies you never want jobs from.',
);

const form = useForm({ input: '' });
const add = () =>
    form.submit(store(props.board.key), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });

const toggle = (c: Company) =>
    router.patch(
        update({ board: props.board.key, company: c.id }).url,
        { enabled: !c.enabled },
        { preserveScroll: true, preserveState: true },
    );
</script>

<template>
    <Head :title="`${board.name} companies`" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-4">
        <Heading
            :title="`${board.name} companies`"
            :description="description"
        />

        <form class="grid gap-2" @submit.prevent="add">
            <Label for="company_input">Add a company</Label>
            <div class="flex gap-2">
                <Input
                    id="company_input"
                    v-model="form.input"
                    :placeholder="`Its board address, such as ${board.example}`"
                    autocomplete="off"
                />
                <Button :disabled="form.processing || !form.input"
                    ><Plus />Check and add</Button
                >
            </div>
            <p class="text-xs text-muted-foreground">
                The app asks {{ board.name }} whether the board exists before
                adding it. Companies you add are read first.
            </p>
            <InputError :message="form.errors.input" />
        </form>

        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                v-model="search"
                class="pl-9"
                type="search"
                placeholder="Search companies"
                aria-label="Search companies"
            />
        </div>

        <ul class="divide-y rounded-xl border" data-test="companies">
            <li
                v-for="c in companies.data"
                :key="c.id"
                class="flex items-center gap-3 px-4 py-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        <span
                            :class="{
                                'text-muted-foreground': !c.enabled || c.gone,
                            }"
                            >{{ c.name }}</span
                        >
                        <Badge v-if="c.origin === 'user'" variant="secondary"
                            >Added by you</Badge
                        >
                        <Badge
                            v-if="c.origin === 'learned'"
                            variant="secondary"
                            title="Found from a job on another source"
                            >Learned</Badge
                        >
                        <Badge v-if="c.gone" variant="outline"
                            >Board gone</Badge
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{
                            c.last_fetched_at
                                ? `read ${ago(c.last_fetched_at)}`
                                : 'not read yet'
                        }}
                        ·
                        <a
                            :href="c.board_url"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1 underline-offset-2 hover:underline"
                            >{{ c.token }}<ExternalLink class="size-3"
                        /></a>
                    </p>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="c.enabled"
                    :aria-label="`${c.name}: ${c.enabled ? 'read' : 'not read'}`"
                    :class="[
                        'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border transition-colors',
                        'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        c.enabled
                            ? 'border-primary bg-primary'
                            : 'border-border bg-muted',
                    ]"
                    @click="toggle(c)"
                >
                    <span
                        class="inline-block size-5 rounded-full shadow transition-transform"
                        :class="
                            c.enabled
                                ? 'translate-x-5 bg-primary-foreground'
                                : 'translate-x-0.5 bg-foreground/70'
                        "
                    />
                </button>
            </li>
            <li
                v-if="!companies.data.length"
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No company matches “{{ q }}”.
            </li>
        </ul>

        <nav
            v-if="companies.last_page > 1"
            class="flex items-center justify-between text-sm"
            aria-label="Pages"
        >
            <Button
                as-child
                variant="outline"
                size="sm"
                :disabled="!companies.prev_page_url"
            >
                <Link
                    v-if="companies.prev_page_url"
                    :href="companies.prev_page_url"
                    preserve-scroll
                    >← Previous</Link
                >
                <span v-else>← Previous</span>
            </Button>
            <span class="text-muted-foreground"
                >Page {{ companies.current_page }} of
                {{ companies.last_page }} ·
                {{ companies.total }} companies</span
            >
            <Button
                as-child
                variant="outline"
                size="sm"
                :disabled="!companies.next_page_url"
            >
                <Link
                    v-if="companies.next_page_url"
                    :href="companies.next_page_url"
                    preserve-scroll
                    >Next →</Link
                >
                <span v-else>Next →</span>
            </Button>
        </nav>
    </div>
</template>
