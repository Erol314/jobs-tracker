<script setup lang="ts">
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectSeparator,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type ClaudeModel = {
    id: string;
    name: string;
    line: string | null;
    deprecated: boolean;
    retires_at: string | null;
    price: [number, number] | null;
};

const props = defineProps<{
    id: string;
    models: ClaudeModel[];
    live: boolean;
}>();
const model = defineModel<string>({ required: true });

const CUSTOM = '__custom__';
const LINES: Record<string, string> = {
    haiku: 'Haiku · fast and cheap',
    sonnet: 'Sonnet · balanced',
    opus: 'Opus · careful',
    fable: 'Fable · most capable, dearest',
    mythos: 'Mythos',
};

// Models headed for retirement are closed to new users: list one only while it is the one chosen.
const shown = computed(() =>
    props.models.filter((m) => !m.deprecated || m.id === model.value),
);
const groups = computed(() => {
    const byLine = new Map<string, ClaudeModel[]>();
    for (const m of shown.value) {
        const line = m.line ?? 'other';
        byLine.set(line, [...(byLine.get(line) ?? []), m]);
    }

    return [...byLine].map(([line, models]) => ({
        label: LINES[line] ?? 'Other',
        models,
    }));
});
const chosen = computed(() => shown.value.find((m) => m.id === model.value));

// An id the list does not have (typed by hand, or one Anthropic dropped) opens the text field.
const custom = ref(!chosen.value);
const choice = computed({
    get: () => (custom.value ? CUSTOM : model.value),
    set: (value: string) => {
        custom.value = value === CUSTOM;
        if (!custom.value) {
            model.value = value;
        }
    },
});

const successor = computed(() =>
    chosen.value?.deprecated
        ? shown.value.find(
              (m) => m.line === chosen.value!.line && !m.deprecated,
          )
        : undefined,
);

const usd = (n: number) => `$${Number.isInteger(n) ? n : n.toFixed(2)}`;
const price = (p: [number, number]) =>
    `${usd(p[0])} / ${usd(p[1])} per M tokens`;
</script>

<template>
    <div class="grid min-w-0 gap-2">
        <Select v-model="choice">
            <SelectTrigger :id="id" class="w-full min-w-0">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectGroup v-for="g in groups" :key="g.label">
                    <SelectLabel>{{ g.label }}</SelectLabel>
                    <SelectItem v-for="m in g.models" :key="m.id" :value="m.id">
                        {{ m.name }}
                        <span v-if="m.deprecated" class="text-xs text-warning"
                            >retiring</span
                        >
                        <span
                            v-else-if="m.price"
                            class="text-xs text-muted-foreground"
                            >{{ price(m.price) }}</span
                        >
                    </SelectItem>
                </SelectGroup>
                <SelectSeparator />
                <SelectItem :value="CUSTOM">Other model ID…</SelectItem>
            </SelectContent>
        </Select>
        <Input
            v-if="custom"
            v-model="model"
            class="font-mono"
            placeholder="claude-…"
            aria-label="Model ID"
        />
        <p v-if="chosen?.deprecated" class="text-xs text-warning">
            Anthropic is retiring {{ chosen.name
            }}<template v-if="chosen.retires_at">
                on {{ chosen.retires_at }}</template
            >; requests to it will then fail.
            <button
                v-if="successor"
                type="button"
                class="underline"
                @click="model = successor.id"
            >
                Switch to {{ successor.name }}
            </button>
        </p>
        <p
            v-else-if="custom && live && model"
            class="text-xs text-muted-foreground"
        >
            Not in Anthropic's list for your API key. It works only if Anthropic
            still serves it.
        </p>
    </div>
</template>
