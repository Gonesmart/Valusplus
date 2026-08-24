<?php

namespace App\Mail;

use App\Models\Deposit;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to a customer when an admin approves their manual bank-transfer deposit
 * and the wallet is credited. Manual rail only, card/crypto deposits credit via
 * a verified webhook, not an admin approval. Renders through the shared
 * emails.template with copy from the admin-editable EmailTemplates.
 */
class DepositApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    private const KEY = 'deposit_approved';

    public function __construct(public Deposit $deposit) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: EmailTemplates::subject(self::KEY, $this->data()));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: [
            'body' => EmailTemplates::body(self::KEY, $this->data()),
            'actionText' => EmailTemplates::actionText(self::KEY),
            'actionUrl' => route('wallet.index'),
        ]);
    }

    /** @return array<string, string> */
    private function data(): array
    {
        return [
            'name' => $this->deposit->user?->name ?: 'there',
            // Manual deposits carry an NGN amount; fall back to USD if it's ever
            // null so the email never shows a blank figure.
            'amount' => $this->deposit->amount_ngn !== null
                ? Money::ngn((float) $this->deposit->amount_ngn)
                : '$'.number_format((float) $this->deposit->amount_usd, 2),
            'reference' => (string) $this->deposit->gateway_reference,
            'new_balance' => Money::ngnFromUsd((float) ($this->deposit->user?->balance ?? 0)),
            'app_name' => (string) config('app.name'),
        ];
    }
}
