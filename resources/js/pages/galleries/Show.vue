<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useGalleryUploads } from '@/composables/useGalleryUploads';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { type GalleryItem, type GallerySection, countLabel, formatEventDate } from '@/types/gallery';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Check, Copy, ExternalLink, Pencil, Play, Trash2, Upload } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    gallery: {
        id: number;
        title: string;
        description: string | null;
        event_date: string | null;
        is_published: boolean;
        share_url: string;
    };
    sections: GallerySection[];
    chunkSize: number;
}>();

const base = `/galleries/${props.gallery.id}`;
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Galleries', href: '/galleries' },
    { title: props.gallery.title, href: base },
]);

const chapters = computed(() => props.sections.filter((section) => section.id !== null));
const itemCount = computed(() => props.sections.reduce((sum, section) => sum + section.items.length, 0));

// Uploading
const { uploads, active, failed, doneCount, progress, add, retryFailed, dismiss } = useGalleryUploads(props.gallery.id, props.chunkSize);
const fileInput = ref<HTMLInputElement | null>(null);
const uploadChapter = ref<number | null>(null);
const dragOver = ref<number | null | undefined>();

const chooseFiles = (chapterId: number | null) => {
    uploadChapter.value = chapterId;
    fileInput.value?.click();
};

const filesChosen = () => {
    add(fileInput.value?.files ?? [], uploadChapter.value);
    fileInput.value!.value = '';
};

const dropFiles = (event: DragEvent, chapterId: number | null) => {
    dragOver.value = undefined;
    add(event.dataTransfer?.files ?? [], chapterId);
};

// Sharing
const copied = ref(false);
const linkInput = ref<HTMLInputElement | null>(null);

const copyLink = async () => {
    // The clipboard is only available to pages on https, so fall back to selecting the link.
    try {
        await navigator.clipboard.writeText(props.gallery.share_url);
    } catch {
        linkInput.value?.select();
        document.execCommand('copy');
    }
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};

const setPublished = (is_published: boolean) => router.patch(base, { is_published }, { preserveScroll: true });

// Gallery details
const showEdit = ref(false);
const editForm = useForm({ title: '', event_date: '', description: '' });

const openEdit = () => {
    editForm.clearErrors();
    editForm.title = props.gallery.title;
    editForm.event_date = props.gallery.event_date ?? '';
    editForm.description = props.gallery.description ?? '';
    showEdit.value = true;
};

const saveEdit = () => editForm.patch(base, { preserveScroll: true, onSuccess: () => (showEdit.value = false) });

// Chapters
const showChapter = ref(false);
const editingChapter = ref<GallerySection | null>(null);
const chapterForm = useForm({ title: '' });

const openChapter = (chapter: GallerySection | null) => {
    editingChapter.value = chapter;
    chapterForm.clearErrors();
    chapterForm.title = chapter?.title ?? '';
    showChapter.value = true;
};

const saveChapter = () => {
    const options = { preserveScroll: true, onSuccess: () => (showChapter.value = false) };
    if (editingChapter.value) {
        chapterForm.patch(`${base}/chapters/${editingChapter.value.id}`, options);
    } else {
        chapterForm.post(`${base}/chapters`, options);
    }
};

const moveChapter = (chapter: GallerySection, by: -1 | 1) => {
    const order = chapters.value.map((candidate) => candidate.id);
    const index = order.indexOf(chapter.id);
    [order[index], order[index + by]] = [order[index + by], order[index]];
    router.patch(`${base}/chapters/order`, { chapters: order }, { preserveScroll: true });
};

// Selecting photos and videos
const selected = ref(new Set<number>());

const toggle = (item: GalleryItem) => {
    if (!selected.value.delete(item.id)) {
        selected.value.add(item.id);
    }
};

const allSelected = (section: GallerySection) => section.items.every((item) => selected.value.has(item.id));

const toggleAll = (section: GallerySection) => {
    const select = !allSelected(section);
    section.items.forEach((item) => (select ? selected.value.add(item.id) : selected.value.delete(item.id)));
};

