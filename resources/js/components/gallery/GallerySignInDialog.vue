<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { ref } from 'vue';

const props = defineProps<{ slug: string; linkExpired: boolean }>();
const open = defineModel<boolean>('open', { required: true });

const sent = ref(false);
const form = useForm({ email: '' });

const submit = () =>
    form.post(route('gallery.sign-in', props.slug), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (sent.value = true),
    });

// The emailed link usually opens in another tab, so look again when they come back to this one.
useEventListener('focus', () => {
    if (open.value && sent.value) {
        router.reload({ only: ['canDownload', 'visitorEmail'] });
    }
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <template v-if="sent">
                <DialogHeader>
                    <DialogTitle>Check your email</DialogTitle>
                    <DialogDescription>
                        We sent a link to <strong class="text-foreground break-all">{{ form.email }}</strong
                        >. Open it to start downloading. It works for one hour.
                    </DialogDescription>
                </DialogHeader>
                <Button variant="outline" @click="sent = false">Use a different email or send again</Button>
            </template>
            <form v-else class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Sign in to download</DialogTitle>
                    <DialogDescription>
                        <template v-if="linkExpired">That sign-in link no longer works. </template>Enter your email and we'll send you a link. No
                        password needed.
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-2">
                    <Label for="visitor-email">Email</Label>
                    <Input id="visitor-email" v-model="form.email" type="email" required autocomplete="email" />
                    <InputError :message="form.errors.email" />
                </div>
                <Button type="submit" class="w-full bg-green-700 text-white hover:bg-green-800" :disabled="form.processing">
                    {{ form.processing ? 'Sending…' : 'Email me a link' }}
                </Button>
            </form>
        </DialogContent>
    </Dialog>
</template>
