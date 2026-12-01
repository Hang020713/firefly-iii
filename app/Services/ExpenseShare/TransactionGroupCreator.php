<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Factory\TransactionGroupFactory;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\UserGroup;
use FireflyIII\User;

final class TransactionGroupCreator implements TransactionGroupCreatorInterface
{
    public function create(User $user, UserGroup $userGroup, array $data): TransactionGroup
    {
        $data['user']       = $user;
        $data['user_group'] = $userGroup;

        /** @var TransactionGroupFactory $factory */
        $factory            = app(TransactionGroupFactory::class);
        $factory->setUser($user);
        $factory->setUserGroup($userGroup);

        return $factory->create($data);
    }
}
