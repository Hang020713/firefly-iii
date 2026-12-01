<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Models\Account;
use FireflyIII\Models\UserGroup;

final class ExpenseShareCheck
{
    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        public readonly int $journalId,
        public readonly UserGroup $userGroup,
        public readonly Account $source,
        public readonly string $amount,
        public readonly int $currencyId,
        public readonly int $decimalPlaces,
    ) {}
}
