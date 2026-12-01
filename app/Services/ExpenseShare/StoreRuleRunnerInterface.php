<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Models\TransactionGroup;

interface StoreRuleRunnerInterface
{
    public function apply(TransactionGroup $group): void;
}
