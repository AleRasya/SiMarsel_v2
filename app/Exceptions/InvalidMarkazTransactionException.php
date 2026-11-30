<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidMarkazTransactionException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid Markaz transaction: '.$reason.'.');
    }
}
