<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\TransactionJournal;
use FireflyIII\Repositories\RuleGroup\RuleGroupRepositoryInterface;
use FireflyIII\TransactionRules\Engine\RuleEngineInterface;

/**
 * Runs the same store-journal rule groups the normal transaction listener uses,
 * inside the caller's database transaction so a rule that leaves the grant can roll back.
 */
final class StoreRuleRunner implements StoreRuleRunnerInterface
{
    public function apply(TransactionGroup $group): void
    {
        $group->load('transactionJournals.user');
        if (0 === $group->transactionJournals->count()) {
            return;
        }

        /** @var TransactionJournal $first */
        $first      = $group->transactionJournals->first();
        $user       = $first->user;

        /** @var RuleGroupRepositoryInterface $repository */
        $repository = app(RuleGroupRepositoryInterface::class);
        $repository->setUser($user);
        $ruleGroups = $repository->getRuleGroupsWithRules('store-journal');

        /** @var RuleEngineInterface $engine */
        $engine     = app(RuleEngineInterface::class);
        $engine->setUser($user);
        $engine->setRuleGroups($ruleGroups);

        /** @var TransactionJournal $journal */
        foreach ($group->transactionJournals as $journal) {
            $engine->removeOperator('journal_id');
            $engine->addOperator(['type' => 'journal_id', 'value' => (int) $journal->id]);
            $engine->fire();
        }
    }
}
