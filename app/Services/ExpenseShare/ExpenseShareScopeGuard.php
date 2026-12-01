<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Enums\AccountTypeEnum;
use FireflyIII\Enums\TransactionTypeEnum;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Models\Account;
use FireflyIII\Models\Transaction;
use FireflyIII\Models\TransactionJournal;

final class ExpenseShareScopeGuard
{
    public function assert(ExpenseShareCheck $check): void
    {
        /** @var null|TransactionJournal $journal */
        $journal            = TransactionJournal::withTrashed()->with(['transactionType', 'transactions.account.accountType'])->find($check->journalId);
        if (!$journal instanceof TransactionJournal || null !== $journal->deleted_at) {
            throw new ExpenseShareException('A rule removed the shared withdrawal, so both entries were rolled back.');
        }
        if ((int) $journal->user_group_id !== (int) $check->userGroup->id) {
            throw new ExpenseShareException('A rule moved the withdrawal out of the authorized administration.');
        }
        if (TransactionTypeEnum::WITHDRAWAL->value !== $journal->transactionType?->type) {
            throw new ExpenseShareException('A rule changed the shared withdrawal to another transaction type.');
        }
        if ((int) $journal->transaction_currency_id !== $check->currencyId) {
            throw new ExpenseShareException('A rule changed the currency of the shared withdrawal.');
        }

        $sourceTransaction  = $this->signedTransaction($journal, false);
        $destination        = $this->signedTransaction($journal, true);
        if (!$sourceTransaction instanceof Transaction || (int) $sourceTransaction->account_id !== (int) $check->source->id) {
            throw new ExpenseShareException('A rule changed the asset account of the shared withdrawal.');
        }
        $actual             = bcadd(ltrim((string) $sourceTransaction->amount, '-'), '0', $check->decimalPlaces);
        if (0 !== bccomp($actual, bcadd($check->amount, '0', $check->decimalPlaces), $check->decimalPlaces)) {
            throw new ExpenseShareException('A rule changed the amount of the shared withdrawal.');
        }
        $destinationAccount = $destination?->account;
        if (!$destinationAccount instanceof Account || (int) $destinationAccount->user_group_id !== (int) $check->userGroup->id) {
            throw new ExpenseShareException('The expense account is not in the same administration as the withdrawal.');
        }
        if (AccountTypeEnum::EXPENSE->value !== $destinationAccount->accountType->type) {
            throw new ExpenseShareException('The shared withdrawal destination is not an expense account.');
        }
    }

    private function signedTransaction(TransactionJournal $journal, bool $positive): ?Transaction
    {
        /** @var Transaction $transaction */
        foreach ($journal->transactions as $transaction) {
            $comparison = bccomp((string) $transaction->amount, '0', 12);
            if ($positive && 1 === $comparison) {
                return $transaction;
            }
            if (!$positive && -1 === $comparison) {
                return $transaction;
            }
        }

        return null;
    }
}
