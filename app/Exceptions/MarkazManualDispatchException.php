<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class MarkazManualDispatchException extends RuntimeException
{
    public function __construct(public readonly int $requestId, Throwable $previous)
    {
        parent::__construct('Manual resync request persisted; queue dispatch failed.', 0, $previous);
    }
}
