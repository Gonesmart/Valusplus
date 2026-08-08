<?php

namespace App\Exceptions\Providers;

use RuntimeException;

/**
 * A known SMS-Activate-dialect sentinel error (MAX_PRICE_EXCEEDED, NO_NUMBERS, ...)
 * from Daisy or Hero. A plain RuntimeException subclass on purpose — OrderController /
 * OrderService already catch Throwable and mask the message via
 * Provider::displayName(), so this needs no special-casing to surface as
 * "temporarily unavailable" rather than a silent overspend or a raw stack trace.
 */
class ProviderApiException extends RuntimeException
{
    public function __construct(public readonly string $sentinel, string $message)
    {
        parent::__construct($message);
    }
}
