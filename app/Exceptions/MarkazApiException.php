<?php

namespace App\Exceptions;

use RuntimeException;

/** Safe transport failure: never retains the request, credentials, or response body. */
class MarkazApiException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct('Markaz API: '.$reason.'.');
    }
}
