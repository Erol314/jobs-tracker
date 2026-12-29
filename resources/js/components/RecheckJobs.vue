<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { RefreshCw } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { plural } from '@/lib/plural';
import { recheck as recheckBoard } from '@/routes/board';

export type RecheckSummary = {
    /** Jobs whose verdict was not made with the current CV and profile. */
    outdated: number;
    total: number;
    model: string;
    /** Checks left today under the daily limit; null when there is none. */
    left_today: number | null;
    paused: boolean;
};

/** "Check all jobs again", after the CV changed. Says how many checks that is before it spends anything. */
const props = defineProps<{ recheck: RecheckSummary }>();

const open = ref(false);
const starting = ref(false);
const scope = ref<'outdated' | 'all'>('outdated');
const jobs = (n: number) => plural(n, 'job');

const ask = () => {
    scope.value = props.recheck.outdated ? 'outdated' : 'all';
    open.value = true;
};
const count = computed(
    () => props.recheck[scope.value === 'all' ? 'total' : 'outdated'],
);
const tomorrow = computed(() =>
    props.recheck.left_today === null
        ? 0
        : Math.max(0, count.value - props.recheck.left_today),
);
const start = () =>
    router.post(
        recheckBoard().url,
        { scope: scope.value },
        {
            preserveScroll: true,
            onStart: () => (starting.value = true),
            onSuccess: () => (open.value = false),
            onFinish: () => (starting.value = false),
        },
    );
</script>

<template>
    <Button
        v-if="recheck.total"
        type="button"
        size="sm"
        :variant="recheck.outdated ? 'default' : 'outline'"
        :title="
            recheck.outdated
                ? `${jobs(recheck.outdated)} not checked with your current CV and profile yet`
                : 'Ask Claude to judge the jobs in the Inbox and To apply again'
        "
        data-test="recheck-jobs"
        @click="ask"
        ><RefreshCw />{{
            recheck.outdated
                ? `Re-check ${jobs(recheck.outdated)}`
                : 'Re-check jobs'
        }}</Button
    >

    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Check the jobs again?</DialogTitle>
                <DialogDescription
                    >Claude reads each job against your current CV and profile.
                    Each one is a check of its own and uses your Claude
                    tokens.</DialogDescription
                >
            </DialogHeader>
            <fieldset class="grid gap-2 text-sm">
                <legend class="sr-only">Which jobs</legend>
                <label
                    class="flex items-start gap-3 rounded-md border bg-card p-3 has-[:checked]:border-primary"
                    :class="recheck.outdated ? 'cursor-pointer' : 'opacity-60'"
                >
                    <input
                        v-model="scope"
                        type="radio"
                        name="recheck-scope"
                        value="outdated"
                        class="mt-0.5"
                        :disabled="!recheck.outdated"
                    />
                    <span>
                        <span class="font-medium"
                            >Only the outdated ones ({{
                                recheck.outdated
                            }})</span
                        >
                        <span class="block text-muted-foreground"
                            >Not checked since your CV or profile last
                            changed.</span
                        >
                    </span>
                </label>
                <label
                    :class="[
                        'flex cursor-pointer items-start gap-3 rounded-md border bg-card p-3',
                        'has-[:checked]:border-primary',
                    ]"
                >
                    <input
                        v-model="scope"
                        type="radio"
                        name="recheck-scope"
                        value="all"
                        class="mt-0.5"
                    />
                    <span>
                        <span class="font-medium"
                            >All of them ({{ recheck.total }})</span
                        >
                        <span class="block text-muted-foreground"
                            >Every job in the Inbox and To apply. Later stages
                            keep their verdict.</span
                        >
                    </span>
                </label>
            </fieldset>
            <p class="text-sm text-muted-foreground">
                Model: {{ recheck.model }}.
                <template v-if="tomorrow"
                    >Your daily limit leaves room for
                    {{ recheck.left_today || 'no more' }} today;
                    {{
                        recheck.left_today
                            ? `the other ${tomorrow} follow`
                            : 'they follow'
                    }}
                    tomorrow.</template
                >
                The old verdicts stay visible until the new ones are in.
            </p>
            <p v-if="recheck.paused" class="text-sm text-warning">
                AI use is paused. Resume it first, with the button at the top of
                the page.
            </p>
            <DialogFooter>
                <Button type="button" variant="outline" @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="button"
                    :disabled="starting || recheck.paused || !count"
                    data-test="recheck-start"
                    @click="start"
                    >Check {{ jobs(count) }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
