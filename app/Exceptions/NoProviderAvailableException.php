<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by OrderService::purchaseCheapest when no eligible provider could
 * fulfil a unified-catalogue purchase, either none is offered at all, or every
 * one within the protect-margin budget failed/was out of stock. When it is
 * thrown after a debit, that debit has ALREADY been refunded in full before
 * the throw; callers only need to surface a masked "temporarily unavailable"
 * message.
 */
class NoProviderAvailableException extends RuntimeException {}
