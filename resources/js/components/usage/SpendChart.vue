<script setup lang="ts">
import { computed, ref } from 'vue';
import { AI_ACTIONS, daysBetween } from '@/lib/aiActions';
import { usd } from '@/lib/usd';

/** Spend per day, one stacked bar a day, a segment per action. The tables under it hold the same figures. */
const props = defineProps<{
    days: { date: string; action: string; cost: number }[];
    from: string;
    to: string;
}>();

const columns = computed(() => {
    const byDay = new Map<string, Map<string, number>>();
    for (const d of props.days) {
        const day = byDay.get(d.date) ?? new Map<string, number>();
        day.set(d.action, (day.get(d.action) ?? 0) + d.cost);
        byDay.set(d.date, day);
    }

    return daysBetween(props.from, props.to).map((date) => {
        const costs = byDay.get(date) ?? new Map<string, number>();
        // Top to bottom in the bar: the fixed action order, reversed, so slot 1 sits on the baseline.
        const parts = [...AI_ACTIONS]
            .reverse()
            .map((a) => ({ ...a, cost: costs.get(a.key) ?? 0 }))
            .filter((p) => p.cost > 0);

        return {
            date,
            parts,
            total: parts.reduce((sum, p) => sum + p.cost, 0),
        };
    });
});

/** The top of the scale: the largest day, rounded up to a figure that reads well. */
const top = computed(() => {
    const max = Math.max(0, ...columns.value.map((c) => c.total));
    if (max === 0) {
        return 1;
    }
    const step = 10 ** Math.floor(Math.log10(max));

    return Math.ceil(max / (step / 2)) * (step / 2);
});

const legend = computed(() =>
    AI_ACTIONS.filter((a) => props.days.some((d) => d.action === a.key)),
);

const dayLabel = (date: string, withWeekday = false) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        ...(withWeekday ? { weekday: 'short' } : {}),
        timeZone: 'UTC',
    });

const ticks = computed(() => {
    const n = columns.value.length;

    return new Set([0, Math.floor((n - 1) / 2), n - 1]);
});

const hovered = ref<number | null>(null);

const summary = computed(
    () =>
        `Spend per day from ${dayLabel(props.from)} to ${dayLabel(props.to)}; ` +
        'the tables below list the same figures.',
);

const tooltipClass = [
    'absolute bottom-full z-10 mb-2 w-44 rounded-md border p-2 text-xs shadow-md',
    'bg-popover text-popover-foreground',
];
</script>

<template>
    <figure class="flex flex-col gap-3" data-test="spend-chart">
        <ul
            v-if="legend.length > 1"
            class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <li
                v-for="a in legend"
                :key="a.key"
                class="flex items-center gap-1.5"
            >
                <span class="size-2.5 rounded-sm" :class="a.color" />
                {{ a.label }}
            </li>
        </ul>

        <div
            class="grid grid-cols-[auto_1fr] gap-x-2"
            role="img"
            :aria-label="summary"
        >
            <div
                class="flex h-40 flex-col justify-between text-right text-[11px] text-muted-foreground tabular-nums"
                aria-hidden="true"
            >
                <span class="-translate-y-1/2">{{ usd(top) }}</span>
                <span>{{ usd(top / 2) }}</span>
                <span class="translate-y-1/2">$0</span>
            </div>

            <div class="relative h-40">
                <div
                    class="pointer-events-none absolute inset-0 flex flex-col justify-between"
                    aria-hidden="true"
                >
                    <div class="border-t border-border/60" />
                    <div class="border-t border-border/60" />
                    <div class="border-t border-border" />
                </div>

                <div class="relative flex h-full items-end gap-0.5">
                    <div
                        v-for="(c, i) in columns"
                        :key="c.date"
                        class="relative flex h-full min-w-0 flex-1 flex-col justify-end"
                        tabindex="0"
                        :aria-label="`${dayLabel(c.date, true)}: ${usd(c.total)}`"
                        @mouseenter="hovered = i"
                        @mouseleave="hovered = null"
                        @focus="hovered = i"
                        @blur="hovered = null"
                    >
                        <div
                            class="flex flex-col gap-0.5"
                            :style="{ height: `${(c.total / top) * 100}%` }"
                        >
                            <div
                                v-for="(p, j) in c.parts"
                                :key="p.key"
                                :class="[
                                    p.color,
                                    j === 0 ? 'rounded-t-[4px]' : '',
                                    hovered !== null && hovered !== i
                                        ? 'opacity-50'
                                        : '',
                                ]"
                                class="min-h-px transition-opacity"
                                :style="{
                                    flexGrow: p.cost / c.total,
                                    flexBasis: 0,
                                }"
                            />
                        </div>

                        <div
                            v-if="hovered === i"
                            :class="[
                                tooltipClass,
                                i > columns.length / 2 ? 'right-0' : 'left-0',
                            ]"
                            role="tooltip"
                        >
                            <p class="font-medium">
                                {{ dayLabel(c.date, true) }} ·
                                {{ usd(c.total) }}
                            </p>
                            <p
                                v-if="c.parts.length === 0"
                                class="text-muted-foreground"
                            >
                                Nothing spent
                            </p>
                            <ul v-else class="mt-1 flex flex-col gap-0.5">
                                <li
                                    v-for="p in [...c.parts].reverse()"
                                    :key="p.key"
                                    class="flex items-center gap-1.5"
                                >
                                    <span
                                        class="size-2 rounded-sm"
                                        :class="p.color"
                                    />
                                    <span class="flex-1 text-muted-foreground">
                                        {{ p.label }}
                                    </span>
                                    <span class="tabular-nums">
                                        {{ usd(p.cost) }}
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <div />
            <div
                class="mt-1 flex text-[11px] text-muted-foreground"
                aria-hidden="true"
            >
                <span
                    v-for="(c, i) in columns"
                    :key="c.date"
                    class="min-w-0 flex-1 text-center whitespace-nowrap"
                >
                    {{ ticks.has(i) ? dayLabel(c.date) : '' }}
                </span>
            </div>
        </div>
    </figure>
</template>
