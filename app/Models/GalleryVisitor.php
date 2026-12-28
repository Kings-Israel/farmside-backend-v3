<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Someone who confirmed their email address to download from a gallery. Has no access to the dashboard.
 */
class GalleryVisitor extends Authenticatable
{
    protected $fillable = [
        'email',
    ];

    protected $hidden = [
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }
}
