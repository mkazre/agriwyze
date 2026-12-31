<?php

namespace App\Mail;

use App\Models\Farm;
use App\Models\User;
use App\Services\Updates;
use App\Support\Instance;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/** A plan, a reminder, a warning or a report about one farm. */
class FarmMail extends Mailable
{
    public function __construct(public Farm $farm, public User $user, public string $kind, public array $data) {}

    /** Works without signing in, for this person, this farm and this kind of email only. */
    private function stop(): string
    {
        return Instance::central(URL::signedRoute('email.stop', ['farm' => $this->farm->id, 'user' => $this->user->id, 'kind' => $this->kind], absolute: false));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->data['subject']);
    }

    public function headers(): Headers
    {
        // The "Unsubscribe" button of Gmail and others.
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->stop().'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    public function content(): Content
    {
        $d = $this->data;

        return new Content(view: 'mail.page', text: 'mail.page-text', with: [
            'title' => $d['title'], 'lines' => $d['lines'], 'blocks' => $d['blocks'], 'link' => Instance::open($this->farm, $d['path']), 'button' => $d['button'], 'code' => null, 'name' => $this->farm->name, 'preview' => $d['lines'][0] ?? ($d['blocks'][0]['rows'][0]['text'] ?? $d['blocks'][0]['text'] ?? ''),
            'why' => 'You get "'.Updates::KINDS[$this->kind][0].'" because you are on the team of '.$this->farm->name.'.', 'choose' => Instance::open($this->farm, '/admin/emails'), 'stop' => $this->stop(),
        ]);
    }
}
