<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { formatEventDate } from '@/types/gallery';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

type Status = 'live' | 'scheduled' | 'ended' | 'off';

interface Offer {
    id: number;
    title: string;
    discount_label: string | null;
    description: string | null;
    terms: string | null;
    promo_code: string | null;
    button_label: string | null;
    button_url: string | null;
    image_url: string | null;
    starts_on: string | null;
    ends_on: string | null;
    is_active: boolean;
    is_featured: boolean;
    status: Status;
}

defineProps<{ offers: Offer[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Offers', href: '/offers' }];

const statuses: Record<Status, { label: string; class: string }> = {
    live: { label: 'Live', class: 'bg-green-500/15 text-green-700 dark:text-green-400' },
    scheduled: { label: 'Scheduled', class: 'bg-blue-500/15 text-blue-700 dark:text-blue-400' },
    ended: { label: 'Ended', class: 'bg-muted text-muted-foreground' },
    off: { label: 'Off', class: 'bg-muted text-muted-foreground' },
};

const dateRange = (offer: Offer) => {
    if (offer.starts_on && offer.ends_on) {
        return `${formatEventDate(offer.starts_on)} to ${formatEventDate(offer.ends_on)}`;
    }
    if (offer.starts_on) {
        return `From ${formatEventDate(offer.starts_on)}`;
    }
    return offer.ends_on ? `Until ${formatEventDate(offer.ends_on)}` : 'No end date';
};

const showForm = ref(false);
const editing = ref<Offer | null>(null);
const form = useForm({
    title: '',
    discount_label: '',
    description: '',
    terms: '',
    promo_code: '',
    button_label: '',
    button_url: '',
    starts_on: '',
    ends_on: '',
    is_active: true as boolean,
    is_featured: false as boolean,
    image: null as File | null,
    remove_image: false,
});

const openForm = (offer: Offer | null) => {
    editing.value = offer;
    form.clearErrors();
    form.title = offer?.title ?? '';
    form.discount_label = offer?.discount_label ?? '';
    form.description = offer?.description ?? '';
    form.terms = offer?.terms ?? '';
    form.promo_code = offer?.promo_code ?? '';
    form.button_label = offer?.button_label ?? '';
    form.button_url = offer?.button_url ?? '';
    form.starts_on = offer?.starts_on ?? '';
    form.ends_on = offer?.ends_on ?? '';
    form.is_active = offer?.is_active ?? true;
    form.is_featured = offer?.is_featured ?? false;
    form.image = null;
    form.remove_image = false;
    showForm.value = true;
};

const save = () =>
    form.post(editing.value ? `/offers/${editing.value.id}` : '/offers', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => (showForm.value = false),
    });

const deleting = ref<Offer | null>(null);
const remove = () => router.delete(`/offers/${deleting.value!.id}`, { preserveScroll: true, onSuccess: () => (deleting.value = null) });

const textareaClass =
    'border-input bg-background focus-visible:ring-ring w-full rounded-md border px-3 py-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-hidden';
</script>

<template>
    <Head title="Offers" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold">Offers</h2>
                <Button class="bg-yellow-400 text-black hover:bg-yellow-500" @click="openForm(null)">New offer</Button>
            </div>

            <div
                v-if="!offers.length"
                class="border-sidebar-border/70 dark:border-sidebar-border flex flex-1 items-center justify-center rounded-xl border p-12 text-center"
            >
                <p class="text-muted-foreground">No offers yet. Add one to promote it on the website.</p>
            </div>

            <ul v-else class="border-sidebar-border/70 divide-sidebar-border/70 dark:border-sidebar-border divide-y rounded-xl border">
                <li v-for="offer in offers" :key="offer.id" class="flex flex-wrap items-center gap-4 p-4">
                    <img v-if="offer.image_url" :src="offer.image_url" alt="" class="h-16 w-24 rounded-md object-cover" />
                    <div class="min-w-0 flex-1 basis-60">
                        <p class="font-medium">{{ offer.title }}</p>
                        <p class="text-muted-foreground text-sm">
                            <template v-if="offer.discount_label">{{ offer.discount_label }}, </template>{{ dateRange(offer) }}
                        </p>
                    </div>
                    <span v-if="offer.is_featured" class="text-muted-foreground text-sm">Featured</span>
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="statuses[offer.status].class">{{
                        statuses[offer.status].label
                    }}</span>
                    <div class="flex gap-1">
                        <Button size="icon" variant="ghost" :aria-label="`Edit ${offer.title}`" @click="openForm(offer)"
                            ><Pencil class="size-4"
                        /></Button>
                        <Button size="icon" variant="ghost" :aria-label="`Delete ${offer.title}`" @click="deleting = offer"
                            ><Trash2 class="size-4"
                        /></Button>
                    </div>
                </li>
            </ul>
        </div>

        <Dialog v-model:open="showForm">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="space-y-4" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{ editing ? 'Edit offer' : 'New offer' }}</DialogTitle>
                        <DialogDescription>Only the title is required.</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-2">
                        <Label for="offer-title">Title</Label>
                        <Input id="offer-title" v-model="form.title" required maxlength="255" />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="offer-discount">Discount, as shown on the website</Label>
                            <Input id="offer-discount" v-model="form.discount_label" maxlength="40" placeholder="20% off" />
                            <InputError :message="form.errors.discount_label" />
                        </div>
                        <div class="space-y-2">
                            <Label for="offer-code">Promo code</Label>
                            <Input id="offer-code" v-model="form.promo_code" maxlength="40" />
                            <InputError :message="form.errors.promo_code" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="offer-description">Description</Label>
                        <textarea id="offer-description" v-model="form.description" rows="3" maxlength="2000" :class="textareaClass" />
                        <InputError :message="form.errors.description" />
                    </div>
                    <div class="space-y-2">
                        <Label for="offer-terms">Terms and conditions</Label>
                        <textarea id="offer-terms" v-model="form.terms" rows="2" maxlength="2000" :class="textareaClass" />
                        <InputError :message="form.errors.terms" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="offer-starts">First day</Label>
                            <Input id="offer-starts" v-model="form.starts_on" type="date" />
                            <InputError :message="form.errors.starts_on" />
                        </div>
                        <div class="space-y-2">
                            <Label for="offer-ends">Last day</Label>
                            <Input id="offer-ends" v-model="form.ends_on" type="date" />
                            <InputError :message="form.errors.ends_on" />
                        </div>
                        <div class="space-y-2">
                            <Label for="offer-button">Button text</Label>
                            <Input id="offer-button" v-model="form.button_label" maxlength="40" placeholder="Book now" />
                            <InputError :message="form.errors.button_label" />
                        </div>
                        <div class="space-y-2">
                            <Label for="offer-link">Button link</Label>
                            <Input id="offer-link" v-model="form.button_url" maxlength="2048" placeholder="/booking" />
                            <InputError :message="form.errors.button_url" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="offer-image">Image</Label>
                        <img v-if="editing?.image_url && !form.remove_image" :src="editing.image_url" alt="Current image" class="h-24 rounded-md" />
                        <Input
                            id="offer-image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            @change="form.image = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <label v-if="editing?.image_url" class="flex items-center gap-2 text-sm">
                            <input v-model="form.remove_image" type="checkbox" class="size-4 accent-green-600" /> Remove the current image
                        </label>
                        <InputError :message="form.errors.image" />
                    </div>
                    <div class="space-y-2 text-sm">
                        <label class="flex items-center gap-2">
                            <input v-model="form.is_active" type="checkbox" class="size-4 accent-green-600" /> Show on the website during these dates
                        </label>
                        <label class="flex items-center gap-2">
                            <input v-model="form.is_featured" type="checkbox" class="size-4 accent-green-600" /> Feature this offer above the others
                        </label>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showForm = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">{{ editing ? 'Save' : 'Add offer' }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!deleting" @update:open="deleting = null">
            <DialogContent v-if="deleting">
                <DialogHeader>
                    <DialogTitle>Delete “{{ deleting.title }}”?</DialogTitle>
                    <DialogDescription>It disappears from the website. To hide it for now, turn it off instead.</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="deleting = null">Cancel</Button>
                    <Button variant="destructive" @click="remove">Delete offer</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
