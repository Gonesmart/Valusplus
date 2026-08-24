<?php

namespace App\Mail;

use App\Models\VendorApplication;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to an applicant when an admin does not approve their vendor application.
 * Includes the admin's note (if any) and points them at the apply page to try
 * again. Renders through the shared emails.template.
 */
class VendorRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    private const KEY = 'vendor_rejected';

    public function __construct(public VendorApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: EmailTemplates::subject(self::KEY, $this->data()));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: [
            'body' => EmailTemplates::body(self::KEY, $this->data()),
            'actionText' => EmailTemplates::actionText(self::KEY),
            'actionUrl' => route('vendor.apply'),
        ]);
    }

    /** @return array<string, string> */
    private function data(): array
    {
        $notes = trim((string) $this->application->admin_notes);

        return [
            'name' => $this->application->user?->name ?: ($this->application->display_name ?: 'there'),
            'store_name' => (string) $this->application->display_name,
            'reason' => $notes !== '' ? $notes : 'No specific reason was provided.',
            'app_name' => (string) config('app.name'),
        ];
    }
}
