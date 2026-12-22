<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an order needs more raw material than is currently in stock.
 */
class InsufficientStockException extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $insufficient  Rows describing each short material.
     */
    public function __construct(public readonly array $insufficient = [])
    {
        parent::__construct('Insufficient stock for one or more materials.');
    }
}
