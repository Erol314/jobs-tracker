<script setup lang="ts">
import { Check, ChevronDown, Search, X } from '@lucide/vue';
import { refDebounced, useEventListener } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    clauseValue,
    hasClause,
    setClause,
    suggest,
    toggleClause,
    valueCounts,
} from '@/lib/boardSearch';
import type { SearchCard, Suggestion } from '@/lib/boardSearch';
import { cn } from '@/lib/utils';

/** What the board is searched for. */
const model = defineModel<string>({ required: true });
const props = defineProps<{ cards: SearchCard[] }>();

/** Redrawing more cards than this for every letter would hold up the typing. */
const MANY = 200;
/** What is in the field. A very full board follows it once the typing pauses, any other at once. */
const query = ref(model.value);
const settled = refDebounced(query, () =>
    props.cards.length > MANY ? 200 : 0,
);
watch(settled, (text) => (model.value = text), { flush: 'sync' });

const input = ref<HTMLInputElement | null>(null);
const focused = ref(false);
const dismissed = ref(false); // Esc closed the suggestions; typing opens them again
const active = ref(-1);

const suggestions = computed<Suggestion[]>(() =>
    focused.value && !dismissed.value ? suggest(query.value, props.cards) : [],
);
watch(query, () => {
    dismissed.value = false;
    active.value = -1;
});

const apply = (s: Suggestion) => {
    query.value = s.insert;
    active.value = -1;
    input.value?.focus();
};

const onKeydown = (e: KeyboardEvent) => {
    const n = suggestions.value.length;
    const picked = suggestions.value[active.value];
    if (e.key === 'ArrowDown' && n) {
        active.value = (active.value + 1) % n;
    } else if (e.key === 'ArrowUp' && n) {
        active.value = (active.value - 1 + n) % n;
    } else if ((e.key === 'Enter' || e.key === 'Tab') && picked) {
        apply(picked);
    } else if (e.key === 'Escape') {
        if (n) {
            dismissed.value = true;
        } else {
            query.value = '';
            input.value?.blur();
        }
    } else {
        return;
    }
    e.preventDefault();
};

// "/" anywhere on the page jumps to the search box, as on GitHub.
useEventListener('keydown', (e: KeyboardEvent) => {
    const t = e.target as HTMLElement;
    if (
        e.key !== '/' ||
        e.ctrlKey ||
        e.metaKey ||
        e.altKey ||
        t.closest('input, textarea, select, [contenteditable="true"]')
    ) {
        return;
    }
    e.preventDefault();
    input.value?.focus();
});

const label = (v: string) => v.replaceAll('_', ' ');
const options = (get: (c: SearchCard) => string | null | undefined) =>
    valueCounts(props.cards, get).map(([v]) => v);

type Chip = {
    key: string;
    title: string;
    values: string[];
    show?: (v: string) => string;
};
const chips = computed<Chip[]>(() => [
    { key: 'source', title: 'Source', values: options((c) => c.source) },
    {
        key: 'elig',
        title: 'Eligibility',
        values: ['eligible', 'likely', 'unclear', 'not_eligible'],
        show: label,
    },
    {
        key: 'fit',
        title: 'Fit',
        values: ['>=50', '>=60', '>=70', '>=80'],
        show: (v) => v.replace('>=', '≥ '),
    },
    {
        key: 'remote',
        title: 'Remote',
        values: options((c) => c.remote_policy_type),
        show: label,
    },
]);
const toggles = [
    { key: 'has', value: 'reply', title: 'Has reply' },
    { key: 'is', value: 'priority', title: 'Priority' },
];
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="relative max-w-2xl">
            <Search
                class="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground"
            />
            <input
                ref="input"
                v-model="query"
                type="search"
                data-test="board-search"
                placeholder="Search company, title, place… or try fit:>70 source:himalayas"
                autocomplete="off"
                spellcheck="false"
                role="combobox"
                aria-label="Search the board"
                :aria-expanded="suggestions.length > 0"
                :class="[
                    'h-9 w-full rounded-md border border-input bg-card pr-16 pl-8 text-sm shadow-xs outline-none',
                    'placeholder:text-muted-foreground [&::-webkit-search-cancel-button]:hidden',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                ]"
                @keydown="onKeydown"
                @focus="focused = true"
                @blur="focused = false"
            />
            <button
                v-if="query"
                type="button"
                class="absolute top-2 right-2 rounded-sm p-0.5 text-muted-foreground hover:text-foreground"
                aria-label="Clear search"
                @click="query = ''"
            >
                <X class="size-4" />
            </button>
            <kbd
                v-else
                class="pointer-events-none absolute top-2 right-2 rounded border px-1.5 text-xs text-muted-foreground"
                >/</kbd
            >
            <ul
                v-if="suggestions.length"
                role="listbox"
                :class="[
                    'absolute top-full z-20 mt-1 w-full overflow-hidden',
                    'rounded-md border bg-popover py-1 text-sm shadow-md',
                ]"
            >
                <li
                    v-for="(s, i) in suggestions"
                    :key="s.label"
                    role="option"
                    :aria-selected="i === active"
                    :class="
                        cn(
                            'flex cursor-pointer items-baseline gap-2 px-3 py-1.5',
                            i === active && 'bg-accent text-accent-foreground',
                        )
                    "
                    @mousedown.prevent="apply(s)"
                    @mousemove="active = i"
                >
                    <span class="font-mono">{{ s.label }}</span>
                    <span v-if="s.hint" class="text-muted-foreground">{{
                        s.hint
                    }}</span>
                    <span
                        v-if="s.count"
                        class="ml-auto text-xs text-muted-foreground"
                        >{{ s.count }}</span
                    >
                </li>
            </ul>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <DropdownMenu v-for="chip in chips" :key="chip.key">
                <DropdownMenuTrigger as-child>
                    <Button
                        size="sm"
                        :variant="
                            clauseValue(query, chip.key)
                                ? 'secondary'
                                : 'outline'
                        "
                        class="h-7 px-2.5 text-xs"
                        :data-test="`chip-${chip.key}`"
                    >
                        {{ chip.title
                        }}<template v-if="clauseValue(query, chip.key)"
                            >:
                            {{
                                (chip.show ?? label)(
                                    clauseValue(query, chip.key)!,
                                )
                            }}</template
                        >
                        <ChevronDown class="size-3.5" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuItem
                        @select="query = setClause(query, chip.key, null)"
                        >Any</DropdownMenuItem
                    >
                    <DropdownMenuItem
                        v-for="v in chip.values"
                        :key="v"
                        @select="query = setClause(query, chip.key, v)"
                    >
                        {{ (chip.show ?? label)(v) }}
                        <Check
                            v-if="clauseValue(query, chip.key) === v"
                            class="ml-auto size-4"
                        />
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <Button
                v-for="t in toggles"
                :key="t.value"
                size="sm"
                :variant="
                    hasClause(query, t.key, t.value) ? 'secondary' : 'outline'
                "
                class="h-7 px-2.5 text-xs"
                :aria-pressed="hasClause(query, t.key, t.value)"
                @click="query = toggleClause(query, t.key, t.value)"
            >
                <Check
                    v-if="hasClause(query, t.key, t.value)"
                    class="size-3.5"
                />{{ t.title }}
            </Button>
            <slot />
        </div>
    </div>
</template>
