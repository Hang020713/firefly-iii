<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\UserGroup;
use FireflyIII\User;

interface TransactionGroupCreatorInterface
{
    public function create(User $user, UserGroup $userGroup, array $data): TransactionGroup;
}
