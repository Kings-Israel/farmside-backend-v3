<x-mail::message>
# Your photos are ready to download

Use the button below to confirm your email address and download photos and videos from **{{ $galleryTitle }}**.

<x-mail::button :url="$url" color="success">
Open the gallery
</x-mail::button>

This link works for {{ $minutes }} minutes. If you didn't ask for it, you can ignore this email.

Regards,<br>
{{ config('app.name') }}
</x-mail::message>
