<?php

declare(strict_types=1);

namespace FireflyIII\Exceptions;

use RuntimeException;

final class ExpenseShareException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
