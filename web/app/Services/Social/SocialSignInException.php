<?php

namespace App\Services\Social;

use RuntimeException;
use Throwable;

/** A social sign-in that cannot go ahead. The message is safe to show to the person; the code is for clients and logs. */
class SocialSignInException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
