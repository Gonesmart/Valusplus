<?php

/*
 * Support and social links, surfaced in the sidebar, the account dropdown, and
 * the public footer. Set the real URLs in .env (SUPPORT_*). Any left blank fall
 * back to "#" in the views, so nothing renders a broken placeholder link.
 */
return [
    'telegram' => env('SUPPORT_TELEGRAM_URL', ''),
    'community' => env('SUPPORT_COMMUNITY_URL', ''),
    'channel' => env('SUPPORT_CHANNEL_URL', ''),
    'whatsapp' => env('SUPPORT_WHATSAPP_URL', ''),
    'twitter' => env('SUPPORT_TWITTER_URL', ''),
];
