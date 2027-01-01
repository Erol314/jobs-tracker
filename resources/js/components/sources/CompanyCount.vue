<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import { index } from '@/routes/sources/companies';

defineProps<{
    board: string;
    companies: {
        total: number;
        enabled: number;
        user: number;
        learned: number;
    };
}>();
</script>

<template>
    <p class="flex items-center gap-1.5 text-sm text-muted-foreground">
        <Building2 class="size-4" aria-hidden="true" />
        <span
            >{{ companies.enabled }} of {{ companies.total }} companies<template
                v-if="companies.user"
                >, {{ companies.user }} added by you</template
            ><template v-if="companies.learned"
                >, {{ companies.learned }} learned</template
            ></span
        >
        ·
        <Link
            :href="index(board)"
            class="font-medium text-foreground underline-offset-2 hover:underline"
            >Manage</Link
        >
    </p>
</template>
