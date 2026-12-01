<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Requests\Models\ExpenseShare;

use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Support\Request\ChecksLogin;
use Illuminate\Foundation\Http\FormRequest;

final class AcceptRequest extends FormRequest
{
    use ChecksLogin;
    use ConcernsActiveAdministration {
        ConcernsActiveAdministration::getUserGroup insteadof ChecksLogin;
    }

    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function rules(): array
    {
        return [
            'token'         => 'required|string|size:64',
            'account_id'    => 'required|integer|min:1',
            'user_id'       => 'prohibited',
            'user_group_id' => 'prohibited',
            'owner_id'      => 'prohibited',
        ];
    }
}
