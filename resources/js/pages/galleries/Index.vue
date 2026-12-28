<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { countLabel, formatEventDate } from '@/types/gallery';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

interface GallerySummary {
    id: number;
    title: string;
    event_date: string | null;
    is_published: boolean;
    photos_count: number;
    videos_count: number;
    share_url: string;
}

const props = defineProps<{
    galleries: GallerySummary[];
    bookings: { id: number; event_name: string; event_date: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Galleries', href: '/galleries' }];

const showCreate = ref(false);
const form = useForm({
    booking_id: '' as number | '',
    title: '',
    event_date: '',
    description: '',
});

const fillFromBooking = () => {
    const booking = props.bookings.find((candidate) => candidate.id === form.booking_id);
    if (booking) {
        form.title = booking.event_name;
        form.event_date = booking.event_date.slice(0, 10);
    }
};
</script>

<template>
    <Head title="Galleries" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold">Galleries</h2>
                <Button class="bg-yellow-400 text-black hover:bg-yellow-500" @click="showCreate = true">New gallery</Button>
            </div>

            <div
                v-if="!galleries.length"
                class="border-sidebar-border/70 dark:border-sidebar-border flex flex-1 items-center justify-center rounded-xl border p-12 text-center"
            >
                <p class="text-muted-foreground">No galleries yet. Create one to upload an event's photos and get a link to share.</p>
            </div>

            <div v-else class="border-sidebar-border/70 dark:border-sidebar-border overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-sidebar-border/70 bg-muted/50 text-muted-foreground dark:border-sidebar-border border-b text-left">
                            <th class="px-4 py-3 font-medium">Title</th>
                            <th class="px-4 py-3 font-medium">Event date</th>
                            <th class="px-4 py-3 font-medium">Contents</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="gallery in galleries"
                            :key="gallery.id"
                            class="border-sidebar-border/70 hover:bg-muted/30 dark:border-sidebar-border border-b last:border-0"
                        >
                            <td class="px-4 py-3">
                                <Link :href="`/galleries/${gallery.id}`" class="font-medium underline-offset-4 hover:underline">{{
                                    gallery.title
                                }}</Link>
                            </td>
                            <td class="px-4 py-3">{{ gallery.event_date ? formatEventDate(gallery.event_date) : '–' }}</td>
                            <td class="px-4 py-3">
                                {{ countLabel(gallery.photos_count, 'photo') }}, {{ countLabel(gallery.videos_count, 'video') }}
                            </td>
                            <td class="px-4 py-3">
                                <a
                                    v-if="gallery.is_published"
                                    :href="gallery.share_url"
                                    target="_blank"
                                    class="text-green-700 underline underline-offset-4 dark:text-green-400"
                                    >Published</a
                                >
                                <span v-else class="text-muted-foreground">Draft</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Dialog v-model:open="showCreate">
            <DialogContent>
                <form class="space-y-4" @submit.prevent="form.post('/galleries')">
                    <DialogHeader>
                        <DialogTitle>New gallery</DialogTitle>
                        <DialogDescription>It stays private until you publish it.</DialogDescription>
                    </DialogHeader>

                    <div v-if="bookings.length" class="space-y-2">
                        <Label for="gallery-booking">Booking (optional)</Label>
                        <select
                            id="gallery-booking"
                            v-model="form.booking_id"
                            class="border-input bg-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-hidden"
                            @change="fillFromBooking"
                        >
                            <option value="">None</option>
                            <option v-for="booking in bookings" :key="booking.id" :value="booking.id">
                                {{ booking.event_name }} ({{ formatEventDate(booking.event_date) }})
                            </option>
                        </select>
                        <InputError :message="form.errors.booking_id" />
                    </div>
                    <div class="space-y-2">
                        <Label for="gallery-title">Title</Label>
                        <Input id="gallery-title" v-model="form.title" required maxlength="255" />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="space-y-2">
                        <Label for="gallery-date">Event date (optional)</Label>
                        <Input id="gallery-date" v-model="form.event_date" type="date" />
                        <InputError :message="form.errors.event_date" />
                    </div>
                    <div class="space-y-2">
                        <Label for="gallery-description">Message to viewers (optional)</Label>
                        <textarea
                            id="gallery-description"
                            v-model="form.description"
                            rows="3"
                            maxlength="2000"
                            class="border-input bg-background focus-visible:ring-ring w-full rounded-md border px-3 py-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-hidden"
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showCreate = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">Create gallery</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
