<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A short email: a title, a few lines and one button. */
class Notice extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $title, public array $lines, public ?string $link = null, public ?string $button = null, public ?string $code = null)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.page', text: 'mail.page-text', with: ['blocks' => [], 'preview' => $this->lines[0] ?? '', 'name' => null, 'why' => null, 'choose' => null, 'stop' => null]);
    }
}
