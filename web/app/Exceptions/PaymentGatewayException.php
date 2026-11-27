<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The payment gateway could not be reached, refused the request or is not configured. The message is for logs and the
 * developer panel; users only ever see {@see userMessage()}.
 */
class PaymentGatewayException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $httpStatus = null, public readonly bool $notConfigured = false)
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return $this->notConfigured
            ? 'Online payments are not available right now. Please try again later.'
            : "We couldn't reach the payment service. Please try again in a moment.";
    }
}
