<?php

namespace App\Mail;

use App\Models\MarketplaceProduct;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProductRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    private const KEY = 'product_rejected';

    public function __construct(public MarketplaceProduct $product, public ?string $reason = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: EmailTemplates::subject(self::KEY, $this->data()));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: [
            'body' => EmailTemplates::body(self::KEY, $this->data()),
            'actionText' => EmailTemplates::actionText(self::KEY),
            'actionUrl' => route('vendor.products.show', $this->product),
        ]);
    }

    /** @return array<string, string> */
    private function data(): array
    {
        return [
            'name' => $this->product->vendor?->display_name ?? 'there',
            'product_name' => (string) $this->product->name,
            'reason' => trim((string) $this->reason) !== '' ? (string) $this->reason : 'No reason was provided.',
            'app_name' => (string) config('app.name'),
        ];
    }
}
