<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { unblock } from '@/routes/companies';

export type BlockedCompany = {
    id: number;
    name: string;
    block_note: string | null;
    blocked_at: string;
};

const props = defineProps<{ companies: BlockedCompany[] }>();

// A search box only pays off once the chips no longer fit in a glance.
const SEARCH_FROM = 15;

const open = ref(false);
const query = ref('');

const shown = computed(() => {
    const q = query.value.trim().toLowerCase();

    return q
        ? props.companies.filter((c) => c.name.toLowerCase().includes(q))
        : props.companies;
});

const unblockIt = (id: number) =>
    router.visit(unblock(id), { preserveScroll: true });
</script>

<template>
    <section class="grid content-start gap-2" data-test="blocked-companies">
        <Collapsible v-if="companies.length" v-model:open="open">
            <CollapsibleTrigger
                class="flex items-center gap-2 text-left text-sm font-medium hover:underline"
            >
                Blocked companies ({{ companies.length }})
                <span class="font-normal text-muted-foreground">{{
                    open ? 'hide' : 'show'
                }}</span>
            </CollapsibleTrigger>
            <p class="mt-2 text-sm text-muted-foreground">
                Their jobs are never stored or checked. Block a company from one
                of its jobs.
            </p>
            <CollapsibleContent class="mt-2 grid gap-2">
                <Input
                    v-if="companies.length >= SEARCH_FROM"
                    v-model="query"
                    type="search"
                    placeholder="Find a company"
                    class="max-w-xs"
                    data-test="blocked-search"
                />
                <ul class="flex flex-wrap gap-1.5">
                    <li
                        v-for="c in shown"
                        :key="c.id"
                        class="inline-flex items-center gap-1 rounded-full border bg-card py-0.5 pr-0.5 pl-3 text-sm"
                        :title="c.block_note ?? undefined"
                    >
                        {{ c.name }}
                        <button
                            type="button"
                            class="rounded-full p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="`Unblock ${c.name}`"
                            :title="`Unblock ${c.name}`"
                            :data-test="`unblock-${c.id}`"
                            @click="unblockIt(c.id)"
                        >
                            <X class="size-3.5" />
                        </button>
                    </li>
                </ul>
                <p v-if="!shown.length" class="text-sm text-muted-foreground">
                    No blocked company matches “{{ query }}”.
                </p>
            </CollapsibleContent>
        </Collapsible>
        <template v-else>
            <h2 class="text-sm font-medium">Blocked companies</h2>
            <p class="text-sm text-muted-foreground">
                Their jobs are never stored or checked. Block a company from one
                of its jobs. None yet.
            </p>
        </template>
    </section>
</template>
