<?php

namespace App\Mail;

use App\Models\MarketplaceProduct;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProductApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public MarketplaceProduct $product) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your product is approved · '.$this->product->name);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.product-approved');
    }
}
