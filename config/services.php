<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    // TikTok marketing. Both values are normally set by an admin on the Settings
    // page (pixel_id = plain Setting, events_api_token = encrypted secret); these
    // env entries are only the fallback when no Setting is saved. See
    // App\Services\TikTokEvents and resources/views/partials/tiktok-pixel.
    'tiktok' => [
        'pixel_id' => env('TIKTOK_PIXEL_ID'),
        'events_api_token' => env('TIKTOK_EVENTS_API_TOKEN'),
    ],

    // Snapchat browser pixel. Admin-editable on the Settings page (Setting
    // `snapchat_pixel_id`); this env/default is the fallback when no Setting is
    // saved. See resources/views/partials/snapchat-pixel.
    'snapchat' => [
        'pixel_id' => env('SNAPCHAT_PIXEL_ID', '712dc1ce-5089-483d-b371-497dfe3cf21a'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // LIVE keys, no sandbox exists for either. See the "Provider keys" guardrail
    // in CLAUDE.md before making any real call against these.
    'smspool' => [
        'base_url' => env('SMSPOOL_BASE_URL', 'https://api.smspool.net/'),
        'key' => env('SMSPOOL_API_KEY'),
    ],

    'getatext' => [
        'base_url' => env('GETATEXT_BASE_URL', 'https://getatext.com/api/v1/'),
        'key' => env('GETATEXT_API_KEY'),
    ],

    'daisy' => [
        'base_url' => env('DAISY_BASE_URL', 'https://daisysms.io/stubs/handler_api.php'),
        'key' => env('DAISY_API_KEY'),
    ],

    'hero' => [
        'base_url' => env('HERO_BASE_URL', 'https://hero-sms.com/stubs/handler_api.php'),
        'key' => env('HERO_API_KEY'),
    ],

    // TransactPay (Nigeria), has a real sandbox; safe to test against.
    // Keys are server-side only, never exposed to the front end.
    'transactpay' => [
        'base_url' => env('TRANSACTPAY_BASE_URL', 'https://payment-api-service.transactpay.ai'),
        'public_key' => env('TRANSACTPAY_PUBLIC_KEY'),
        'secret_key' => env('TRANSACTPAY_SECRET_KEY'),
        'encryption_key' => env('TRANSACTPAY_ENCRYPTION_KEY'),
        // When true, the order payload is RSA-encrypted and sent as {"data": ...}
        // with an `encryption: RSA` header. Default off: the redirect/checkout
        // flow posts card data on TransactPay's hosted page, so our order/create
        // carries no card data. Flip on if the sandbox rejects the plaintext body.
        'encrypt_orders' => env('TRANSACTPAY_ENCRYPT_ORDERS', false),
        // Temporary diagnostics: when true, log the (plaintext) request payload,
        // the encryption-key fingerprint, and the raw TransactPay response, for
        // tracing sandbox rejections. Secrets (api-key headers, the raw key) are
        // NEVER logged. Keep OFF except while actively debugging.
        'debug' => env('TRANSACTPAY_DEBUG', false),
    ],

    'nowpayments' => [
        'ipn_secret' => env('NOWPAYMENTS_IPN_SECRET'),
        'api_key' => env('NOWPAYMENTS_API_KEY'),
        'base_url' => env('NOWPAYMENTS_BASE_URL', 'https://api.nowpayments.io'),
        'settlement_currency' => env('NOWPAYMENTS_SETTLEMENT_CURRENCY', 'usdttrc20'),

        // The business floor for a crypto deposit, in USD, independent of
        // any coin's own network minimum. DepositService::initiateCrypto()
        // combines this with the live per-coin minimum from
        // NowPaymentsService::minimumPaymentAmount() and enforces whichever
        // is higher; see DepositService for that resolver.
        'minimum_deposit_usd' => env('NOWPAYMENTS_MINIMUM_DEPOSIT_USD', 15),

        // Gates the entire crypto-deposit FLOW (wallet/crypto/*), not the
        // gateway itself. Off by default so the rail stays unreachable until
        // the NOWPayments webhook + IPN secret are registered in the
        // dashboard; crediting itself is wired (IPN -> creditCrypto, with the
        // admin manual Verify as recovery). Every route in the flow 404s
        // while this is false, see EnsureCryptoDepositsAreEnabled.
        'crypto_deposits_enabled' => env('NOWPAYMENTS_CRYPTO_DEPOSITS_ENABLED', false),

        // The coins toggled ON in the NOWPayments dashboard as of 30 July 2026.
        // Deliberately static, must NEVER be replaced with a live call to
        // GET /v1/currencies: that endpoint has returned an empty list
        // intermittently at HTTP 200 for identical requests minutes apart, so
        // it cannot be trusted as a live source for what we offer customers.
        // Offering a ticker here that has since been toggled OFF in the
        // dashboard means every attempt on it errors, this list and the
        // dashboard must be kept in step by hand.
        'offered_currencies' => [
            'btc' => ['label' => 'Bitcoin', 'network' => 'Bitcoin'],
            'eth' => ['label' => 'Ethereum', 'network' => 'Ethereum'],
            'ltc' => ['label' => 'Litecoin', 'network' => 'Litecoin'],
            'trx' => ['label' => 'TRON', 'network' => 'TRON'],
            'ton' => ['label' => 'Toncoin', 'network' => 'TON'],
            'bnbbsc' => ['label' => 'BNB', 'network' => 'BNB Smart Chain'],
            'usdttrc20' => ['label' => 'USDT', 'network' => 'TRON (TRC-20)'],
            'usdterc20' => ['label' => 'USDT', 'network' => 'Ethereum (ERC-20)'],
            'usdtmatic' => ['label' => 'USDT', 'network' => 'Polygon'],
            'usdtton' => ['label' => 'USDT', 'network' => 'TON'],
        ],
    ],

    // eSIM upstream providers. Keys are entered in the admin Settings page and
    // stored encrypted (Setting::getSecret); these .env values are the fallback
    // and the source for local/CI. NEVER exposed to the browser (server-side
    // adapter calls only). See config/esim.php for the provider registry.
    'esim_access' => [
        'access_code' => env('ESIM_ACCESS_CODE'),
        'secret_key' => env('ESIM_ACCESS_SECRET'),
    ],

    'esim_go' => [
        'api_key' => env('ESIM_GO_API_KEY'),
    ],

];
