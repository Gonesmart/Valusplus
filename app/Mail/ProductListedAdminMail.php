<?php

namespace App\Mail;

use App\Models\MarketplaceProduct;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProductListedAdminMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public MarketplaceProduct $product) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New product listed · '.$this->product->name,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.product-listed');
    }
}
