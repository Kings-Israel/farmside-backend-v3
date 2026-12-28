<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\GalleryItem;
use App\Support\GalleryImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class GalleryItemController extends Controller
{
    /** Accepted file types, by the type detected from the file's content. */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/x-m4v' => 'm4v',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    private const MAX_PHOTO_BYTES = 100 * 1024 ** 2;

    private const MAX_FILE_BYTES = 5 * 1024 ** 3;

    /**
     * Receive one piece of a file. Files arrive in pieces so that large videos fit through the
     * server's request size limit and a dropped connection only costs one piece.
     */
    public function upload(Request $request, Gallery $gallery): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_FILE_BYTES],
            'offset' => ['required', 'integer', 'min:0'],
            'chapter_id' => ['nullable', 'integer', Rule::exists('gallery_chapters', 'id')->where('gallery_id', $gallery->id)],
            'chunk' => ['required', 'file', 'max:20480'],
        ], [
            'size.max' => 'This file is too large. The limit is 5 GB.',
        ]);

        $uploadId = Str::lower($validated['upload_id']);
        $size = (int) $validated['size'];

        // The last piece was sent again because its reply got lost.
        if ($gallery->items()->where('upload_id', $uploadId)->exists()) {
            return response()->json(['received' => $size, 'done' => true]);
        }

        $disk = Storage::disk('local');
        $directory = "gallery-uploads/{$gallery->id}";
        $part = "{$directory}/{$uploadId}.part";

        if ((int) $validated['offset'] === 0) {
            $disk->makeDirectory($directory);
            $this->deleteAbandonedUploads($directory);
        }

        $received = $this->append($disk->path($part), $request->file('chunk'), (int) $validated['offset'], $size);

        if ($received === null) {
            clearstatcache();

            return response()->json(['received' => $disk->exists($part) ? $disk->size($part) : 0], 409);
        }

        if ($received < $size) {
            return response()->json(['received' => $received, 'done' => false]);
        }

        try {
            $this->finish($gallery, $uploadId, $part, $validated);
        } catch (RuntimeException $e) {
            $disk->deleteDirectory("{$gallery->directory()}/{$uploadId}");

            // Anything but our own messages is a fault worth logging, not something to show.
            if (get_class($e) !== RuntimeException::class) {
                throw $e;
            }

            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            $disk->delete($part);
        }

        return response()->json(['received' => $size, 'done' => true], 201);
    }

    public function move(Request $request, Gallery $gallery)
    {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['integer'],
            'chapter_id' => ['nullable', 'integer', Rule::exists('gallery_chapters', 'id')->where('gallery_id', $gallery->id)],
        ]);

        $gallery->items()->whereKey($validated['items'])->update(['gallery_chapter_id' => $validated['chapter_id'] ?? null]);

        return back();
    }

    public function destroy(Request $request, Gallery $gallery)
    {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['integer'],
        ]);

        // One at a time, so each item's files are deleted with it.
        $gallery->items()->whereKey($validated['items'])->get()->each->delete();

        return back();
    }

    /**
     * Add a piece to the partial file. Returns the new length, or null if the piece doesn't belong at its end.
     */
    private function append(string $path, UploadedFile $chunk, int $offset, int $size): ?int
    {
        $file = fopen($path, 'cb');
        flock($file, LOCK_EX);

        try {
            if (fstat($file)['size'] !== $offset || $offset + $chunk->getSize() > $size) {
                return null;
            }

            fseek($file, $offset);
            $source = fopen($chunk->getRealPath(), 'rb');
            $written = stream_copy_to_stream($source, $file);
            fclose($source);

            // Most likely a full disk. Drop the partial piece so that it can be sent again.
            if ($written !== $chunk->getSize() || ! fflush($file)) {
                ftruncate($file, $offset);
                abort(507, 'The server has run out of space.');
            }

            return $offset + $written;
        } finally {
            fclose($file);
        }
    }

    /**
     * Check the completed file, make its previews and add it to the gallery.
     */
    private function finish(Gallery $gallery, string $uploadId, string $part, array $validated): GalleryItem
    {
        $disk = Storage::disk('local');
        $path = $disk->path($part);
        $mimeType = $disk->mimeType($part);
        $extension = self::EXTENSIONS[$mimeType] ?? null;

        if (! $extension) {
            throw new RuntimeException('This file type is not supported. Use JPG, PNG, WebP or GIF photos, or MP4, MOV or WebM videos.');
        }

        $item = new GalleryItem([
            'gallery_id' => $gallery->id,
            'gallery_chapter_id' => $validated['chapter_id'] ?? null,
            'upload_id' => $uploadId,
            'type' => str_starts_with($mimeType, 'video/') ? 'video' : 'photo',
            'original_name' => basename(str_replace('\\', '/', $validated['name'])),
            'extension' => $extension,
            'mime_type' => $mimeType,
            'size' => $validated['size'],
        ]);

        if (! $item->isVideo()) {
            if ($item->size > self::MAX_PHOTO_BYTES) {
                throw new RuntimeException('This photo is too large. The limit is 100 MB.');
            }

            $image = GalleryImage::make($path);
            $disk->put("{$item->directory()}/preview.jpg", $image['preview']);
            $disk->put("{$item->directory()}/thumb.jpg", $image['thumb']);
            $item->fill(['width' => $image['width'], 'height' => $image['height']]);
        }

        if (! $disk->move($part, $item->originalPath())) {
            throw new RuntimeException('This file could not be saved. Please try again.');
        }

        $item->save();

        return $item;
    }

    private function deleteAbandonedUploads(string $directory): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->files($directory) as $file) {
            if (now()->subDay()->timestamp > $disk->lastModified($file)) {
                $disk->delete($file);
            }
        }
    }
}
