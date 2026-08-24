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
 * Sent to an applicant when an admin approves their vendor application and they
 * are granted seller access. Renders through the shared emails.template with
 * copy from the admin-editable EmailTemplates.
 */
class VendorApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    private const KEY = 'vendor_approved';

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
            'actionUrl' => route('vendor.dashboard'),
        ]);
    }

    /** @return array<string, string> */
    private function data(): array
    {
        return [
            'name' => $this->application->user?->name ?: ($this->application->display_name ?: 'there'),
            'store_name' => (string) $this->application->display_name,
            'app_name' => (string) config('app.name'),
        ];
    }
}
