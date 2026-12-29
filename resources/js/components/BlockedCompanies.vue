<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { unblock } from '@/routes/companies';

export type BlockedCompany = {
    id: number;
    name: string;
    block_note: string | null;
    blocked_at: string;
};

defineProps<{ companies: BlockedCompany[] }>();

const unblockIt = (id: number) =>
    router.visit(unblock(id), { preserveScroll: true });
</script>

<template>
    <section class="grid content-start gap-2" data-test="blocked-companies">
        <h2 class="text-sm font-medium">Blocked companies</h2>
        <p class="text-sm text-muted-foreground">
            Their jobs are never stored or checked. Block a company from one of
            its jobs.
        </p>
        <p v-if="!companies.length" class="text-sm text-muted-foreground">
            None yet.
        </p>
        <ul v-else class="divide-y rounded-lg border bg-card text-sm">
            <li
                v-for="c in companies"
                :key="c.id"
                class="flex items-center gap-3 px-3 py-2"
            >
                <div class="min-w-0 flex-1">
                    <div class="font-medium">{{ c.name }}</div>
                    <div
                        v-if="c.block_note"
                        class="truncate text-xs text-muted-foreground"
                    >
                        {{ c.block_note }}
                    </div>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :data-test="`unblock-${c.id}`"
                    @click="unblockIt(c.id)"
                    >Unblock</Button
                >
            </li>
        </ul>
    </section>
</template>
