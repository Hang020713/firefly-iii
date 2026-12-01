<?php

declare(strict_types=1);

namespace Tests\integration\Api\Models\ExpenseShare;

use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\TransactionType;
use FireflyIII\Services\ExpenseShare\StoreRuleRunnerInterface;

final class RuleChangesTransactionType implements StoreRuleRunnerInterface
{
    public function apply(TransactionGroup $group): void
    {
        $deposit                      = TransactionType::query()->where('type', 'Deposit')->firstOrFail();
        $journal                      = $group->transactionJournals()->firstOrFail();
        $journal->transaction_type_id = $deposit->id;
        $journal->save();
    }
}
