<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Controllers\Models\ExpenseShare;

use FireflyIII\Api\V1\Controllers\Controller;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Services\ExpenseShare\ExpenseShareInvitationService;
use FireflyIII\Services\ExpenseShare\ExpenseSharePresenter;
use FireflyIII\User;
use Illuminate\Http\JsonResponse;
use Override;

final class GrantController extends Controller
{
    use RendersExpenseShareErrors;

    #[Override]
    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function destroy(int $grant, ExpenseShareInvitationService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $record = $service->revokeGrant($user, $grant);
        } catch (ExpenseShareException $exception) {
            return $this->renderExpenseShareError($exception);
        }

        return response()->json(['data' => ['type' => 'expense-share-grants', 'id' => (string) $record->id, 'attributes' => $presenter->grant($record, (int) $user->id)]])->header('Content-Type', self::CONTENT_TYPE);
    }

    public function index(ExpenseShareInvitationService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $rows = [];
        foreach ($service->visibleGrants($user) as $grant) {
            $rows[] = ['type' => 'expense-share-grants', 'id' => (string) $grant->id, 'attributes' => $presenter->grant($grant, (int) $user->id)];
        }

        return response()->json(['data' => $rows])->header('Content-Type', self::CONTENT_TYPE);
    }
}
