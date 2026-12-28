<script setup lang="ts">
import GalleryLightbox from '@/components/gallery/GalleryLightbox.vue';
import GallerySignInDialog from '@/components/gallery/GallerySignInDialog.vue';
import { Button } from '@/components/ui/button';
import { type GalleryItem, type GallerySection, formatEventDate } from '@/types/gallery';
import { Head, router } from '@inertiajs/vue3';
import { useElementSize } from '@vueuse/core';
import { Download, Play } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    gallery: { title: string; slug: string; description: string | null; event_date: string | null; is_published: boolean };
    sections: GallerySection[];
    canDownload: boolean;
    visitorEmail: string | null;
    askToSignIn: boolean;
    linkExpired: boolean;
    justSignedIn: boolean;
}>();

const items = computed(() => props.sections.flatMap((section) => section.items));
const chapters = computed(() => props.sections.filter((section) => section.id !== null));

const openIndex = ref<number | null>(null);
const open = (item: GalleryItem) => (openIndex.value = items.value.indexOf(item));

const showSignIn = ref(props.askToSignIn);
watch(
    () => props.canDownload,
    (canDownload) => {
        if (canDownload) {
            showSignIn.value = false;
        }
    },
);

/** Let the download link work as normal, or ask for an email first. */
const download = (event: MouseEvent) => {
    if (!props.canDownload) {
        event.preventDefault();
        openIndex.value = null;
        showSignIn.value = true;
    }
};

const downloadAllUrl = (section?: GallerySection) =>
    route('gallery.download-all', { gallery: props.gallery.slug, ...(section?.id ? { chapter: section.id } : {}) });

const main = ref<HTMLElement | null>(null);
const { width: gridWidth } = useElementSize(main);

const GAP = 8;

/** Size the tiles so that each row fills the width at one height and every photo keeps its shape. */
const tileSizes = computed(() => {
    const sizes = new Map<number, { width: string; height: string }>();
    const width = Math.floor(gridWidth.value) - 1;
    const rowHeight = width < 640 ? 180 : 300;

    for (const section of props.sections) {
        let row: { id: number; ratio: number }[] = [];
        let ratios = 0;

        const closeRow = (maxHeight: number) => {
            const height = Math.min((width - GAP * (row.length - 1)) / ratios, maxHeight);
            row.forEach(({ id, ratio }) => sizes.set(id, { width: `${ratio * height}px`, height: `${height}px` }));
            row = [];
            ratios = 0;
        };

        for (const item of section.items) {
            const ratio = item.width && item.height ? item.width / item.height : 16 / 9;
            row.push({ id: item.id, ratio });
            ratios += ratio;
            if (ratios * rowHeight + GAP * (row.length - 1) >= width) {
                closeRow(Infinity);
            }
        }
        if (row.length) {
            closeRow(rowHeight);
        }
    }

    return sizes;
});
</script>

<template>
    <Head :title="gallery.title" />

    <div class="bg-background text-foreground min-h-screen">
        <p v-if="!gallery.is_published" class="bg-yellow-400 px-4 py-2 text-center text-sm text-black">
            Preview only. Publish this gallery from the dashboard to make its link work for others.
        </p>

        <header class="mx-auto flex max-w-3xl flex-col items-center gap-4 px-4 pt-10 pb-8 text-center">
            <img src="/assets/img/Farmside.png" alt="Farmside Media" class="h-10 w-auto" />
            <div class="space-y-2">
                <h1 class="text-3xl font-semibold text-balance sm:text-4xl">{{ gallery.title }}</h1>
                <p v-if="gallery.event_date" class="text-muted-foreground">{{ formatEventDate(gallery.event_date) }}</p>
            </div>
            <p v-if="gallery.description" class="max-w-prose whitespace-pre-line">{{ gallery.description }}</p>
            <Button v-if="items.length" as-child class="bg-green-700 text-white hover:bg-green-800">
                <a :href="downloadAllUrl()" @click="download"><Download class="size-4" /> Download all</a>
            </Button>
            <p v-if="visitorEmail" class="text-muted-foreground text-sm" role="status">
                {{ justSignedIn ? 'You can download now. ' : '' }}Signed in as {{ visitorEmail }}.
                <button
                    type="button"
                    class="text-foreground underline underline-offset-4"
                    @click="router.post(route('gallery.sign-out', gallery.slug))"
                >
                    Sign out
                </button>
            </p>
        </header>

        <nav
            v-if="chapters.length > 1"
            aria-label="Chapters"
            class="bg-background/95 sticky top-0 z-10 flex gap-6 overflow-x-auto border-y px-4 py-3 text-sm whitespace-nowrap sm:justify-center"
        >
            <a v-for="chapter in chapters" :key="chapter.id!" :href="`#chapter-${chapter.id}`" class="underline-offset-4 hover:underline">{{
                chapter.title
            }}</a>
        </nav>

        <main ref="main" class="space-y-12 px-2 py-6 sm:px-4">
            <p v-if="!items.length" class="text-muted-foreground py-16 text-center">Photos will appear here soon.</p>

            <section v-for="section in sections" :id="`chapter-${section.id ?? 0}`" :key="section.id ?? 0" class="scroll-mt-16">
                <div v-if="section.title" class="mb-4 flex flex-wrap items-center justify-between gap-2 px-2">
                    <h2 class="text-2xl font-semibold mx-auto">{{ section.title }}</h2>
                    <a :href="downloadAllUrl(section)" class="flex items-center gap-2 text-sm underline-offset-4 hover:underline" @click="download">
                        <Download class="size-4" /> <span class="hidden md:block">Download chapter</span>
                    </a>
                </div>
                <ul class="flex flex-wrap gap-2">
                    <li v-for="item in section.items" :key="item.id" :style="tileSizes.get(item.id)" class="group relative overflow-hidden">
                        <button
                            type="button"
                            class="block size-full cursor-zoom-in focus-visible:ring-4 focus-visible:ring-green-600 focus-visible:outline-hidden focus-visible:ring-inset"
                            :aria-label="`${item.type === 'video' ? 'Play' : 'View'} ${item.name}`"
                            @click="open(item)"
                        >
                            <img v-if="item.thumb_url" :src="item.thumb_url" alt="" loading="lazy" class="size-full object-cover rounded-sm md:rounded-lg" />
                            <template v-else>
                                <video :src="`${item.view_url}#t=0.1`" preload="metadata" muted playsinline class="size-full object-cover rounded-sm md:rounded-lg" />
                                <span class="absolute inset-0 m-auto flex size-14 items-center justify-center rounded-full bg-black/60">
                                    <Play class="size-6 fill-white text-white" />
                                </span>
                            </template>
                        </button>
                        <a
                            :href="item.download_url"
                            :aria-label="`Download ${item.name}`"
                            class="absolute right-2 bottom-2 hidden size-9 items-center justify-center rounded-full bg-black/60 text-white group-focus-within:flex group-hover:flex hover:bg-black/80"
                            @click="download"
                        >
                            <Download class="size-4" />
                        </a>
                    </li>
                </ul>
            </section>
        </main>

        <GalleryLightbox v-model:index="openIndex" :items="items" @download="download" />
        <GallerySignInDialog v-model:open="showSignIn" :slug="gallery.slug" :link-expired="linkExpired" />
    </div>
</template>
