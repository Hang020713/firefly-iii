<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use Carbon\Carbon;
use FireflyIII\Enums\AccountTypeEnum;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Exceptions\DuplicateTransactionException;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Exceptions\FireflyException;
use FireflyIII\Models\Account;
use FireflyIII\Models\ExpenseShare;
use FireflyIII\Models\ExpenseShareGrant;
use FireflyIII\Models\TransactionCurrency;
use FireflyIII\Models\UserGroup;
use FireflyIII\Repositories\Account\AccountRepositoryInterface;
use FireflyIII\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ExpenseShareService
{
    public function __construct(private readonly ExpenseShareLedger $ledger) {}

    public function create(User $initiator, array $input): ExpenseShareResult
    {
        $hash    = $this->hash($input);
        $created = false;

        try {
            $share = DB::transaction(function () use ($initiator, $input, $hash, &$created): ExpenseShare {
                /** @var null|ExpenseShare $existing */
                $existing = ExpenseShare::query()
                    ->where('initiator_user_id', $initiator->id)
                    ->where('idempotency_key', $input['idempotency_key'])
                    ->lockForUpdate()
                    ->first()
                ;
                if ($existing instanceof ExpenseShare) {
                    $this->assertSameRequest($existing, $hash);

                    return $existing;
                }

                $context  = $this->authorize($initiator, $input);
                $share    = $this->reserve($initiator, $input, $hash, $context);
                $this->ledger->write($share, $context, $input);
                $created  = true;

                return $share;
            });
        } catch (UniqueConstraintViolationException) {
            $share = $this->replay($initiator, (string) $input['idempotency_key'], $hash);
        } catch (QueryException $exception) {
            if (!$this->isUniqueViolation($exception)) {
                throw $exception;
            }
            $share = $this->replay($initiator, (string) $input['idempotency_key'], $hash);
        } catch (DuplicateTransactionException|FireflyException $exception) {
            throw new ExpenseShareException($exception->getMessage());
        }

        if ($created && ExpenseShare::STATUS_COMPLETED === $share->status) {
            $this->ledger->publish($share);
        }

        return new ExpenseShareResult($share->load('currency'), $created);
    }

    /**
     * Accounts the signed-in user may charge through an active grant.
     * Only the name, currency and grant identifier are returned by the presenter.
     *
     * @return Collection<int, ExpenseShareGrant>
     */
    public function shareableAccounts(User $grantee): Collection
    {
        return ExpenseShareGrant::query()
            ->with(['account.accountType', 'currency'])
            ->where('grantee_user_id', $grantee->id)
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->get()
            ->filter(function (ExpenseShareGrant $grant) use ($grantee): bool {
                try {
                    $this->reloadCounterpartyAccount($grant, $grantee);

                    return true;
                } catch (ExpenseShareException) {
                    return false;
                }
            })
            ->values()
        ;
    }

    private function assertSameRequest(ExpenseShare $existing, string $hash): void
    {
        if (!hash_equals($existing->request_hash, $hash)) {
            throw new ExpenseShareException('This idempotency key was already used with different content.', 409);
        }
        if (ExpenseShare::STATUS_COMPLETED !== $existing->status) {
            throw new ExpenseShareException('This idempotency key is still being processed.', 409);
        }
    }

    /**
     * @return array{grant: ExpenseShareGrant, source: Account, counterparty: Account, currency: TransactionCurrency, initiatorGroup: UserGroup, owner: User, ownerGroup: UserGroup, parts: array{initiator: string, counterparty: string}, date: Carbon, categoryInitiator: null|int, categoryCounterparty: null|int, budgetInitiator: null|int, budgetCounterparty: null|int}
     */
    private function authorize(User $initiator, array $input): array
    {
        /** @var null|UserGroup $initiatorGroup */
        $initiatorGroup = UserGroup::query()->find((int) $initiator->user_group_id);
        if (!$initiatorGroup instanceof UserGroup) {
            throw new ExpenseShareException('The signed-in user has no active administration.');
        }
        if (!$initiator->hasRoleInGroupOrOwner($initiatorGroup, UserRoleEnum::MANAGE_TRANSACTIONS)) {
            throw new ExpenseShareException('You cannot create transactions in the active administration.', 403);
        }

        /** @var null|ExpenseShareGrant $grant */
        $grant          = ExpenseShareGrant::query()->whereKey((int) $input['grant_id'])->lockForUpdate()->first();
        if (!$grant instanceof ExpenseShareGrant || (int) $grant->grantee_user_id !== (int) $initiator->id) {
            throw new ExpenseShareException('No active share grant was found for this user.');
        }
        if (null !== $grant->revoked_at) {
            throw new ExpenseShareException('The share grant has been revoked.');
        }
        if ((int) $grant->grantor_user_id === (int) $initiator->id || (int) $grant->grantor_user_group_id === (int) $initiatorGroup->id) {
            throw new ExpenseShareException('A shared expense needs two different administrations.');
        }

        $source         = $this->lockAssetAccount((int) $input['source_account_id'], $initiatorGroup);
        $counterparty   = $this->reloadCounterpartyAccount($grant, $initiator);
        $currency       = $this->requireSameCurrency($source, $counterparty, $grant);

        try {
            $parts = ExpenseShareAmount::split((string) $input['amount'], (int) $currency->decimal_places);
        } catch (InvalidArgumentException $exception) {
            throw new ExpenseShareException($exception->getMessage());
        }

        $date           = Carbon::parse((string) $input['date']);
        $categoryName   = $this->nullableString($input['category_name'] ?? null);
        $budgetName     = $this->nullableString($input['budget_name'] ?? null);
        $owner          = $this->accountOwner($counterparty);
        $ownerGroup     = $this->accountGroup($counterparty);

        return [
            'grant'                 => $grant,
            'source'                => $source,
            'counterparty'          => $counterparty,
            'currency'              => $currency,
            'initiatorGroup'        => $initiatorGroup,
            'owner'                 => $owner,
            'ownerGroup'            => $ownerGroup,
            'parts'                 => $parts,
            'date'                  => $date,
            'categoryInitiator'     => $this->ledger->categoryId($categoryName, $initiator, $initiatorGroup),
            'categoryCounterparty'  => $this->ledger->categoryId($categoryName, $owner, $ownerGroup),
            'budgetInitiator'       => $this->ledger->budgetId($budgetName, $initiator, $initiatorGroup),
            'budgetCounterparty'    => $this->ledger->budgetId($budgetName, $owner, $ownerGroup),
        ];
    }

    private function accountGroup(Account $account): UserGroup
    {
        /** @var null|UserGroup $group */
        $group = UserGroup::query()->find((int) $account->user_group_id);
        if (!$group instanceof UserGroup) {
            throw new ExpenseShareException('The authorized account has no administration.');
        }

        return $group;
    }

    private function accountOwner(Account $account): User
    {
        /** @var null|User $owner */
        $owner = User::query()->find((int) $account->user_id);
        if (!$owner instanceof User) {
            throw new ExpenseShareException('The authorized account has no owner.');
        }

        return $owner;
    }

    private function hash(array $input): string
    {
        $date    = Carbon::parse((string) $input['date'])->toAtomString();
        $payload = [
            'amount'            => bcadd((string) $input['amount'], '0', 12),
            'budget_name'       => $this->nullableString($input['budget_name'] ?? null) ?? '',
            'category_name'     => $this->nullableString($input['category_name'] ?? null) ?? '',
            'date'              => $date,
            'description'       => (string) $input['description'],
            'destination_name'  => (string) $input['destination_name'],
            'grant_id'          => (int) $input['grant_id'],
            'notes'             => $this->nullableString($input['notes'] ?? null) ?? '',
            'source_account_id' => (int) $input['source_account_id'],
        ];
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $state = (string) ($exception->errorInfo[0] ?? '');

        return in_array($state, ['23000', '23505'], true);
    }

    private function lockAssetAccount(int $accountId, UserGroup $group): Account
    {
        /** @var null|Account $account */
        $account = Account::query()->with('accountType')->whereKey($accountId)->lockForUpdate()->first();
        if (!$account instanceof Account || (int) $account->user_group_id !== (int) $group->id || null !== $account->deleted_at) {
            throw new ExpenseShareException('The source account is not in your active administration.');
        }
        if (true !== $account->active || AccountTypeEnum::ASSET->value !== $account->accountType->type) {
            throw new ExpenseShareException('The source account must be an active asset account.');
        }

        return $account;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }

    private function reloadCounterpartyAccount(ExpenseShareGrant $grant, User $grantee): Account
    {
        if ((int) $grant->grantee_user_id !== (int) $grantee->id || null !== $grant->revoked_at) {
            throw new ExpenseShareException('The share grant is not active.');
        }

        /** @var null|Account $account */
        $account = Account::query()->with('accountType')->whereKey((int) $grant->account_id)->lockForUpdate()->first();
        if (!$account instanceof Account || null !== $account->deleted_at || true !== $account->active) {
            throw new ExpenseShareException('The authorized account is no longer active.');
        }
        if ((int) $account->user_group_id !== (int) $grant->grantor_user_group_id) {
            throw new ExpenseShareException('The authorized account moved to another administration.');
        }
        if (AccountTypeEnum::ASSET->value !== $account->accountType->type) {
            throw new ExpenseShareException('The authorized account is no longer an asset account.');
        }
        $grantor = User::query()->find((int) $grant->grantor_user_id);
        if (!$grantor instanceof User || !$grantor->hasRoleInGroupOrOwner($this->accountGroup($account), UserRoleEnum::MANAGE_TRANSACTIONS)) {
            throw new ExpenseShareException('The account owner can no longer manage that administration.');
        }

        return $account;
    }

    private function replay(User $initiator, string $key, string $hash): ExpenseShare
    {
        return DB::transaction(function () use ($initiator, $key, $hash): ExpenseShare {
            /** @var null|ExpenseShare $existing */
            $existing = ExpenseShare::query()
                ->where('initiator_user_id', $initiator->id)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first()
            ;
            if (!$existing instanceof ExpenseShare) {
                throw new ExpenseShareException('This idempotency key collided with another request. Retry the same request.', 409);
            }
            $this->assertSameRequest($existing, $hash);

            return $existing;
        });
    }

    private function requireCurrency(Account $account): TransactionCurrency
    {
        /** @var AccountRepositoryInterface $repository */
        $repository = app(AccountRepositoryInterface::class);
        $currency   = $repository->getAccountCurrency($account);
        if (!$currency instanceof TransactionCurrency) {
            throw new ExpenseShareException('An asset account in the share has no currency.');
        }

        return $currency;
    }

    private function requireSameCurrency(Account $source, Account $counterparty, ExpenseShareGrant $grant): TransactionCurrency
    {
        $left  = $this->requireCurrency($source);
        $right = $this->requireCurrency($counterparty);
        if ((int) $left->id !== (int) $right->id || (int) $left->id !== (int) $grant->currency_id) {
            throw new ExpenseShareException('Both asset accounts must use the currency authorized on the grant.');
        }

        return $left;
    }

    /**
     * @param array{grant: ExpenseShareGrant, source: Account, counterparty: Account, currency: TransactionCurrency, initiatorGroup: UserGroup, owner: User, ownerGroup: UserGroup, parts: array{initiator: string, counterparty: string}, date: Carbon, categoryInitiator: null|int, categoryCounterparty: null|int, budgetInitiator: null|int, budgetCounterparty: null|int} $context
     */
    private function reserve(User $initiator, array $input, string $hash, array $context): ExpenseShare
    {
        $share                             = new ExpenseShare();
        $share->public_id                  = (string) Str::uuid();
        $share->initiator_user_id          = $initiator->id;
        $share->initiator_user_group_id    = $context['initiatorGroup']->id;
        $share->counterparty_user_id       = (int) $context['counterparty']->user_id;
        $share->counterparty_user_group_id = (int) $context['counterparty']->user_group_id;
        $share->grant_id                   = $context['grant']->id;
        $share->idempotency_key            = (string) $input['idempotency_key'];
        $share->request_hash               = $hash;
        $share->status                     = ExpenseShare::STATUS_PENDING;
        $share->currency_id                = $context['currency']->id;
        $share->total_amount               = bcadd((string) $input['amount'], '0', (int) $context['currency']->decimal_places);
        $share->initiator_amount           = $context['parts']['initiator'];
        $share->counterparty_amount        = $context['parts']['counterparty'];
        $share->initiator_account_id       = $context['source']->id;
        $share->counterparty_account_id    = $context['counterparty']->id;
        $share->transaction_date           = $context['date']->format('Y-m-d H:i:s');
        $share->transaction_timezone       = $context['date']->getTimezone()->getName();
        $share->description                = (string) $input['description'];
        $share->save();

        return $share;
    }
}
