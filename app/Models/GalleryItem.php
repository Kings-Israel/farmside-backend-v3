<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class GalleryItem extends Model
{
    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleted(fn (GalleryItem $item) => Storage::disk('local')->deleteDirectory($item->directory()));
    }

    public function gallery(): BelongsTo
    {
        return $this->belongsTo(Gallery::class);
    }

    public function isVideo(): bool
    {
        return $this->type === 'video';
    }

    public function directory(): string
    {
        return "galleries/{$this->gallery_id}/{$this->upload_id}";
    }

    public function originalPath(): string
    {
        return "{$this->directory()}/original.{$this->extension}";
    }

    /**
     * What the gallery pages need to show this item.
     */
    public function toDisplay(Gallery $gallery): array
    {
        $url = fn (string $size) => route('gallery.media', [$gallery, $this, $size], false);

        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->original_name,
            'width' => $this->width,
            'height' => $this->height,
            'thumb_url' => $this->isVideo() ? null : $url('thumb'),
            'view_url' => $url($this->isVideo() ? 'video' : 'preview'),
            'download_url' => route('gallery.download', [$gallery, $this], false),
        ];
    }
}
