<script setup lang="ts">
import { type GalleryItem } from '@/types/gallery';
import { useEventListener } from '@vueuse/core';
import { ChevronLeft, ChevronRight, Download, X } from 'lucide-vue-next';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed } from 'vue';

const props = defineProps<{ items: GalleryItem[] }>();
const emit = defineEmits<{ download: [event: MouseEvent] }>();
const index = defineModel<number | null>('index', { required: true });

const item = computed(() => (index.value === null ? null : props.items[index.value]));
const neighbours = computed(() =>
    index.value === null ? [] : [props.items[index.value - 1], props.items[index.value + 1]].filter((candidate) => candidate?.type === 'photo'),
);

const step = (by: -1 | 1) => {
    if (index.value !== null && props.items[index.value + by]) {
        index.value += by;
    }
};

useEventListener('keydown', (event: KeyboardEvent) => {
    // Arrow keys seek within a video that has focus.
    if (index.value === null || event.target instanceof HTMLVideoElement) {
        return;
    }
    if (event.key === 'ArrowLeft') {
        step(-1);
    } else if (event.key === 'ArrowRight') {
        step(1);
    }
});

let touchX: number | null = null;
const touchStart = (event: TouchEvent) => {
    touchX = event.touches.length === 1 ? event.touches[0].clientX : null;
};
const touchEnd = (event: TouchEvent) => {
    const moved = touchX === null ? 0 : event.changedTouches[0].clientX - touchX;
    if (Math.abs(moved) > 60) {
        step(moved > 0 ? -1 : 1);
    }
    touchX = null;
};

const buttonClass =
    'flex size-11 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/80 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-hidden';
</script>

<template>
    <DialogRoot :open="item !== null" @update:open="index = null">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/95" />
            <DialogContent v-if="item" class="fixed inset-0 z-50 flex items-center justify-center outline-hidden">
                <DialogTitle class="sr-only">{{ item.name }}</DialogTitle>
                <DialogDescription class="sr-only">{{ index! + 1 }} of {{ items.length }}</DialogDescription>

                <div
                    class="flex size-full items-center justify-center"
                    @touchstart.passive="touchStart"
                    @touchend.passive="touchEnd"
                    @click.self="index = null"
                >
                    <img
                        v-if="item.type === 'photo'"
                        :key="item.id"
                        :src="item.view_url"
                        :alt="item.name"
                        class="max-h-full max-w-full object-contain"
                    />
                    <video v-else :key="`video-${item.id}`" :src="item.view_url" controls autoplay playsinline class="max-h-full max-w-full" />
                </div>
                <link v-for="neighbour in neighbours" :key="neighbour.id" rel="preload" as="image" :href="neighbour.view_url" />

                <span class="absolute top-4 left-4 rounded-full bg-black/50 px-3 py-1 text-sm text-white tabular-nums"
                    >{{ index! + 1 }} / {{ items.length }}</span
                >
                <div class="absolute top-3 right-3 flex gap-2">
                    <a :href="item.download_url" :class="buttonClass" :aria-label="`Download ${item.name}`" @click="emit('download', $event)">
                        <Download class="size-5" />
                    </a>
                    <DialogClose :class="buttonClass" aria-label="Close"><X class="size-5" /></DialogClose>
                </div>
                <button
                    v-if="index! > 0"
                    type="button"
                    :class="buttonClass"
                    class="absolute top-1/2 left-3 -translate-y-1/2"
                    aria-label="Previous"
                    @click="step(-1)"
                >
                    <ChevronLeft class="size-6" />
                </button>
                <button
                    v-if="index! < items.length - 1"
                    type="button"
                    :class="buttonClass"
                    class="absolute top-1/2 right-3 -translate-y-1/2"
                    aria-label="Next"
                    @click="step(1)"
                >
                    <ChevronRight class="size-6" />
                </button>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
