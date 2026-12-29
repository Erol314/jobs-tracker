<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** The way back, in view however far a long page is scrolled. The title shows up once the page's own is out of view. */
defineProps<{ backUrl: string; backLabel: string; showTitle: boolean }>();
const emit = defineEmits<{ back: [] }>();
</script>

<template>
    <div
        class="sticky top-0 z-10 border-b bg-background md:rounded-t-xl"
        data-slot="pinned-bar"
        data-test="pinned-bar"
    >
        <div
            class="mx-auto flex h-12 w-full max-w-4xl items-center gap-2 px-4 sm:gap-3"
        >
            <Button as-child variant="outline" size="sm" class="shrink-0">
                <Link
                    :href="backUrl"
                    preserve-scroll
                    data-test="back"
                    @start="emit('back')"
                    ><ArrowLeft /><span class="max-[26rem]:sr-only">{{
                        backLabel
                    }}</span></Link
                >
            </Button>
            <p
                class="min-w-0 flex-1 truncate text-sm transition-opacity"
                :class="showTitle ? '' : 'opacity-0'"
                :aria-hidden="!showTitle"
            >
                <slot name="title" />
            </p>
            <slot />
        </div>
    </div>
</template>
