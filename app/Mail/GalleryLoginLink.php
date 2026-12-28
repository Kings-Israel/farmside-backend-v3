<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GalleryLoginLink extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $galleryTitle, public string $url, public int $minutes)
    {
        //
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Your link to download from {$this->galleryTitle}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.gallery-login-link',
        );
    }
}
