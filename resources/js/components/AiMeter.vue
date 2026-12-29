<script setup lang="ts">
import { Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { Pause, Play } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { usd } from '@/lib/usd';
import { usage } from '@/routes';
import { update } from '@/routes/ai-use';

/** What Claude cost today and this month, and the switch that stops all of it. */
const page = usePage();
const ai = computed(() => page.props.ai);
const paused = computed(() => ai.value?.paused === true);

// Work in the background spends tokens while the page stands still.
usePoll(30_000, { only: ['ai'] }, { keepAlive: false });

const saving = ref(false);
const toggle = () =>
    router.put(
        update().url,
        { paused: !paused.value },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
        },
    );

const HEADINGS = {
    owner: 'AI use is paused',
    day_budget: "Paused: today's budget is spent",
    month_budget: "Paused: this month's budget is spent",
} as const;
const heading = computed(() =>
    paused.value ? HEADINGS[ai.value?.reason ?? 'owner'] : 'Claude spend',
);

// One row per period; a bar only when the owner set a budget for it.
const rows = computed(() => {
    const a = ai.value;
    if (!a) {
        return [];
    }
    return [
        { label: 'Today', spent: a.today, budget: a.budget_day },
        { label: 'This month', spent: a.month, budget: a.budget_month },
    ].map((r) => ({
        ...r,
        share: r.budget ? Math.min(1, r.spent / r.budget) : null,
    }));
});

const hint = computed(() =>
    paused.value
        ? 'AI use is paused: nothing spends Claude tokens. Resume to start the work that waits.'
        : 'Stop job checks, replies, letters and CV reading from spending Claude tokens',
);
</script>

<template>
    <SidebarGroup v-if="ai" class="py-0" data-test="ai-meter">
        <section
            class="rounded-md border p-3 text-xs group-data-[collapsible=icon]:hidden"
            :class="paused ? 'border-warning/50 bg-warning-soft' : 'bg-sidebar'"
            aria-label="Claude spend"
        >
            <p class="flex items-baseline justify-between gap-2">
                <span class="font-medium text-sidebar-foreground">
                    {{ heading }}
                </span>
                <Link
                    :href="usage()"
                    class="text-muted-foreground underline-offset-2 hover:text-sidebar-foreground hover:underline"
                    data-test="ai-meter-details"
                    >Details</Link
                >
            </p>
            <dl class="mt-2 grid gap-y-1.5 text-muted-foreground">
                <div v-for="r in rows" :key="r.label">
                    <div class="flex items-baseline justify-between gap-2">
                        <dt>{{ r.label }}</dt>
                        <dd
                            class="font-medium text-sidebar-foreground tabular-nums"
                        >
                            {{ usd(r.spent)
                            }}<span
                                v-if="r.budget"
                                class="font-normal text-muted-foreground"
                            >
                                / {{ usd(r.budget) }}</span
                            >
                        </dd>
                    </div>
                    <div
                        v-if="r.share !== null"
                        class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                        role="meter"
                        :aria-label="`${r.label}: share of the budget spent`"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-valuenow="Math.round(r.share * 100)"
                        data-test="ai-budget-bar"
                    >
                        <div
                            class="h-full rounded-full"
                            :class="
                                r.share >= 0.8 ? 'bg-warning' : 'bg-primary'
                            "
                            :style="{ width: `${r.share * 100}%` }"
                        />
                    </div>
                </div>
            </dl>
            <Button
                type="button"
                size="sm"
                variant="outline"
                class="mt-3 w-full"
                :class="
                    paused
                        ? 'border-warning! bg-warning! text-warning-foreground! hover:bg-warning/90!'
                        : ''
                "
                :disabled="saving"
                :title="hint"
                data-test="ai-use"
                @click="toggle"
            >
                <template v-if="paused"><Play />Resume AI</template>
                <template v-else><Pause />Pause AI</template>
            </Button>
        </section>

        <SidebarMenu class="hidden group-data-[collapsible=icon]:flex">
            <SidebarMenuItem>
                <SidebarMenuButton
                    :tooltip="`${paused ? 'Resume AI' : 'Pause AI'} · today ${usd(ai.today)}`"
                    :class="paused ? 'text-warning' : ''"
                    :disabled="saving"
                    @click="toggle"
                >
                    <Play v-if="paused" />
                    <Pause v-else />
                    <span>{{ paused ? 'Resume AI' : 'Pause AI' }}</span>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
