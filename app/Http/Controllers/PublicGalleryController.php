<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\GalleryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * The page behind a gallery's share link. Anyone with the link can look; downloading needs a confirmed email.
 */
class PublicGalleryController extends Controller
{
    public function show(Request $request, Gallery $gallery)
    {
        $this->ensureVisible($gallery);

        $sections = collect($gallery->sections())
            ->filter(fn (array $section) => $section['items']->isNotEmpty())
            ->map(fn (array $section) => [
                ...$section,
                'items' => $section['items']->map(fn (GalleryItem $item) => $item->toDisplay($gallery)),
            ])
            ->values();

        return Inertia::render('galleries/Public', [
            'gallery' => [
                ...$gallery->only(['title', 'slug', 'description', 'is_published']),
                'event_date' => $gallery->event_date?->toDateString(),
            ],
            'sections' => $sections,
            'canDownload' => $this->canDownload(),
            'visitorEmail' => Auth::guard('visitor')->user()?->email,
            'askToSignIn' => $request->boolean('signin') && ! $this->canDownload(),
            'linkExpired' => (bool) $request->session()->get('gallery_link_expired'),
            'justSignedIn' => (bool) $request->session()->get('gallery_signed_in'),
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Serve a photo's thumbnail or preview, or a video for playing. Photo originals are only given out as downloads.
     */
    public function media(Gallery $gallery, GalleryItem $item, string $size)
    {
        $this->ensureVisible($gallery);
        abort_unless($item->isVideo() === ($size === 'video'), 404);

        $path = Storage::disk('local')->path($item->isVideo() ? $item->originalPath() : "{$item->directory()}/{$size}.jpg");
        abort_unless(is_file($path), 404);
        set_time_limit(0);

        return response()->file($path, [
            'Content-Type' => $item->isVideo() ? $item->mime_type : 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(Gallery $gallery, GalleryItem $item)
    {
        $this->ensureVisible($gallery);

        if (! $this->canDownload()) {
            return $this->signInFirst($gallery);
        }

        set_time_limit(0);

        return response()->download(Storage::disk('local')->path($item->originalPath()), $item->original_name);
    }

    /**
     * Download the whole gallery, or one chapter, as a zip that is built while it is being sent.
     */
    public function downloadAll(Request $request, Gallery $gallery)
    {
        $this->ensureVisible($gallery);

        if (! $this->canDownload()) {
            return $this->signInFirst($gallery);
        }

        $sections = collect($gallery->sections())->filter(fn (array $section) => $section['items']->isNotEmpty());
        $name = $gallery->title;

        if ($request->filled('chapter')) {
            $sections = $sections->where('id', $request->integer('chapter'));
            $name .= ' - '.($sections->first()['title'] ?? '');
        }

        abort_if($sections->isEmpty(), 404);

        $files = $this->zipEntries($sections->all(), $request->filled('chapter'));

        return response()->streamDownload(function () use ($files) {
            set_time_limit(0);

            // Photos and videos are already compressed. Writing sizes up front keeps older unzip tools happy.
            $zip = new ZipStream(
                defaultCompressionMethod: CompressionMethod::STORE,
                defaultEnableZeroHeader: false,
                sendHttpHeaders: false,
                flushOutput: true,
            );

            foreach ($files as $entry => $path) {
                $zip->addFileFromPath($entry, $path);
            }

            $zip->finish();
        }, $this->safeFileName($name).'.zip', [
            'Content-Type' => 'application/zip',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Map the name of each file in the zip to its path on disk, with a folder for each chapter.
     *
     * @return array<string, string>
     */
    private function zipEntries(array $sections, bool $singleChapter): array
    {
        $files = [];
        $taken = [];
        $number = 0;

        foreach ($sections as $section) {
            // Numbered, so that folders sort in chapter order and two chapters can share a title.
            $folder = $singleChapter || ! $section['id'] ? '' : sprintf('%02d ', ++$number).$this->safeFileName($section['title']).'/';

            foreach ($section['items'] as $item) {
                $path = Storage::disk('local')->path($item->originalPath());

                if (! is_file($path)) {
                    continue;
                }

                $name = $this->safeFileName(pathinfo($item->original_name, PATHINFO_FILENAME));
                $entry = "{$folder}{$name}.{$item->extension}";

                for ($copy = 2; isset($taken[Str::lower($entry)]); $copy++) {
                    $entry = "{$folder}{$name} ({$copy}).{$item->extension}";
                }

                $taken[Str::lower($entry)] = true;
                $files[$entry] = $path;
            }
        }

        return $files;
    }

    private function safeFileName(string $name): string
    {
        return trim(preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]+/', ' ', $name), ' .') ?: 'Gallery';
    }

    /**
     * Unpublished galleries can only be previewed from the dashboard.
     */
    private function ensureVisible(Gallery $gallery): void
    {
        abort_unless($gallery->is_published || Auth::guard('web')->check(), 404);
    }

    private function canDownload(): bool
    {
        return Auth::guard('visitor')->check() || Auth::guard('web')->check();
    }

    private function signInFirst(Gallery $gallery)
    {
        return to_route('gallery.show', [$gallery, 'signin' => 1]);
    }
}
