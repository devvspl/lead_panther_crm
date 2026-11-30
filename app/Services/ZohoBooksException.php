<?php

namespace App\Services;

class ZohoBooksException extends \RuntimeException
{
    public function __construct(string $message = 'Zoho Books request failed. Retry or reconnect the account.', public readonly bool $retryable = false, public readonly int $retryAfter = 60)
    {
        parent::__construct($message);
    }
}
