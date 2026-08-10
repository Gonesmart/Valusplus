<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an eSIM plan cannot be purchased, provider rejected it at
 * validation, or the provisioning call failed. When thrown AFTER a wallet
 * debit, that debit has already been refunded in full before the throw (same
 * contract as NoProviderAvailableException). Callers surface a neutral,
 * provider-masked "temporarily unavailable" message.
 */
class EsimUnavailableException extends RuntimeException {}
