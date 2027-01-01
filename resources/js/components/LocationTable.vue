<script setup lang="ts">
// The profile's "where × how" table (App\Location\LocationRules): for each zone a job can be in, the work modes the
// owner takes a job in there. Hybrid and on-site can't be ticked where the owner can't get to an office.
import { computed } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';

export type LocationRows = Record<string, string[]>;

const rows = defineModel<LocationRows>({ required: true });
const props = defineProps<{
    homeCity: string;
    radiusKm: number | string;
    country: string | null;
    relocation: string;
    regions: string;
}>();

const modes = [
    { id: 'remote', name: 'Remote' },
    { id: 'hybrid', name: 'Hybrid' },
    { id: 'onsite', name: 'On-site' },
];
const filled = (list: string) => list.trim() !== '';

const zones = computed(() => [
    {
        id: 'near',
        name: props.homeCity
            ? `Within ${props.radiusKm} km of ${props.homeCity}`
            : 'Within your commute',
        where: props.homeCity
            ? `within ${props.radiusKm} km of ${props.homeCity}`
            : 'within your commute',
        hint: props.homeCity ? 'Your commute' : 'Set your home city below',
        office: true,
    },
    {
        id: 'country',
        name: `Elsewhere in ${props.country ?? 'your country'}`,
        where: `elsewhere in ${props.country ?? 'your country'}`,
        hint: 'Too far to commute',
        office: true,
    },
    {
        id: 'relocate',
        name: 'Countries you would move to',
        where: 'in countries you would move to',
        hint: filled(props.relocation)
            ? props.relocation
            : 'None yet: add them above to tick hybrid or on-site',
        office: filled(props.relocation),
    },
    {
        id: 'region',
        name: 'Target regions',
        where: 'in your target regions',
        hint: filled(props.regions)
            ? `${props.regions}: a company or job based there`
            : 'None yet: add them below',
        office: false,
    },
    {
        id: 'world',
        name: 'Anywhere else',
        where: 'anywhere else',
        hint: 'Remote jobs limited to other countries',
        office: false,
    },
]);

const ticked = (zone: string, mode: string) =>
    (rows.value[zone] ?? []).includes(mode);
const toggle = (zone: string, mode: string, on: boolean | 'indeterminate') => {
    const rest = (rows.value[zone] ?? []).filter((m) => m !== mode);
    rows.value = {
        ...rows.value,
        [zone]: on === true ? [...rest, mode] : rest,
    };
};

const join = (items: string[]) =>
    items.length <= 1
        ? (items[0] ?? '')
        : `${items.slice(0, -1).join(', ')} or ${items[items.length - 1]}`;
// Mirrors LocationRules::describe(), which gives Claude the same sentences.
const summary = computed(() =>
    zones.value.map((z) => {
        const names = modes
            .filter(
                (m) => (m.id === 'remote' || z.office) && ticked(z.id, m.id),
            )
            .map((m) => m.name.toLowerCase());
        return names.length
            ? `${join(names).replace(/^./, (c) => c.toUpperCase())} jobs ${z.where}.`
            : `No jobs ${z.where}.`;
    }),
);
</script>

<template>
    <div class="grid gap-3" data-test="location-table">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-muted-foreground">
                        <th class="py-1 pr-2 font-normal">Job is…</th>
                        <th
                            v-for="m in modes"
                            :key="m.id"
                            class="w-20 px-2 py-1 text-center font-normal"
                        >
                            {{ m.name }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="z in zones" :key="z.id" class="border-t">
                        <td class="py-2 pr-2">
                            <div>{{ z.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ z.hint }}
                            </div>
                        </td>
                        <td
                            v-for="m in modes"
                            :key="m.id"
                            class="px-2 py-2 text-center"
                        >
                            <Checkbox
                                v-if="m.id === 'remote' || z.office"
                                :model-value="ticked(z.id, m.id)"
                                :aria-label="`${m.name} jobs ${z.where}`"
                                @update:model-value="toggle(z.id, m.id, $event)"
                            />
                            <span
                                v-else
                                class="text-muted-foreground"
                                :title="`No ${m.name.toLowerCase()} work ${z.where}: you can't get to the office`"
                                >–</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div
            class="rounded-md bg-muted/50 p-3 text-xs"
            data-test="location-summary"
        >
            <p class="mb-1 font-medium">In plain words</p>
            <p v-for="line in summary" :key="line">{{ line }}</p>
            <p class="mt-1 text-muted-foreground">
                Other jobs are skipped, with the reason on the job.
            </p>
        </div>
    </div>
</template>
