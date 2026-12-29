<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download, Play, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import ChangeCode from '@/components/clippy/ChangeCode.vue';
import ImportChange from '@/components/clippy/ImportChange.vue';
import Heading from '@/components/Heading.vue';
import ThemePicker from '@/components/ThemePicker.vue';
import { useTheme } from '@/composables/useTheme';
import { hasDark, themeById, themes } from '@/themes/registry';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { reloadAfterScripts, startEffect } from '@/composables/usePageChanges';
import type { PageChange } from '@/lib/pageApp';
import { eventOf, placeOf } from '@/lib/pageApp';
import { edit } from '@/routes/appearance';
import { toggle } from '@/routes/clippy';
import { allOff, destroy, exportMethod, update } from '@/routes/page-changes';

defineProps<{
    stylesheets: Record<string, string>;
    changes: PageChange[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Appearance settings',
                href: edit(),
            },
        ],
    },
});

const { theme } = useTheme();
const lightOnly = computed(() => !hasDark(theme.value));
const stay = { preserveScroll: true, preserveState: true };
const switchChange = (change: PageChange) =>
    router.patch(
        update(change.id).url,
        { enabled: !change.enabled },
        {
            ...stay,
            onSuccess: () => {
                if (change.enabled) reloadAfterScripts(); // it was on until now
            },
        },
    );
/** The change the owner is asked about; it stays known while the dialog closes. */
const doomed = ref<PageChange | null>(null);
const asking = ref(false);
const removing = ref(false);
const askToRemove = (change: PageChange) => {
    doomed.value = change;
    asking.value = true;
};
const remove = () =>
    doomed.value &&
    router.delete(destroy(doomed.value.id).url, {
        ...stay,
        onStart: () => (removing.value = true),
        onFinish: () => (removing.value = false),
        onSuccess: () => {
            asking.value = false;
            reloadAfterScripts();
        },
    });
/** What the Run button starts: an effect above the pages that waits to be asked for. */
const effectOf = (change: PageChange) =>
    change.enabled && change.component === null ? eventOf(change) : null;
const switchAllOff = () =>
    router.delete(allOff().url, { ...stay, onSuccess: reloadAfterScripts });
const page = usePage();
const clippy = computed(() => page.props.clippy);
const toggleClippy = () =>
    router.patch(toggle().url, { enabled: !clippy.value }, stay);
</script>

<template>
    <Head title="Appearance settings" />

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Appearance settings"
            description="Update the appearance settings for your account"
        />
        <section v-if="themes.length > 1" class="space-y-3">
            <h2 class="text-sm font-medium">Theme</h2>
            <ThemePicker :stylesheets="stylesheets" />
        </section>
        <section class="space-y-3">
            <h2 class="text-sm font-medium">Light or dark</h2>
            <AppearanceTabs />
            <p v-if="lightOnly" class="text-sm text-muted-foreground">
                {{ themeById(theme).label }} has a light look only.
            </p>
        </section>
        <label class="flex items-start gap-2 text-sm">
            <input
                type="checkbox"
                class="mt-0.5"
                :checked="clippy"
                data-test="clippy-toggle"
                @change="toggleClippy"
            />
            <span
                >Show Clippy
                <span class="block text-muted-foreground"
                    >A paperclip that chats with you and changes the pages for
                    you, through your Claude connection. It uses tokens only
                    when you write to it, and then also reads the page you are
                    on, but never what you typed into its fields. Drag it
                    wherever you like.</span
                ></span
            >
        </label>
        <section class="space-y-4" data-test="page-changes">
            <Heading
                variant="small"
                title="Changes Clippy made"
                description="What Clippy changed for you. None of it applies on this page, so you can always undo it."
            />
            <p v-if="!changes.length" class="text-sm text-muted-foreground">
                None yet. Try “make the job cards more compact”.
            </p>
            <ul v-else class="divide-y rounded-lg border text-sm">
                <li
                    v-for="change in changes"
                    :key="change.id"
                    class="grid gap-2 p-3"
                    data-test="page-change"
                >
                    <div class="flex items-start gap-2">
                        <label class="flex min-w-0 flex-1 items-start gap-2">
                            <input
                                type="checkbox"
                                class="mt-0.5"
                                :checked="change.enabled"
                                @change="switchChange(change)"
                            />
                            <span class="min-w-0 break-words"
                                >{{ change.title }}
                                <span class="block text-muted-foreground">{{
                                    placeOf(change)
                                }}</span></span
                            >
                        </label>
                        <Button
                            v-if="effectOf(change)"
                            variant="ghost"
                            size="icon-sm"
                            title="Run it now"
                            :aria-label="`Run “${change.title}” now`"
                            data-test="run-change"
                            @click="startEffect(change.id, effectOf(change)!)"
                            ><Play
                        /></Button>
                        <Button
                            as-child
                            variant="ghost"
                            size="icon-sm"
                            title="Export to a file"
                        >
                            <a
                                :href="exportMethod(change.id).url"
                                download
                                :aria-label="`Export “${change.title}”`"
                                data-test="export-change"
                                ><Download
                            /></a>
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Delete this change"
                            :aria-label="`Delete “${change.title}”`"
                            data-test="delete-change"
                            @click="askToRemove(change)"
                            ><Trash2
                        /></Button>
                    </div>
                    <details>
                        <summary class="cursor-pointer text-muted-foreground">
                            Code
                        </summary>
                        <ChangeCode :change="change" class="mt-2" />
                    </details>
                </li>
            </ul>
            <div class="flex flex-wrap gap-2">
                <ImportChange />
                <Button
                    v-if="changes.some((change) => change.enabled)"
                    variant="outline"
                    size="sm"
                    data-test="all-off"
                    @click="switchAllOff"
                    >Switch all off</Button
                >
            </div>
            <p v-if="changes.length" class="text-sm text-muted-foreground">
                Before you share a script, look through its code for private
                text from your pages.
            </p>
        </section>
    </div>

    <Dialog v-model:open="asking">
        <DialogContent data-test="delete-dialog">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere"
                    >Delete “{{ doomed?.title }}”?</DialogTitle
                >
                <DialogDescription
                    >This cannot be undone. Export it first if you may want it
                    back, or switch it off instead.</DialogDescription
                >
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="asking = false"
                    >Cancel</Button
                >
                <Button
                    variant="destructive"
                    :disabled="removing"
                    data-test="delete-confirm"
                    @click="remove"
                    >Delete</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
