<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Requests\Models\ExpenseShare;

use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Support\Request\ChecksLogin;
use Illuminate\Foundation\Http\FormRequest;

final class InviteRequest extends FormRequest
{
    use ChecksLogin;
    use ConcernsActiveAdministration {
        ConcernsActiveAdministration::getUserGroup insteadof ChecksLogin;
    }

    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function rules(): array
    {
        return [
            'email'             => 'required|email|max:255',
            'expires_in_hours'  => 'nullable|integer|min:1|max:720',
            'user_id'           => 'prohibited',
            'user_group_id'     => 'prohibited',
            'owner_id'          => 'prohibited',
        ];
    }
}
