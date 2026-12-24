<?php

namespace App\Services\PublicApi;

use RuntimeException;

/** A problem the caller can act on, with a code their program can check. */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>  $fields
     */
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422, public readonly array $fields = [])
    {
        parent::__construct($message);
    }
}
