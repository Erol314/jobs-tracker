<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usage } from '@/routes';
import {
    checkPrices,
    edit,
    update,
    updatePrices,
} from '@/routes/ai-spend-settings';

type Parts = {
    input: number;
    output: number;
    cache_write: number;
    cache_read: number;
};

const props = defineProps<{
    budgets: { day: number | null; month: number | null };
    prices: {
        model: string;
        name: string;
        anthropic: Parts | null;
        own: Parts | null;
        changed_at: string | null;
        used: boolean;
    }[];
    pricesCheckedAt: string | null;
    pricesError: string | null;
    pricesPage: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'AI spend', href: edit() }] },
});

const form = useForm({
    budget_day: props.budgets.day?.toString() ?? '',
    budget_month: props.budgets.month?.toString() ?? '',
});

const DESCRIPTION =
    "When Claude's spend reaches a budget, AI use pauses: new work waits and nothing spends tokens. " +
    'A daily pause lifts itself the next day; a monthly one waits for you. Leave a field empty for no limit.';

const save = () => form.put(update().url, { preserveScroll: true });

const PRICES_TEXT =
    "USD per million tokens. The app reads Anthropic's prices from its price page every day. Fill a row " +
    'to count with your own instead, for a model Anthropic does not list; empty it to go back.';

const PARTS = [
    { key: 'input', label: 'Input' },
    { key: 'output', label: 'Output' },
    { key: 'cache_write', label: 'Cache write' },
    { key: 'cache_read', label: 'Cache read' },
] as const;

const checkedAt = computed(() =>
    props.pricesCheckedAt
        ? new Date(props.pricesCheckedAt).toLocaleString()
        : null,
);

// An empty row counts with Anthropic's price, shown as the placeholder.
const prices = useForm({
    prices: props.prices.map((p) => ({
        ...p,
        input: p.own?.input.toString() ?? '',
        output: p.own?.output.toString() ?? '',
        cache_write: p.own?.cache_write.toString() ?? '',
        cache_read: p.own?.cache_read.toString() ?? '',
    })),
});
const savePrices = () =>
    prices
        .transform((d) => ({
            prices: d.prices.map(
                ({ model, input, output, cache_write, cache_read }) => ({
                    model,
                    input,
                    output,
                    cache_write,
                    cache_read,
                }),
            ),
        }))
        .put(updatePrices().url, { preserveScroll: true });
const priceError = (i: number) =>
    PARTS.map(
        (part) =>
            (prices.errors as Record<string, string | undefined>)[
                `prices.${i}.${part.key}`
            ],
    ).find(Boolean);

// Rows with inputs: those with an own price or none from Anthropic, and those the owner opened.
const editing = reactive(
    new Set(
        props.prices.filter((p) => p.own || !p.anthropic).map((p) => p.model),
    ),
);
const useAnthropic = (row: (typeof prices.prices)[number]) => {
    for (const part of PARTS) {
        row[part.key] = '';
    }
    editing.delete(row.model);
};
const LINK =
    'block text-xs whitespace-nowrap text-muted-foreground underline underline-offset-2 hover:text-foreground';
const showAll = ref(false);
const hidden = computed(() => props.prices.filter((p) => !p.used).length);

const checking = ref(false);
const checkNow = () =>
    router.post(
        checkPrices().url,
        {},
        {
            preserveScroll: true,
            onStart: () => (checking.value = true),
            onFinish: () => (checking.value = false),
        },
    );
</script>

