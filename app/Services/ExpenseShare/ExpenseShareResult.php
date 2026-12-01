<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Models\ExpenseShare;

final class ExpenseShareResult
{
    public function __construct(
        public readonly ExpenseShare $share,
        public readonly bool $created,
    ) {}
}
