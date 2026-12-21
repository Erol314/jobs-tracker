<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
};

defineProps<{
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
            most {{ maxNew }} new jobs per board per run; must-not keywords and
            companies known not to hire in your country go to auto-skipped.
        </p>

        <ul class="divide-y rounded-lg border">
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
                        <Badge v-else-if="b.last_error" variant="destructive"
                            >error</Badge
                        >
                    </div>
                    <p class="text-sm text-muted-foreground">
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
                    <p v-if="b.last_error" class="text-sm text-red-600">
                        {{ b.last_error }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="!b.enabled || !keywords.length"
                        @click="fetchNow(b)"
                        >Fetch now</Button
                    >
                    <Button size="sm" variant="ghost" @click="toggle(b)">{{
                        b.enabled ? 'Turn off' : 'Turn on'
                    }}</Button>
                </div>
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
