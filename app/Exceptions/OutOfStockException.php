<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a marketplace product has no available account to allocate (sold
 * out, paused, or the last item was claimed by a concurrent buyer). No wallet
 * debit has occurred when this is thrown, allocation happens inside the same
 * atomic transaction as the debit.
 */
class OutOfStockException extends RuntimeException {}
