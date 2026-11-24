<?php

namespace App\Exceptions;

use RuntimeException;

/** Safe transport failure: never retains the request, credentials, or response body. */
class MarkazApiException extends RuntimeException
{
    public function isRetryable(): bool
    {
        return in_array($this->reason, ['connection_failed', 'request_busy', 'unit_busy', 'local_rate_limit'], true)
            || ($this->reason === 'http_error' && ($this->httpStatus === 429 || $this->httpStatus >= 500));
    }

    public function __construct(
        public readonly string $reason,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct('Markaz API: '.$reason.'.');
    }
}