const moveSelected = (event: Event) => {
    const select = event.target as HTMLSelectElement;
    const chapter_id = select.value === 'none' ? null : Number(select.value);
    select.value = '';
    router.patch(`${base}/items`, { items: [...selected.value], chapter_id }, { preserveScroll: true, onSuccess: () => selected.value.clear() });
};

// Deleting
const confirming = ref<{ title: string; text: string; action: string; run: () => void } | null>(null);
const closeConfirm = () => (confirming.value = null);

const deleteSelected = () => {
    confirming.value = {
        title: `Delete ${countLabel(selected.value.size, 'file')}?`,
        text: 'The originals are deleted too. This cannot be undone.',
        action: 'Delete',
        run: () =>
            router.delete(`${base}/items`, {
                data: { items: [...selected.value] },
                preserveScroll: true,
                onSuccess: () => {
                    selected.value.clear();
                    closeConfirm();
                },
            }),
    };
};

const deleteChapter = (chapter: GallerySection) => {
    confirming.value = {
        title: `Remove the chapter “${chapter.title}”?`,
        text: 'Its photos and videos stay in the gallery, outside any chapter.',
        action: 'Remove chapter',
        run: () => router.delete(`${base}/chapters/${chapter.id}`, { preserveScroll: true, onSuccess: closeConfirm }),
    };
};

const deleteGallery = () => {
    confirming.value = {
        title: `Delete “${props.gallery.title}”?`,
        text: `The share link stops working and ${countLabel(itemCount.value, 'file')} will be deleted, originals included. This cannot be undone.`,
        action: 'Delete gallery',
        run: () => router.delete(base),
    };
};
</script>

