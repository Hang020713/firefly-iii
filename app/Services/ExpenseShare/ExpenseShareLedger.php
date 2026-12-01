<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use Carbon\Carbon;
use FireflyIII\Enums\TransactionTypeEnum;
use FireflyIII\Events\Model\TransactionGroup\CreatedSingleTransactionGroup;
use FireflyIII\Events\Model\TransactionGroup\TransactionGroupEventFlags;
use FireflyIII\Events\Model\TransactionGroup\TransactionGroupEventObjects;
use FireflyIII\Events\Model\Webhook\WebhookMessagesRequestSending;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Models\Account;
use FireflyIII\Models\Budget;
use FireflyIII\Models\Category;
use FireflyIII\Models\ExpenseShare;
use FireflyIII\Models\ExpenseShareGrant;
use FireflyIII\Models\TransactionCurrency;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\TransactionJournal;
use FireflyIII\Models\UserGroup;
use FireflyIII\User;

final class ExpenseShareLedger
{
    public function __construct(
        private readonly TransactionGroupCreatorInterface $creator,
        private readonly StoreRuleRunnerInterface $rules,
        private readonly ExpenseShareScopeGuard $guard,
    ) {}

    public function budgetId(?string $name, User $user, UserGroup $group): ?int
    {
        if (null === $name) {
            return null;
        }

        /** @var null|Budget $budget */
        $budget = Budget::query()
            ->where('user_id', $user->id)
            ->where('user_group_id', $group->id)
            ->where('name', $name)
            ->first()
        ;
        if (!$budget instanceof Budget) {
            throw new ExpenseShareException(sprintf('Budget "%s" does not exist in one of the administrations.', $name));
        }

        return (int) $budget->id;
    }

    public function categoryId(?string $name, User $user, UserGroup $group): ?int
    {
        if (null === $name) {
            return null;
        }

        /** @var null|Category $category */
        $category = Category::query()
            ->where('user_id', $user->id)
            ->where('user_group_id', $group->id)
            ->where('name', $name)
            ->first()
        ;
        if (!$category instanceof Category) {
            throw new ExpenseShareException(sprintf('Category "%s" does not exist in one of the administrations.', $name));
        }

        return (int) $category->id;
    }

    public function publish(ExpenseShare $share): void
    {
        foreach ([$share->initiator_transaction_group_id, $share->counterparty_transaction_group_id] as $groupId) {
            /** @var null|TransactionGroup $group */
            $group               = TransactionGroup::query()->find($groupId);
            if (!$group instanceof TransactionGroup) {
                continue;
            }
            $flags               = new TransactionGroupEventFlags();
            $flags->applyRules   = false;
            $flags->fireWebhooks = true;
            event(new CreatedSingleTransactionGroup($flags, TransactionGroupEventObjects::collectFromTransactionGroup($group)));
        }
        event(new WebhookMessagesRequestSending());
    }

    /**
     * @param array{grant: ExpenseShareGrant, source: Account, counterparty: Account, currency: TransactionCurrency, initiatorGroup: UserGroup, owner: User, ownerGroup: UserGroup, parts: array{initiator: string, counterparty: string}, date: Carbon, categoryInitiator: null|int, categoryCounterparty: null|int, budgetInitiator: null|int, budgetCounterparty: null|int} $context
     */
    public function write(ExpenseShare $share, array $context, array $input): void
    {
        $notes                                    = $this->nullableString($input['notes'] ?? null);
        $destination                              = (string) $input['destination_name'];
        $description                              = (string) $input['description'];
        $initiator                                = User::query()->findOrFail((int) $share->initiator_user_id);
        // Expense accounts are created with the owner's active administration id.
        // Keep that value on the in-memory user only; do not save the user.
        $context['owner']->user_group_id          = $context['ownerGroup']->id;

        $firstGroup                               = $this->creator->create($initiator, $context['initiatorGroup'], $this->withdrawal(
            $context['source'],
            $context['parts']['initiator'],
            $context['currency'],
            [
                'date'        => $context['date'],
                'description' => $description,
                'destination' => $destination,
                'notes'       => $notes,
                'categoryId'  => $context['categoryInitiator'],
                'budgetId'    => $context['budgetInitiator'],
            ],
        ));
        $secondGroup                              = $this->creator->create($context['owner'], $context['ownerGroup'], $this->withdrawal(
            $context['counterparty'],
            $context['parts']['counterparty'],
            $context['currency'],
            [
                'date'        => $context['date'],
                'description' => $description,
                'destination' => $destination,
                'notes'       => $notes,
                'categoryId'  => $context['categoryCounterparty'],
                'budgetId'    => $context['budgetCounterparty'],
            ],
        ));

        $this->rules->apply($firstGroup);
        $this->rules->apply($secondGroup);
        $firstJournal                             = $this->keepDate($firstGroup, $context['date']);
        $secondJournal                            = $this->keepDate($secondGroup, $context['date']);
        $places                                   = (int) $context['currency']->decimal_places;
        $currencyId                               = (int) $context['currency']->id;
        $this->guard->assert(new ExpenseShareCheck((int) $firstJournal->id, $context['initiatorGroup'], $context['source'], $context['parts']['initiator'], $currencyId, $places));
        $this->guard->assert(new ExpenseShareCheck((int) $secondJournal->id, $context['ownerGroup'], $context['counterparty'], $context['parts']['counterparty'], $currencyId, $places));

        $share->initiator_transaction_group_id    = $firstGroup->id;
        $share->counterparty_transaction_group_id = $secondGroup->id;
        $share->initiator_journal_id              = $firstJournal->id;
        $share->counterparty_journal_id           = $secondJournal->id;
        $share->status                            = ExpenseShare::STATUS_COMPLETED;
        $share->save();
    }

    /**
     * @param array{date: Carbon, description: string, destination: string, notes: null|string, categoryId: null|int, budgetId: null|int} $fields
     */
    private function withdrawal(Account $source, string $amount, TransactionCurrency $currency, array $fields): array
    {
        return [
            'group_title'             => null,
            'apply_rules'             => false,
            'fire_webhooks'           => false,
            'error_if_duplicate_hash' => false,
            'transactions'            => [[
                'type'             => strtolower(TransactionTypeEnum::WITHDRAWAL->value),
                'date'             => $fields['date']->copy(),
                'amount'           => $amount,
                'description'      => $fields['description'],
                'currency_id'      => $currency->id,
                'currency_code'    => null,
                'source_id'        => $source->id,
                'source_name'      => null,
                'destination_id'   => null,
                'destination_name' => $fields['destination'],
                'category_id'      => $fields['categoryId'],
                'category_name'    => null,
                'budget_id'        => $fields['budgetId'],
                'budget_name'      => null,
                'notes'            => $fields['notes'],
                'tags'             => [],
                'foreign_amount'   => null,
                'order'            => 0,
                'reconciled'       => false,
                'batch_submission' => false,
            ]],
        ];
    }

    private function keepDate(TransactionGroup $group, Carbon $date): TransactionJournal
    {
        /** @var null|TransactionJournal $journal */
        $journal          = $group->transactionJournals()->first();
        if (!$journal instanceof TransactionJournal) {
            throw new ExpenseShareException('The transaction journal was not created.');
        }
        $journal->date    = $date->copy();
        $journal->date_tz = $date->getTimezone()->getName();
        $journal->save();

        return $journal;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
