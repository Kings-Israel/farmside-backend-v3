<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Support\GalleryImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

class OfferController extends Controller
{
    /**
     * The offers to show on the website right now.
     */
    public function live()
    {
        return response()->json(Offer::live()->inDisplayOrder()->get()->map->toPublic());
    }

    public function image(Offer $offer, string $file)
    {
        abort_unless($offer->image_path && basename($offer->image_path) === $file, 404);

        $path = Storage::disk('local')->path($offer->image_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public function index()
    {
        return Inertia::render('offers/Index', [
            'offers' => Offer::inDisplayOrder()->get()->map(fn (Offer $offer) => [
                ...$offer->toPublic(),
                'is_active' => $offer->is_active,
                'status' => $offer->status(),
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $this->save($request, new Offer);

        return back();
    }

    public function update(Request $request, Offer $offer)
    {
        $this->save($request, $offer);

        return back();
    }

    public function destroy(Offer $offer)
    {
        $offer->delete();

        return back();
    }

    private function save(Request $request, Offer $offer): void
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'discount_label' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'button_label' => ['nullable', 'required_with:button_url', 'string', 'max:40'],
            // A page on the website, or a full address elsewhere.
            'button_url' => ['nullable', 'required_with:button_label', 'string', 'max:2048', 'regex:/^(https?:\/\/|\/(?!\/))\S*$/i'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'is_active' => ['required', 'boolean'],
            'is_featured' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
            'remove_image' => ['sometimes', 'boolean'],
        ], [
            'button_label.required_with' => 'Add the text for the button.',
            'button_url.required_with' => 'Add the link the button opens.',
            'button_url.regex' => 'Start the link with https:// or, for a page on the website, with /.',
            'ends_on.after_or_equal' => 'The last day cannot be before the first day.',
        ]);

        $oldImage = $offer->image_path;
        $offer->fill(collect($validated)->except(['image', 'remove_image'])->all());

        if ($request->hasFile('image')) {
            try {
                $image = GalleryImage::make($request->file('image')->getRealPath());
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['image' => $e->getMessage()]);
            }

            $offer->image_path = 'offers/'.Str::lower(Str::random(20)).'.jpg';
            Storage::disk('local')->put($offer->image_path, $image['preview']);
        } elseif ($request->boolean('remove_image')) {
            $offer->image_path = null;
        }

        $offer->save();

        if ($oldImage && $oldImage !== $offer->image_path) {
            Storage::disk('local')->delete($oldImage);
        }
    }
}
