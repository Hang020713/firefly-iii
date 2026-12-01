<?php

declare(strict_types=1);

namespace Tests\integration\Api\Models\ExpenseShare;

use FireflyIII\Exceptions\FireflyException;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\UserGroup;
use FireflyIII\Services\ExpenseShare\TransactionGroupCreator;
use FireflyIII\Services\ExpenseShare\TransactionGroupCreatorInterface;
use FireflyIII\User;

final class SecondJournalFails implements TransactionGroupCreatorInterface
{
    public int $calls = 0;

    public function create(User $user, UserGroup $userGroup, array $data): TransactionGroup
    {
        ++$this->calls;
        if ($this->calls > 1) {
            throw new FireflyException('second journal failed');
        }

        return app(TransactionGroupCreator::class)->create($user, $userGroup, $data);
    }
}
