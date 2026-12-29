<script setup lang="ts">
import { Plus, TriangleAlert, X } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { splitTyped } from '@/lib/splitTyped';

export type KeywordOption = {
    keyword: string;
    note: string | null;
    group: string;
    /** Shown with a warning: adding it is allowed but probably a mistake. */
    warn?: boolean;
};

type Item = KeywordOption & { free?: boolean };

const props = defineProps<{
    id?: string;
    options?: KeywordOption[];
    placeholder?: string;
    /** Only the options can be picked (country codes): typing searches their notes too, chips show the note. */
    closed?: boolean;
}>();

// The form keeps keywords as one comma-separated string; this edits it as chips.
const model = defineModel<string>({ required: true });

const chips = computed(() =>
    model.value
        .split(',')
        .map((k) => k.trim())
        .filter(Boolean),
);
const chosen = computed(() => new Set(chips.value.map((k) => k.toLowerCase())));
const byKeyword = computed(
    () =>
        new Map((props.options ?? []).map((o) => [o.keyword.toLowerCase(), o])),
);

const query = ref('');
const open = ref(false);
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);
const listId = useId();

const items = computed<Item[]>(() => {
    const q = query.value.trim().toLowerCase();
    // A keyword matches when it, or one of its words, starts with what was typed: "li" finds Livewire and Linux,
    // not "Application security".
    const starts = (text: string) =>
        text.startsWith(q) ||
        text.split(/[\s./-]+/).some((w) => w.startsWith(q));
    const matches = (o: KeywordOption) =>
        starts(o.keyword.toLowerCase()) ||
        (!!props.closed && starts((o.note ?? '').toLowerCase()));
    const options = (props.options ?? []).filter(
        (o) =>
            !chosen.value.has(o.keyword.toLowerCase()) &&
            (q === '' || matches(o)),
    );
    const exact =
        chosen.value.has(q) ||
        options.some((o) => o.keyword.toLowerCase() === q);

    // The typed text itself comes last, so Enter picks the best suggestion; alone, it is the only choice.
    return q !== '' && !exact && !props.closed
        ? [
              ...options,
              {
                  keyword: query.value.trim(),
                  note: null,
                  group: '',
                  free: true,
              },
          ]
        : options;
});

// One model update for all: the model only changes once the parent re-renders, so adding one at a time would
// start each from the same old chips and keep only the last.
const add = (...keywords: string[]) => {
    let list = keywords.map((k) => k.trim().replace(/,/g, ' '));
    if (props.closed) {
        list = list
            .map((k) => byKeyword.value.get(k.toLowerCase())?.keyword ?? '')
            .filter(Boolean);
        // No known code: keep what was typed, so it can be corrected.
        if (!list.length) return;
    }
    const next = [...chips.value];
    for (const k of list) {
        if (k && !next.some((c) => c.toLowerCase() === k.toLowerCase())) {
            next.push(k);
        }
    }
    if (next.length > chips.value.length) {
        model.value = next.join(', ');
    }
    query.value = '';
    active.value = 0;
};
const remove = (index: number) => {
    model.value = chips.value.filter((_, i) => i !== index).join(', ');
};

const onInput = () => {
    open.value = true;
    active.value = 0;
    // Typing or pasting a comma finishes the keywords before it.
    // add() clears the input, so the rest is put back after the finished keywords are added.
    if (query.value.includes(',')) {
        const { done, rest } = splitTyped(query.value);
        add(...done);
        query.value = rest;
    }
};

const onKeydown = (e: KeyboardEvent) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        open.value = true;
        const n = items.value.length;
        if (n) {
            active.value =
                (active.value + (e.key === 'ArrowDown' ? 1 : n - 1)) % n;
        }
    } else if (e.key === 'Enter') {
        // Enter picks a keyword; it never submits the profile form.
        e.preventDefault();
        const item = open.value ? items.value[active.value] : undefined;
        add(item ? item.keyword : query.value);
    } else if (e.key === 'Escape') {
        open.value = false;
    } else if (
        e.key === 'Backspace' &&
        query.value === '' &&
        chips.value.length
    ) {
        remove(chips.value.length - 1);
    }
};

const groupStarts = (i: number) => {
    const item = items.value[i];
    const prev = items.value[i - 1];

    return !!item && !item.free && (!prev || prev.group !== item.group);
};
</script>

<template>
    <div class="relative">
        <div
            class="flex min-h-9 w-full flex-wrap items-center gap-1.5 rounded-md border border-input bg-card px-2 py-1.5 shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 dark:bg-input/30"
            @click="input?.focus()"
        >
            <span
                v-for="(chip, i) in chips"
                :key="chip.toLowerCase()"
                class="inline-flex items-center gap-1 rounded-full bg-muted py-0.5 pr-1 pl-2.5 text-sm"
            >
                {{ chip }}
                <span
                    v-if="closed && byKeyword.get(chip.toLowerCase())?.note"
                    class="text-muted-foreground"
                    >{{ byKeyword.get(chip.toLowerCase())?.note }}</span
                >
                <button
                    type="button"
                    :class="[
                        'relative rounded-full p-0.5 text-muted-foreground after:absolute after:-inset-1',
                        'hover:bg-background hover:text-foreground',
                    ]"
                    :aria-label="`Remove ${chip}`"
                    @click.stop="remove(i)"
                >
                    <X class="size-3" />
                </button>
            </span>
            <input
                :id="id"
                ref="input"
                v-model="query"
                role="combobox"
                autocomplete="off"
                :aria-expanded="open && items.length > 0"
                :aria-controls="listId"
                aria-autocomplete="list"
                :aria-activedescendant="
                    open && items.length ? `${listId}-${active}` : undefined
                "
                :placeholder="chips.length ? '' : placeholder"
                class="h-6 min-w-24 flex-1 bg-transparent text-base outline-none placeholder:text-muted-foreground md:text-sm"
                @input="onInput"
                @keydown="onKeydown"
                @focus="open = true"
                @blur="open = false"
            />
        </div>

        <ul
            v-if="open && items.length"
            :id="listId"
            role="listbox"
            class="absolute z-50 mt-1 max-h-72 w-full overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md"
        >
            <template
                v-for="(item, i) in items"
                :key="(item.free ? 'free:' : 'opt:') + item.keyword"
            >
                <li
                    v-if="groupStarts(i)"
                    role="presentation"
                    class="flex items-center gap-1 px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                >
                    <TriangleAlert v-if="item.warn" class="size-3" />
                    {{ item.group }}
                </li>
                <li
                    :id="`${listId}-${i}`"
                    role="option"
                    :aria-selected="i === active"
                    class="flex cursor-pointer items-baseline gap-2 rounded-sm px-2 py-1.5 text-sm"
                    :class="
                        i === active ? 'bg-accent text-accent-foreground' : ''
                    "
                    @mousedown.prevent="add(item.keyword)"
                    @mousemove="active = i"
                >
                    <Plus class="size-3.5 shrink-0 self-center" />
                    <span
                        :class="
                            item.warn ? 'text-muted-foreground' : 'font-medium'
                        "
                    >
                        <template v-if="item.free"
                            >Add “{{ item.keyword }}”</template
                        >
                        <template v-else>{{ item.keyword }}</template>
                    </span>
                    <span
                        v-if="item.note"
                        class="ml-auto truncate text-xs text-muted-foreground"
                        >{{ item.note }}</span
                    >
                </li>
            </template>
        </ul>
    </div>
</template>
