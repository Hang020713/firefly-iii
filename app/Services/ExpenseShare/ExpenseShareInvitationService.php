<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use Carbon\Carbon;
use FireflyIII\Enums\AccountTypeEnum;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Models\Account;
use FireflyIII\Models\ExpenseShareGrant;
use FireflyIII\Models\ExpenseShareInvitation;
use FireflyIII\Models\TransactionCurrency;
use FireflyIII\Models\UserGroup;
use FireflyIII\Repositories\Account\AccountRepositoryInterface;
use FireflyIII\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ExpenseShareInvitationService
{
    public function accept(User $invitee, int $invitationId, string $token, int $accountId): ExpenseShareGrant
    {
        return DB::transaction(function () use ($invitee, $invitationId, $token, $accountId): ExpenseShareGrant {
            /** @var null|ExpenseShareInvitation $invitation */
            $invitation                   = ExpenseShareInvitation::query()->whereKey($invitationId)->lockForUpdate()->first();
            if (!$invitation instanceof ExpenseShareInvitation || !$this->emailMatches($invitee, $invitation)) {
                throw new ExpenseShareException('Invitation not found.', 404);
            }
            if (!hash_equals($invitation->token, $token)) {
                throw new ExpenseShareException('Invitation token does not match.');
            }
            if (null !== $invitation->revoked_at) {
                throw new ExpenseShareException('Invitation was revoked.');
            }
            if (null !== $invitation->accepted_at) {
                throw new ExpenseShareException('Invitation was already accepted.');
            }
            if ($invitation->expires_at->lessThanOrEqualTo(Carbon::now())) {
                throw new ExpenseShareException('Invitation has expired.');
            }

            $account                      = $this->lockOwnAssetAccount($invitee, $accountId);
            $currency                     = $this->requireCurrency($account);
            $existing                     = ExpenseShareGrant::query()
                ->where('grantee_user_id', $invitation->inviter_user_id)
                ->where('account_id', $account->id)
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->first()
            ;
            if ($existing instanceof ExpenseShareGrant) {
                throw new ExpenseShareException('This account is already shared with that user. Revoke the existing grant first.');
            }

            $invitation->accepted_at      = Carbon::now();
            $invitation->save();

            $grant                        = new ExpenseShareGrant();
            $grant->invitation_id         = $invitation->id;
            $grant->grantor_user_id       = $invitee->id;
            $grant->grantor_user_group_id = (int) $account->user_group_id;
            $grant->grantee_user_id       = (int) $invitation->inviter_user_id;
            $grant->grantee_user_group_id = (int) $invitation->inviter_user_group_id;
            $grant->account_id            = $account->id;
            $grant->currency_id           = $currency->id;
            $grant->save();

            return $grant->load(['account', 'currency', 'grantor', 'grantee']);
        });
    }

    /**
     * @return Collection<int, Account>
     */
    public function candidateAccounts(User $user): Collection
    {
        $group = $this->activeGroup($user);

        return Account::query()
            ->with('accountType')
            ->where('user_group_id', $group->id)
            ->where('active', true)
            ->whereHas('accountType', static function ($query): void {
                $query->where('type', AccountTypeEnum::ASSET->value);
            })
            ->orderBy('name')
            ->get()
        ;
    }

    public function invite(User $inviter, string $email, int $hours): ExpenseShareInvitation
    {
        $email                             = strtolower(trim($email));
        $group                             = $this->activeGroup($inviter);
        $this->assertCanManage($inviter, $group);
        if (strtolower((string) $inviter->email) === $email) {
            throw new ExpenseShareException('You cannot invite your own email address.');
        }

        $invitation                        = new ExpenseShareInvitation();
        $invitation->inviter_user_id       = $inviter->id;
        $invitation->inviter_user_group_id = $group->id;
        $invitation->invitee_email         = $email;
        $invitation->token                 = bin2hex(random_bytes(32));
        $invitation->expires_at            = Carbon::now()->addHours($hours);
        $invitation->save();

        return $invitation;
    }

    public function revokeGrant(User $grantor, int $grantId): ExpenseShareGrant
    {
        return DB::transaction(function () use ($grantor, $grantId): ExpenseShareGrant {
            /** @var null|ExpenseShareGrant $grant */
            $grant = ExpenseShareGrant::query()->whereKey($grantId)->lockForUpdate()->first();
            if (!$grant instanceof ExpenseShareGrant || (int) $grant->grantor_user_id !== (int) $grantor->id) {
                throw new ExpenseShareException('Grant not found.', 404);
            }
            if (null === $grant->revoked_at) {
                $grant->revoked_at = Carbon::now();
                $grant->save();
            }

            return $grant->load(['account', 'currency', 'grantor', 'grantee']);
        });
    }

    public function revokeInvitation(User $inviter, int $invitationId): ExpenseShareInvitation
    {
        return DB::transaction(function () use ($inviter, $invitationId): ExpenseShareInvitation {
            /** @var null|ExpenseShareInvitation $invitation */
            $invitation = ExpenseShareInvitation::query()->whereKey($invitationId)->lockForUpdate()->first();
            if (!$invitation instanceof ExpenseShareInvitation || (int) $invitation->inviter_user_id !== (int) $inviter->id) {
                throw new ExpenseShareException('Invitation not found.', 404);
            }
            if (null !== $invitation->accepted_at) {
                throw new ExpenseShareException('Accepted invitations stay on record. Revoke the grant instead.');
            }
            if (null === $invitation->revoked_at) {
                $invitation->revoked_at = Carbon::now();
                $invitation->save();
            }

            return $invitation;
        });
    }

    /**
     * @return Collection<int, ExpenseShareGrant>
     */
    public function visibleGrants(User $user): Collection
    {
        return ExpenseShareGrant::query()
            ->with(['account', 'currency', 'grantor', 'grantee'])
            ->where(static function ($query) use ($user): void {
                $query->where('grantor_user_id', $user->id)->orWhere('grantee_user_id', $user->id);
            })
            ->orderByDesc('id')
            ->get()
        ;
    }

    /**
     * @return Collection<int, ExpenseShareInvitation>
     */
    public function visibleInvitations(User $user): Collection
    {
        $email = strtolower((string) $user->email);

        return ExpenseShareInvitation::query()
            ->where(static function ($query) use ($user, $email): void {
                $query->where('inviter_user_id', $user->id)->orWhereRaw('lower(invitee_email) = ?', [$email]);
            })
            ->orderByDesc('id')
            ->get()
        ;
    }

    private function activeGroup(User $user): UserGroup
    {
        /** @var null|UserGroup $group */
        $group = UserGroup::query()->find((int) $user->user_group_id);
        if (!$group instanceof UserGroup) {
            throw new ExpenseShareException('The signed-in user has no active administration.');
        }

        return $group;
    }

    private function assertCanManage(User $user, UserGroup $group): void
    {
        if (!$user->hasRoleInGroupOrOwner($group, UserRoleEnum::MANAGE_TRANSACTIONS)) {
            throw new ExpenseShareException('You cannot manage transactions in the active administration.', 403);
        }
    }

    private function emailMatches(User $user, ExpenseShareInvitation $invitation): bool
    {
        return strtolower((string) $user->email) === strtolower($invitation->invitee_email);
    }

    private function lockOwnAssetAccount(User $user, int $accountId): Account
    {
        $group   = $this->activeGroup($user);
        $this->assertCanManage($user, $group);

        /** @var null|Account $account */
        $account = Account::query()->with('accountType')->whereKey($accountId)->lockForUpdate()->first();
        if (!$account instanceof Account || (int) $account->user_group_id !== (int) $group->id) {
            throw new ExpenseShareException('Choose an asset account from your own administration.');
        }
        if (true !== $account->active || null !== $account->deleted_at) {
            throw new ExpenseShareException('The selected account is not active.');
        }
        if (AccountTypeEnum::ASSET->value !== $account->accountType->type) {
            throw new ExpenseShareException('Only asset accounts can be authorized for shared expenses.');
        }

        return $account;
    }

    private function requireCurrency(Account $account): TransactionCurrency
    {
        /** @var AccountRepositoryInterface $repository */
        $repository = app(AccountRepositoryInterface::class);
        $currency   = $repository->getAccountCurrency($account);
        if (!$currency instanceof TransactionCurrency) {
            throw new ExpenseShareException('The selected account has no currency.');
        }

        return $currency;
    }
}
