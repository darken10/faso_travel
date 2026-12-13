<?php

namespace App\Mail;

use App\Models\Compagnie\Compagnie;
use App\Models\Edition\Edition;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EditionMail extends Mailable
{
    /** @param array<string, string> $resume */
    public function __construct(
        public Edition $edition,
        public Compagnie $compagnie,
        public array $resume,
        private readonly string $pdf,
        public string $lien,
        public string $destinataire,
        public ?string $auteur,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->edition->titre} {$this->edition->reference}, {$this->compagnie->name}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.edition');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->edition->reference.'.pdf')->withMime('application/pdf')];
    }
}
