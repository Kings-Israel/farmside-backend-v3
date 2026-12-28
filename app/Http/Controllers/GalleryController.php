<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Gallery;
use App\Models\GalleryItem;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class GalleryController extends Controller
{
    public function index()
    {
        $galleries = Gallery::query()
            ->withCount([
                'items as photos_count' => fn ($query) => $query->where('type', 'photo'),
                'items as videos_count' => fn ($query) => $query->where('type', 'video'),
            ])
            ->latest('id')
            ->get()
            ->map(fn (Gallery $gallery) => [
                ...$gallery->only(['id', 'title', 'is_published', 'photos_count', 'videos_count']),
                'event_date' => $gallery->event_date?->toDateString(),
                'share_url' => route('gallery.show', $gallery),
            ]);

        return Inertia::render('galleries/Index', [
            'galleries' => $galleries,
            'bookings' => Booking::query()
                ->whereNotNull('confirmed_at')
                ->whereNull('forfeited_at')
                ->orderByDesc('event_date')
                ->get(['id', 'event_name', 'event_date']),
        ]);
    }

    public function store(Request $request)
    {
        $gallery = Gallery::create($request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'event_date' => ['nullable', 'date'],
            'booking_id' => ['nullable', 'integer', 'exists:bookings,id'],
        ]));

        return to_route('galleries.show', $gallery);
    }

    public function show(Gallery $gallery)
    {
        return Inertia::render('galleries/Show', [
            'gallery' => [
                ...$gallery->only(['id', 'title', 'description', 'is_published']),
                'event_date' => $gallery->event_date?->toDateString(),
                'share_url' => route('gallery.show', $gallery),
            ],
            'sections' => collect($gallery->sections())->map(fn (array $section) => [
                ...$section,
                'items' => $section['items']->map(fn (GalleryItem $item) => $item->toDisplay($gallery)),
            ]),
            // Leaves room for the other form fields within PHP's own request limit.
            'chunkSize' => (int) min(8 * 1024 ** 2, UploadedFile::getMaxFilesize() - 64 * 1024),
        ]);
    }

    public function update(Request $request, Gallery $gallery)
    {
        $gallery->update($request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'event_date' => ['sometimes', 'nullable', 'date'],
            'is_published' => ['sometimes', 'boolean'],
        ]));

        return back();
    }

    public function destroy(Gallery $gallery)
    {
        $gallery->delete();
        Storage::disk('local')->deleteDirectory($gallery->directory());

        return to_route('galleries.index');
    }
}
