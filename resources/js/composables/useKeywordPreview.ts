import { useDebounceFn } from '@vueuse/core';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { keywordPreview } from '@/routes/job-profile';

export type KeywordPreview = {
    total: number;
    kept: number;
    must_not: number;
    no_must_have: number;
    days: number;
};

// One comma list, as the server reads it: same keywords, same answer.
const normalize = (list: string) =>
    list
        .split(',')
        .map((k) => k.trim().toLowerCase())
        .filter(Boolean)
        .join(',');

/**
 * What the draft keywords would do to the jobs found lately (GET /job-profile/keyword-preview), and the same for the
 * saved keywords, to show the difference. Answers are kept per keyword list, so going back to one costs nothing.
 * Starts once mounted: the page is also rendered on the server, where nothing may be fetched.
 */
export function useKeywordPreview(
    draft: () => [mustHave: string, mustNot: string],
    saved: () => [mustHave: string, mustNot: string],
) {
    const answers = ref(new Map<string, KeywordPreview>());
    const key = ([h, n]: [string, string]) => `${normalize(h)}|${normalize(n)}`;
    let pending: AbortController | undefined;

    const load = useDebounceFn(
        async (lists: [string, string], controller: AbortController) => {
            try {
                const response = await fetch(
                    keywordPreview({
                        query: { must_have: lists[0], must_not: lists[1] },
                    }).url,
                    {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    },
                );
                if (response.ok) {
                    answers.value.set(
                        key(lists),
                        (await response.json()) as KeywordPreview,
                    );
                }
            } catch {
                // Aborted by newer keywords, or offline: the last answer stays.
            }
        },
        300,
    );
    const ask = (lists: [string, string]) => {
        pending?.abort();
        if (!answers.value.has(key(lists))) {
            void load(lists, (pending = new AbortController()));
        }
    };

    let stop: (() => void) | undefined;
    onMounted(() => {
        ask(saved());
        stop = watch(draft, ask, { immediate: true });
    });
    onBeforeUnmount(() => {
        stop?.();
        pending?.abort();
    });

    // The last answer stays on screen while the next one loads.
    const current = ref<KeywordPreview>();
    watch(
        () => answers.value.get(key(draft())),
        (answer) => {
            if (answer) current.value = answer;
        },
    );
    const before = computed(() => answers.value.get(key(saved())));

    return { current, before };
}
