<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The code is in the subject too: often the notification on the phone is all there is to read. */
class CodeMail extends Mailable
{
    public function __construct(public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.' is your '.config('app.name').' code');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.code', with: ['minutes' => EmailCode::MINUTES]);
    }
}
