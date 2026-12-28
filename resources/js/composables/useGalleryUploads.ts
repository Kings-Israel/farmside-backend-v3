import { router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

export interface GalleryUpload {
    id: string;
    file: File;
    chapterId: number | null;
    sent: number;
    status: 'waiting' | 'uploading' | 'done' | 'failed';
    error: string;
}

const FILES_AT_ONCE = 3;
const TRIES_PER_CHUNK = 4;

class UploadError extends Error {}

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

// crypto.randomUUID only exists on https pages, and local sites are often plain http.
const uuid = () => {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    return Array.from(bytes, (byte, index) => ([4, 6, 8, 10].includes(index) ? '-' : '') + byte.toString(16).padStart(2, '0')).join('');
};

const csrfToken = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

/**
 * Uploads files to a gallery in pieces, a few files at a time.
 */
export function useGalleryUploads(galleryId: number, chunkSize: number) {
    const uploads = ref<GalleryUpload[]>([]);
    const aborter = new AbortController();
    let running = 0;

    const active = computed(() => uploads.value.some((upload) => upload.status === 'waiting' || upload.status === 'uploading'));
    const failed = computed(() => uploads.value.filter((upload) => upload.status === 'failed'));
    const doneCount = computed(() => uploads.value.filter((upload) => upload.status === 'done').length);
    const progress = computed(() => {
        const counted = uploads.value.filter((upload) => upload.status !== 'failed');
        const total = counted.reduce((sum, upload) => sum + upload.file.size, 0);
        return total ? Math.round((counted.reduce((sum, upload) => sum + upload.sent, 0) / total) * 100) : 0;
    });

    const sendChunk = async (upload: GalleryUpload): Promise<{ received: number; done?: boolean }> => {
        for (let attempt = 1; ; attempt++) {
            const body = new FormData();
            body.append('upload_id', upload.id);
            body.append('name', upload.file.name);
            body.append('size', String(upload.file.size));
            body.append('offset', String(upload.sent));
            if (upload.chapterId) {
                body.append('chapter_id', String(upload.chapterId));
            }
            body.append('chunk', upload.file.slice(upload.sent, upload.sent + chunkSize), 'chunk');

            let response: Response | null = null;
            try {
                response = await fetch(`/galleries/${galleryId}/uploads`, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() },
                    body,
                    signal: aborter.signal,
                });
            } catch (error) {
                if (aborter.signal.aborted) {
                    throw error;
                }
            }

            if (response?.ok) {
                return response.json();
            }

            // The server has a different amount than we thought, so carry on from there.
            if (response?.status === 409) {
                const { received } = await response.json();
                if (received < upload.file.size && attempt < TRIES_PER_CHUNK) {
                    return { received };
                }
            }

            if (response?.status === 401 || response?.status === 419) {
                throw new UploadError('You have been logged out. Reload the page and log in again.');
            }

            const canRetry = !response || response.status === 429 || response.status >= 500;
            if (!canRetry || attempt >= TRIES_PER_CHUNK) {
                const message = response && response.status !== 500 ? (await response.json().catch(() => null))?.message : null;
                throw new UploadError(message || (response ? 'The server could not process this file.' : 'The connection was lost.'));
            }

            await wait(1000 * 2 ** attempt);
        }
    };

    const run = async (upload: GalleryUpload) => {
        upload.status = 'uploading';

        try {
            if (!upload.file.size) {
                throw new UploadError('This file is empty.');
            }

            for (let done = false; !done; ) {
                const result = await sendChunk(upload);
                upload.sent = result.received;
                done = result.done ?? false;
            }
            upload.status = 'done';
        } catch (error) {
            upload.status = 'failed';
            upload.error = error instanceof UploadError ? error.message : 'The upload failed.';
        }
    };

    const next = () => {
        while (running < FILES_AT_ONCE && !aborter.signal.aborted) {
            const upload = uploads.value.find((candidate) => candidate.status === 'waiting');
            if (!upload) {
                break;
            }

            running++;
            run(upload).finally(() => {
                running--;
                next();
                if (!running && !aborter.signal.aborted) {
                    router.reload({ only: ['sections'] });
                }
            });
        }
    };

    const add = (files: Iterable<File>, chapterId: number | null) => {
        if (!active.value) {
            uploads.value = uploads.value.filter((upload) => upload.status === 'failed');
        }

        uploads.value.push(...Array.from(files, (file): GalleryUpload => ({ id: uuid(), file, chapterId, sent: 0, status: 'waiting', error: '' })));
        next();
    };

    const retryFailed = () => {
        failed.value.forEach((upload) => Object.assign(upload, { id: uuid(), sent: 0, status: 'waiting', error: '' }));
        next();
    };

    const dismiss = () => {
        uploads.value = [];
    };

    // Leaving the page stops the uploads, so check first.
    const warnOnClose = (event: BeforeUnloadEvent) => {
        if (active.value) {
            event.preventDefault();
        }
    };
    let stopListening = () => {};

    onMounted(() => {
        window.addEventListener('beforeunload', warnOnClose);
        stopListening = router.on('before', (event) => {
            const { url, method } = event.detail.visit;
            if (active.value && method === 'get' && url.pathname !== window.location.pathname) {
                return confirm('Files are still uploading. Leave this page and stop the uploads?');
            }
        });
    });

    onUnmounted(() => {
        window.removeEventListener('beforeunload', warnOnClose);
        stopListening();
        aborter.abort();
    });

    return { uploads, active, failed, doneCount, progress, add, retryFailed, dismiss };
}
