<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Pencil, TriangleAlert } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { edit as editProfile } from '@/routes/job-profile';

defineProps<{ keywords: string[]; maxNew: number; compact?: boolean }>();
</script>

<template>
    <div
        v-if="!keywords.length"
        class="flex flex-wrap items-center gap-3 rounded-lg border border-warning/50 bg-warning-soft p-3 text-sm"
    >
        <TriangleAlert class="size-5 text-warning" />
        <span class="flex-1"
            >Add <strong>must-have keywords</strong> first. Boards are only
            searched for postings that mention one of them; without keywords
            nothing is fetched.</span
        >
        <Button as-child size="sm"
            ><Link :href="editProfile()">Add keywords</Link></Button
        >
    </div>
    <div v-else class="grid grid-cols-1 gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm text-muted-foreground"
                >Keeping postings that mention</span
            >
            <span
                v-for="k in keywords"
                :key="k"
                :class="[
                    'rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5',
                    'text-sm font-medium text-primary',
                ]"
                >{{ k }}</span
            >
            <Button as-child size="sm" variant="outline" class="h-7"
                ><Link :href="editProfile()"
                    ><Pencil class="size-3.5" />Edit keywords</Link
                ></Button
            >
        </div>
        <p v-if="!compact" class="text-xs text-muted-foreground">
            At most {{ maxNew }} new jobs per board per run. Remote jobs limited
            to countries you can't work from are not kept; must-not keywords and
            companies known not to hire in your country go to auto-skipped.
        </p>
    </div>
</template>
