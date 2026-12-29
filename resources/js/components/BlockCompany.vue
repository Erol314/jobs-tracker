<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Ban } from '@lucide/vue';
import { ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { block, unblock } from '@/routes/companies';

const props = defineProps<{
    companyId: number;
    companyName: string;
    blocked: boolean;
}>();

const open = ref(false);
const form = useForm({ note: '' });

const submit = () =>
    form.submit(block(props.companyId), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });

const unblockIt = () =>
    router.visit(unblock(props.companyId), { preserveScroll: true });
</script>

<template>
    <span v-if="blocked" class="inline-flex items-center gap-1">
        <Badge variant="destructive" data-test="company-blocked"
            >Blocked company</Badge
        >
        <Button
            variant="ghost"
            size="sm"
            class="h-6 px-2 text-xs"
            data-test="unblock-company"
            @click="unblockIt"
            >Unblock</Button
        >
    </span>
    <Dialog v-else v-model:open="open">
        <DialogTrigger as-child>
            <Button
                variant="outline"
                size="sm"
                class="h-6 px-2 text-xs"
                data-test="block-company"
            >
                <Ban class="size-3" />Block company
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogTitle>Block {{ companyName }}?</DialogTitle>
            <DialogDescription>
                Its new jobs are dropped before they reach your board, so Claude
                never checks them. Its jobs still in the Inbox are skipped. Jobs
                you already moved on stay where they are. You can unblock it on
                your job profile.
            </DialogDescription>
            <form class="grid gap-2" @submit.prevent="submit">
                <Label for="block-note">Why (optional, only for you)</Label>
                <Input
                    id="block-note"
                    v-model="form.note"
                    maxlength="500"
                    placeholder="Agency reposts, bad reviews…"
                />
                <DialogFooter class="mt-2 gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="form.processing"
                        data-test="confirm-block"
                        >Block</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
