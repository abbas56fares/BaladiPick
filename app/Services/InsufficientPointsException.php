<?php

namespace App\Services;

use RuntimeException;

/**
 * Raised when a debit would take a shop's balance below zero. Carries both
 * numbers so the caller can tell the shop exactly what is missing.
 */
class InsufficientPointsException extends RuntimeException
{
    public function __construct(public readonly int $balance, public readonly int $required)
    {
        parent::__construct(sprintf(
            'This order needs %d point%s and the balance is %d.',
            $required,
            $required === 1 ? '' : 's',
            $balance
        ));
    }

    public function shortfall(): int
    {
        return $this->required - $this->balance;
    }
}
