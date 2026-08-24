<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Admin-editable transactional email templates. Each template has a default
 * subject + body (with {{ placeholders }}); an admin can override either on the
 * Email Templates page, stored as Settings (`email_{key}_subject/_body`). The
 * mailables render through emails.template, so branding stays consistent and a
 * blank/removed override transparently falls back to the default here.
 */
class EmailTemplates
{
    /**
     * @var array<string, array{label:string, description:string, placeholders:array<int,string>, subject:string, body:string, action_text:string}>
     */
    private const TEMPLATES = [
        'product_approved' => [
            'label' => 'Product approved',
            'description' => 'Sent to a vendor when an admin approves their product and it goes live.',
            'placeholders' => ['name', 'product_name', 'app_name'],
            'subject' => 'Your product is approved · {{ product_name }}',
            'body' => "Hi {{ name }},\n\nGood news — an admin reviewed and approved \"{{ product_name }}\". It's now live on the marketplace and available for customers to buy.\n\nMake sure you have accounts in stock so orders are fulfilled instantly.",
            'action_text' => 'View product',
        ],
        'product_rejected' => [
            'label' => 'Product rejected',
            'description' => 'Sent to a vendor when an admin does not approve their product.',
            'placeholders' => ['name', 'product_name', 'reason', 'app_name'],
            'subject' => 'An update on "{{ product_name }}"',
            'body' => "Hi {{ name }},\n\nWe reviewed \"{{ product_name }}\" and it wasn't approved this time.\n\nReason: {{ reason }}\n\nYou can edit it and submit it again for review.",
            'action_text' => 'Edit product',
        ],
        'vendor_approved' => [
            'label' => 'Vendor approved',
            'description' => 'Sent to an applicant when an admin approves their vendor application and they get seller access.',
            'placeholders' => ['name', 'store_name', 'app_name'],
            'subject' => 'You are approved to sell on {{ app_name }}',
            'body' => "Hi {{ name }},\n\nGood news, your vendor application for \"{{ store_name }}\" has been approved. You now have seller access on {{ app_name }}.\n\nYou can head to your vendor dashboard to list products and start selling. Please make sure you only list digital goods you are authorised to resell.",
            'action_text' => 'Go to your vendor dashboard',
        ],
        'vendor_rejected' => [
            'label' => 'Vendor rejected',
            'description' => 'Sent to an applicant when an admin does not approve their vendor application.',
            'placeholders' => ['name', 'store_name', 'reason', 'app_name'],
            'subject' => 'An update on your {{ app_name }} vendor application',
            'body' => "Hi {{ name }},\n\nThank you for applying to sell on {{ app_name }}. We reviewed your application for \"{{ store_name }}\" and it was not approved this time.\n\nReason: {{ reason }}\n\nYou are welcome to address the above and apply again.",
            'action_text' => 'Apply again',
        ],
        'deposit_approved' => [
            'label' => 'Deposit approved (bank transfer)',
            'description' => 'Sent to a customer when an admin approves their manual bank-transfer deposit and their wallet is credited.',
            'placeholders' => ['name', 'amount', 'reference', 'new_balance', 'app_name'],
            'subject' => 'Your wallet has been funded · {{ amount }}',
            'body' => "Hi {{ name }},\n\nGood news, we have confirmed your bank transfer and credited your {{ app_name }} wallet.\n\nAmount funded: {{ amount }}\nReference: {{ reference }}\nNew wallet balance: {{ new_balance }}\n\nYou can now use your balance across the platform. Thank you for your payment.",
            'action_text' => 'View your wallet',
        ],
        'password_reset' => [
            'label' => 'Password reset',
            'description' => 'Sent when a user requests a link to reset their password.',
            'placeholders' => ['name', 'app_name', 'expires'],
            'subject' => 'Reset your {{ app_name }} password',
            'body' => "Hi {{ name }},\n\nWe received a request to reset your password. Click the button below to choose a new one. This link expires in {{ expires }} minutes.\n\nIf you didn't request this, you can safely ignore this email — your password won't change.",
            'action_text' => 'Reset password',
        ],
    ];

    /** @return array<string, array{label:string, description:string, placeholders:array<int,string>, subject:string, body:string, action_text:string}> */
    public static function all(): array
    {
        return self::TEMPLATES;
    }

    public static function exists(string $key): bool
    {
        return isset(self::TEMPLATES[$key]);
    }

    /** The saved-or-default subject, with placeholders filled from $data. */
    public static function subject(string $key, array $data = []): string
    {
        return self::substitute(self::rawSubject($key), $data);
    }

    /** The saved-or-default body, with placeholders filled from $data. */
    public static function body(string $key, array $data = []): string
    {
        return self::substitute(self::rawBody($key), $data);
    }

    /** Raw (un-substituted) subject: the admin override if set, else the default. */
    public static function rawSubject(string $key): string
    {
        $override = trim((string) Setting::get("email_{$key}_subject", ''));

        return $override !== '' ? $override : (self::TEMPLATES[$key]['subject'] ?? '');
    }

    /** Raw (un-substituted) body: the admin override if set, else the default. */
    public static function rawBody(string $key): string
    {
        $override = trim((string) Setting::get("email_{$key}_body", ''));

        return $override !== '' ? $override : (self::TEMPLATES[$key]['body'] ?? '');
    }

    public static function actionText(string $key): string
    {
        return self::TEMPLATES[$key]['action_text'] ?? '';
    }

    /** @return array{subject:string, body:string} the shipped defaults, for "reset to default". */
    public static function defaults(string $key): array
    {
        return [
            'subject' => self::TEMPLATES[$key]['subject'] ?? '',
            'body' => self::TEMPLATES[$key]['body'] ?? '',
        ];
    }

    private static function substitute(string $text, array $data): string
    {
        foreach ($data as $key => $value) {
            $text = str_replace(['{{ '.$key.' }}', '{{'.$key.'}}'], (string) $value, $text);
        }

        return $text;
    }
}
