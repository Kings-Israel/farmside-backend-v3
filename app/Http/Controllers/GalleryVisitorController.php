<?php

namespace App\Http\Controllers;

use App\Mail\GalleryLoginLink;
use App\Models\Gallery;
use App\Models\GalleryVisitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Passwordless sign-in for gallery visitors: opening the emailed link confirms the address and signs them in.
 */
class GalleryVisitorController extends Controller
{
    public const LINK_MINUTES = 60;

    public function sendLink(Request $request, Gallery $gallery)
    {
        abort_unless($gallery->is_published, 404);

        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $visitor = GalleryVisitor::firstOrCreate(['email' => Str::lower($validated['email'])]);

        // The link works until it expires, not just once, because some mail scanners open links before people do.
        $url = URL::temporarySignedRoute('gallery.verify', now()->addMinutes(self::LINK_MINUTES), [$gallery, $visitor]);

        try {
            Mail::to($visitor->email)->send(new GalleryLoginLink($gallery->title, $url, self::LINK_MINUTES));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['email' => 'We could not send the email. Please try again in a few minutes.']);
        }

        return back();
    }

    public function verify(Request $request, Gallery $gallery, GalleryVisitor $visitor)
    {
        if (! $request->hasValidSignature()) {
            return to_route('gallery.show', [$gallery, 'signin' => 1])->with('gallery_link_expired', true);
        }

        if (! $visitor->email_verified_at) {
            $visitor->forceFill(['email_verified_at' => now()])->save();
        }

        Auth::guard('visitor')->login($visitor, remember: true);

        return to_route('gallery.show', $gallery)->with('gallery_signed_in', true);
    }

    public function logout(Gallery $gallery)
    {
        Auth::guard('visitor')->logout();

        return to_route('gallery.show', $gallery);
    }
}
