<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Requests\Models\ExpenseShare;

use FireflyIII\Models\UserGroup;
use FireflyIII\User;

trait ConcernsActiveAdministration
{
    public function getUserGroup(): ?UserGroup
    {
        /** @var null|User $user */
        $user = auth()->user();
        if (!$user instanceof User) {
            return null;
        }

        return UserGroup::query()->find((int) $user->user_group_id);
    }
}
