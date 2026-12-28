<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\GalleryChapter;
use Illuminate\Http\Request;

class GalleryChapterController extends Controller
{
    public function store(Request $request, Gallery $gallery)
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:255']]);

        $gallery->chapters()->create([
            ...$validated,
            'position' => ($gallery->chapters()->max('position') ?? 0) + 1,
        ]);

        return back();
    }

    public function update(Request $request, Gallery $gallery, GalleryChapter $chapter)
    {
        $chapter->update($request->validate(['title' => ['required', 'string', 'max:255']]));

        return back();
    }

    /**
     * Save the chapter order, given every chapter id in the order wanted.
     */
    public function reorder(Request $request, Gallery $gallery)
    {
        $validated = $request->validate([
            'chapters' => ['required', 'array'],
            'chapters.*' => ['integer'],
        ]);

        foreach (array_values($validated['chapters']) as $index => $id) {
            $gallery->chapters()->whereKey($id)->update(['position' => $index + 1]);
        }

        return back();
    }

    /**
     * Remove a chapter. Its photos and videos stay in the gallery, outside any chapter.
     */
    public function destroy(Gallery $gallery, GalleryChapter $chapter)
    {
        $chapter->delete();

        return back();
    }
}
