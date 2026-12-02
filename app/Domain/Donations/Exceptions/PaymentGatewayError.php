<?php

namespace App\Domain\Donations\Exceptions;

use RuntimeException;
use Throwable;

/**
 * The payment provider failed or refused. The message is for logs, not for people.
 */
final class PaymentGatewayError extends RuntimeException
{
    public static function from(Throwable $previous): self
    {
        return new self($previous->getMessage(), 0, $previous);
    }
}
