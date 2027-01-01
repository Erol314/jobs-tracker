import { useIntersectionObserver } from '@vueuse/core';
import type { MaybeRefOrGetter } from 'vue';
import { ref } from 'vue';

/** Whether an element is on screen; true until the browser has looked, so nothing flashes while a page opens. */
export function useInView(target: MaybeRefOrGetter<HTMLElement | null>) {
    const inView = ref(true);
    useIntersectionObserver(target, ([entry]) => {
        if (entry) inView.value = entry.isIntersecting;
    });

    return inView;
}
