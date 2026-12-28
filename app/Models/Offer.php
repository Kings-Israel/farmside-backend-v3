<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Offer extends Model
{
    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleted(fn (Offer $offer) => $offer->image_path && Storage::disk('local')->delete($offer->image_path));
    }

    /**
     * Offers the website should show today. Both dates are included.
     */
    public function scopeLive(Builder $query): void
    {
        $today = today()->toDateString();

        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    /** Featured offers first, then the newest. */
    public function scopeInDisplayOrder(Builder $query): void
    {
        $query->orderByDesc('is_featured')->orderByDesc('id');
    }

    /**
     * Whether the offer is live, scheduled, ended or off.
     */
    public function status(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->ends_on?->lt(today()) ?? false => 'ended',
            $this->starts_on?->gt(today()) ?? false => 'scheduled',
            default => 'live',
        };
    }

    /**
     * The offer as the public API gives it out. Documented in docs/offers-frontend-handbook.md.
     */
    public function toPublic(): array
    {
        return [
            ...$this->only(['id', 'title', 'discount_label', 'description', 'terms', 'promo_code', 'button_label', 'button_url']),
            // The file name changes with each new image, so browsers never show an old one.
            'image_url' => $this->image_path ? route('offers.image', [$this, basename($this->image_path)]) : null,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'is_featured' => $this->is_featured,
        ];
    }
}
