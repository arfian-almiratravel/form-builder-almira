<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent once when a Google Sheets connection starts failing, until a later
 * successful sync resets the failure state.
 */
class FormSheetSyncFailedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly int $integrationId,
        public readonly string $connectionName,
        public readonly string $formName,
        public readonly string $spreadsheetUrl,
        public readonly string $errorMessage,
        public readonly string $integrationUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Sinkronisasi Google Sheets gagal: '.$this->connectionName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.form-sheet-sync-failed',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
