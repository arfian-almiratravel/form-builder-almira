<?php

namespace App\Services;

use RuntimeException;

final class TelegramApiException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