<template>
    <Head :title="gallery.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold">{{ gallery.title }}</h2>
                    <p class="text-muted-foreground text-sm">
                        <template v-if="gallery.event_date">{{ formatEventDate(gallery.event_date) }}, </template>{{ countLabel(itemCount, 'file') }}
                    </p>
                    <p v-if="gallery.description" class="mt-2 max-w-prose text-sm whitespace-pre-line">{{ gallery.description }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" @click="openEdit"><Pencil class="size-4" /> Edit details</Button>
                    <Button variant="outline" size="sm" class="text-red-700 dark:text-red-400" @click="deleteGallery">
                        <Trash2 class="size-4" /> Delete
                    </Button>
                </div>
            </div>

            <!-- Share link -->
            <div class="border-sidebar-border/70 dark:border-sidebar-border space-y-2 rounded-xl border p-4">
                <Label for="share-link">Share link</Label>
                <div class="flex flex-wrap gap-2">
                    <input
                        id="share-link"
                        ref="linkInput"
                        :value="gallery.share_url"
                        readonly
                        class="border-input bg-muted/40 h-9 min-w-0 flex-1 basis-64 rounded-md border px-3 text-sm"
                    />
                    <Button variant="outline" @click="copyLink">
                        <component :is="copied ? Check : Copy" class="size-4" /> {{ copied ? 'Copied' : 'Copy' }}
                    </Button>
                    <Button variant="outline" as-child>
                        <a :href="gallery.share_url" target="_blank"
                            ><ExternalLink class="size-4" /> {{ gallery.is_published ? 'Open' : 'Preview' }}</a
                        >
                    </Button>
                    <Button v-if="gallery.is_published" variant="outline" @click="setPublished(false)">Unpublish</Button>
                    <Button v-else class="bg-green-600 text-white hover:bg-green-700" @click="setPublished(true)">Publish</Button>
                </div>
                <p class="text-muted-foreground text-sm">
                    {{
                        gallery.is_published
                            ? 'Anyone with this link can view the gallery. They confirm their email address before downloading.'
                            : 'This gallery is a draft. The link only works for you until you publish it.'
                    }}
                </p>
            </div>

            <!-- Upload progress -->
            <div v-if="uploads.length" class="border-sidebar-border/70 dark:border-sidebar-border space-y-3 rounded-xl border p-4">
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <p role="status" class="font-medium">
                        <template v-if="active">Uploading: {{ doneCount }} of {{ uploads.length }} done. Keep this page open.</template>
                        <template v-else-if="failed.length">{{ doneCount }} uploaded, {{ failed.length }} failed.</template>
                        <template v-else>{{ countLabel(doneCount, 'file') }} uploaded.</template>
                    </p>
                    <div class="flex gap-2">
                        <Button v-if="failed.length" size="sm" variant="outline" @click="retryFailed">Try failed files again</Button>
                        <Button v-if="!active" size="sm" variant="ghost" @click="dismiss">Dismiss</Button>
                    </div>
                </div>
                <progress v-if="active" :value="progress" max="100" aria-label="Upload progress" class="h-2 w-full accent-green-600" />
                <ul v-if="failed.length" class="max-h-48 space-y-1 overflow-y-auto text-sm">
                    <li v-for="upload in failed" :key="upload.id">
                        <span class="font-medium break-all">{{ upload.file.name }}</span
                        >: <span class="text-red-700 dark:text-red-400">{{ upload.error }}</span>
                    </li>
                </ul>
            </div>

            <input
                ref="fileInput"
                type="file"
                multiple
                accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/webm,.m4v"
                class="hidden"
                @change="filesChosen"
            />

            <!-- Chapters -->
            <section
                v-for="section in sections"
                :key="section.id ?? 'none'"
                class="rounded-xl border border-dashed p-4"
                :class="dragOver === section.id ? 'border-green-600 bg-green-600/5' : 'border-sidebar-border/70 dark:border-sidebar-border'"
                @dragover.prevent="dragOver = section.id"
                @dragleave.self="dragOver = undefined"
                @drop.prevent="dropFiles($event, section.id)"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-medium">
                        {{ section.title ?? 'Not in a chapter' }}
                        <span class="text-muted-foreground text-sm font-normal">({{ section.items.length }})</span>
                    </h3>
                    <div class="flex flex-wrap items-center gap-1">
                        <Button v-if="section.items.length" size="sm" variant="ghost" @click="toggleAll(section)">
                            {{ allSelected(section) ? 'Clear selection' : 'Select all' }}
                        </Button>
                        <template v-if="section.id !== null">
                            <Button
                                size="icon"
                                variant="ghost"
                                :disabled="section.id === chapters[0].id"
                                :aria-label="`Move ${section.title} up`"
                                @click="moveChapter(section, -1)"
                                ><ArrowUp class="size-4"
                            /></Button>
                            <Button
                                size="icon"
                                variant="ghost"
                                :disabled="section.id === chapters[chapters.length - 1].id"
                                :aria-label="`Move ${section.title} down`"
                                @click="moveChapter(section, 1)"
                                ><ArrowDown class="size-4"
                            /></Button>
                            <Button size="icon" variant="ghost" :aria-label="`Rename ${section.title}`" @click="openChapter(section)"
                                ><Pencil class="size-4"
                            /></Button>
                            <Button size="icon" variant="ghost" :aria-label="`Remove ${section.title}`" @click="deleteChapter(section)"
                                ><Trash2 class="size-4"
                            /></Button>
                        </template>
                        <Button size="sm" variant="outline" @click="chooseFiles(section.id)"><Upload class="size-4" /> Upload</Button>
                    </div>
                </div>

                <p v-if="!section.items.length" class="text-muted-foreground py-8 text-center text-sm">
                    Drop photos and videos here, or choose Upload.
                </p>
                <ul v-else class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(8rem,1fr))] gap-2">
                    <li v-for="item in section.items" :key="item.id">
                        <label
                            class="bg-muted relative block aspect-square cursor-pointer overflow-hidden rounded-md has-checked:ring-3 has-checked:ring-green-600 has-focus-visible:ring-3 has-focus-visible:ring-blue-500"
                            :title="item.name"
                        >
                            <img v-if="item.thumb_url" :src="item.thumb_url" :alt="item.name" loading="lazy" class="size-full object-cover" />
                            <template v-else>
                                <video :src="`${item.view_url}#t=0.1`" preload="metadata" muted playsinline class="size-full object-cover" />
                                <Play class="absolute right-2 bottom-2 size-5 fill-white text-white drop-shadow" />
                            </template>
                            <input
                                type="checkbox"
                                class="absolute top-2 left-2 size-4 accent-green-600"
                                :checked="selected.has(item.id)"
                                :aria-label="`Select ${item.name}`"
                                @change="toggle(item)"
                            />
                        </label>
                    </li>
                </ul>
            </section>

            <Button variant="outline" class="self-start" @click="openChapter(null)">Add chapter</Button>

            <!-- Actions for the selection -->
            <div
                v-if="selected.size"
                class="bg-background border-sidebar-border sticky bottom-4 flex flex-wrap items-center gap-3 self-center rounded-xl border px-4 py-3 shadow-lg"
            >
                <span class="text-sm font-medium">{{ selected.size }} selected</span>
                <select
                    aria-label="Move selected files to a chapter"
                    class="border-input bg-background h-8 max-w-48 rounded-md border px-2 text-sm"
                    @change="moveSelected"
                >
                    <option value="" selected disabled>Move to…</option>
                    <option value="none">Not in a chapter</option>
                    <option v-for="chapter in chapters" :key="chapter.id!" :value="chapter.id">{{ chapter.title }}</option>
                </select>
                <Button size="sm" variant="destructive" @click="deleteSelected">Delete</Button>
                <Button size="sm" variant="ghost" @click="selected.clear()">Clear</Button>
            </div>
        </div>

        <Dialog v-model:open="showEdit">
            <DialogContent>
                <form class="space-y-4" @submit.prevent="saveEdit">
                    <DialogHeader>
                        <DialogTitle>Edit details</DialogTitle>
                        <DialogDescription>The share link stays the same.</DialogDescription>
                    </DialogHeader>
                    <div class="space-y-2">
                        <Label for="edit-title">Title</Label>
                        <Input id="edit-title" v-model="editForm.title" required maxlength="255" />
                        <InputError :message="editForm.errors.title" />
                    </div>
                    <div class="space-y-2">
                        <Label for="edit-date">Event date (optional)</Label>
                        <Input id="edit-date" v-model="editForm.event_date" type="date" />
                        <InputError :message="editForm.errors.event_date" />
                    </div>
                    <div class="space-y-2">
                        <Label for="edit-description">Message to viewers (optional)</Label>
                        <textarea
                            id="edit-description"
                            v-model="editForm.description"
                            rows="3"
                            maxlength="2000"
                            class="border-input bg-background focus-visible:ring-ring w-full rounded-md border px-3 py-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-hidden"
                        />
                        <InputError :message="editForm.errors.description" />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showEdit = false">Cancel</Button>
                        <Button type="submit" :disabled="editForm.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="showChapter">
            <DialogContent>
                <form class="space-y-4" @submit.prevent="saveChapter">
                    <DialogHeader>
                        <DialogTitle>{{ editingChapter ? 'Rename chapter' : 'Add chapter' }}</DialogTitle>
                        <DialogDescription>Chapters split the gallery into sections, such as “Ceremony” and “Reception”.</DialogDescription>
                    </DialogHeader>
                    <div class="space-y-2">
                        <Label for="chapter-title">Title</Label>
                        <Input id="chapter-title" v-model="chapterForm.title" required maxlength="255" />
                        <InputError :message="chapterForm.errors.title" />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showChapter = false">Cancel</Button>
                        <Button type="submit" :disabled="chapterForm.processing">{{ editingChapter ? 'Save' : 'Add chapter' }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!confirming" @update:open="closeConfirm">
            <DialogContent v-if="confirming">
                <DialogHeader>
                    <DialogTitle>{{ confirming.title }}</DialogTitle>
                    <DialogDescription>{{ confirming.text }}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="closeConfirm">Cancel</Button>
                    <Button variant="destructive" @click="confirming.run()">{{ confirming.action }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