<template>
    <Head title="AI spend settings" />

    <div class="flex flex-col space-y-6">
        <Heading variant="small" title="Budgets" :description="DESCRIPTION" />

        <form class="space-y-6" data-test="ai-budgets" @submit.prevent="save">
            <div class="grid gap-2">
                <Label for="budget_day">Daily budget (USD)</Label>
                <Input
                    id="budget_day"
                    v-model="form.budget_day"
                    type="number"
                    min="0.01"
                    step="0.01"
                    placeholder="No limit"
                />
                <InputError :message="form.errors.budget_day" />
            </div>
            <div class="grid gap-2">
                <Label for="budget_month">Monthly budget (USD)</Label>
                <Input
                    id="budget_month"
                    v-model="form.budget_month"
                    type="number"
                    min="0.01"
                    step="0.01"
                    placeholder="No limit"
                />
                <InputError :message="form.errors.budget_month" />
            </div>
            <p class="text-sm text-muted-foreground">
                Costs are estimates at the API's prices, checked before each
                call: calls already under way finish, so a budget can be passed
                by a little. Where the money goes:
                <Link :href="usage()" class="underline underline-offset-2"
                    >Usage</Link
                >.
            </p>
            <Button :disabled="form.processing">Save</Button>
        </form>

        <Heading variant="small" title="Prices" :description="PRICES_TEXT" />
        <div
            class="-mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-muted-foreground"
            data-test="prices-checked"
        >
            <span v-if="checkedAt"
                >Read from
                <a
                    :href="pricesPage"
                    target="_blank"
                    rel="noopener"
                    class="underline underline-offset-2"
                    >Anthropic's price page</a
                >
                on {{ checkedAt }}.</span
            >
            <span v-else>Anthropic's prices have not been read yet.</span>
            <Button
                type="button"
                size="sm"
                variant="outline"
                :disabled="checking"
                data-test="check-prices"
                @click="checkNow"
                >Check prices now</Button
            >
        </div>
        <p
            v-if="pricesError"
            class="rounded-md border border-warning/50 bg-warning-soft px-3 py-2 text-sm"
            data-test="prices-error"
        >
            The last price check failed, so the prices stay as they were:
            {{ pricesError }}
        </p>
        <form
            class="space-y-4"
            data-test="ai-prices"
            @submit.prevent="savePrices"
        >
            <div class="overflow-x-auto rounded-md border">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Model</th>
                            <th
                                v-for="part in PARTS"
                                :key="part.key"
                                class="px-2 py-2 text-right font-medium"
                            >
                                {{ part.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="(row, i) in prices.prices"
                            :key="row.model"
                        >
                            <tr
                                v-if="row.used || showAll"
                                class="border-b last:border-0"
                                :data-test="`price-${row.model}`"
                            >
                                <td class="px-2 py-2">
                                    <span
                                        class="font-medium whitespace-nowrap"
                                        >{{ row.name }}</span
                                    >
                                    <span
                                        v-if="row.own"
                                        class="block text-xs text-muted-foreground"
                                        >yours</span
                                    >
                                    <span
                                        v-else-if="!row.anthropic"
                                        class="block text-xs text-warning"
                                        >no price</span
                                    >
                                    <span
                                        v-if="row.changed_at"
                                        class="block text-xs text-muted-foreground"
                                        >changed {{ row.changed_at }}</span
                                    >
                                    <InputError :message="priceError(i)" />
                                    <button
                                        v-if="!editing.has(row.model)"
                                        type="button"
                                        :class="LINK"
                                        @click="editing.add(row.model)"
                                    >
                                        Use my own
                                    </button>
                                    <button
                                        v-else-if="row.anthropic"
                                        type="button"
                                        :class="LINK"
                                        @click="useAnthropic(row)"
                                    >
                                        Use Anthropic's
                                    </button>
                                </td>
                                <td
                                    v-for="part in PARTS"
                                    :key="part.key"
                                    class="px-2 py-2 text-right tabular-nums"
                                >
                                    <Input
                                        v-if="editing.has(row.model)"
                                        v-model="row[part.key]"
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="ml-auto h-8 w-18 px-2"
                                        :aria-label="`${row.name}: your ${part.label} price`"
                                        :placeholder="
                                            row.anthropic?.[
                                                part.key
                                            ]?.toString() ?? ''
                                        "
                                    />
                                    <template v-else>{{
                                        row.anthropic
                                            ? `$${row.anthropic[part.key]}`
                                            : '—'
                                    }}</template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <Button v-if="prices.isDirty" :disabled="prices.processing"
                    >Save prices</Button
                >
                <Button
                    v-if="hidden > 0"
                    type="button"
                    variant="ghost"
                    size="sm"
                    data-test="show-all-prices"
                    @click="showAll = !showAll"
                    >{{
                        showAll
                            ? 'Show only the models you use'
                            : `Show ${hidden} more models`
                    }}</Button
                >
            </div>
        </form>
    </div>
</template>
