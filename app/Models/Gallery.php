<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Gallery extends Model
{
    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [];

    protected $casts = [
        'event_date' => 'date:Y-m-d',
        'is_published' => 'boolean',
    ];

    protected static function booted(): void
    {
        // The random part keeps the share link from being guessed.
        static::creating(function (Gallery $gallery) {
            $gallery->slug ??= ltrim(Str::limit(Str::slug($gallery->title), 60, '').'-'.Str::lower(Str::random(12)), '-');
        });
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(GalleryChapter::class)->orderBy('position')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GalleryItem::class);
    }

    public function directory(): string
    {
        return "galleries/{$this->id}";
    }

    /**
     * The gallery's items grouped into chapters, in display order. Items without a chapter come first.
     *
     * @return array<int, array{id: int|null, title: string|null, items: \Illuminate\Support\Collection<int, GalleryItem>}>
     */
    public function sections(): array
    {
        // Cameras number files in shooting order, so a natural sort by name follows the event.
        $items = $this->items()->orderBy('id')->get()
            ->sortBy('original_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy(fn (GalleryItem $item) => $item->gallery_chapter_id ?? 0);

        $sections = [['id' => null, 'title' => null, 'items' => $items->get(0, collect())->values()]];

        foreach ($this->chapters()->get() as $chapter) {
            $sections[] = ['id' => $chapter->id, 'title' => $chapter->title, 'items' => $items->get($chapter->id, collect())->values()];
        }

        return $sections;
    }
}
