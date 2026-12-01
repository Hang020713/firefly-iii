<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Controllers\Models\ExpenseShare;

use FireflyIII\Api\V1\Controllers\Controller;
use FireflyIII\Api\V1\Requests\Models\ExpenseShare\StoreRequest;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Services\ExpenseShare\ExpenseSharePresenter;
use FireflyIII\Services\ExpenseShare\ExpenseShareService;
use FireflyIII\User;
use Illuminate\Http\JsonResponse;
use Override;

final class StoreController extends Controller
{
    use RendersExpenseShareErrors;

    #[Override]
    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function accounts(ExpenseShareService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $rows = [];
        foreach ($service->shareableAccounts($user) as $grant) {
            $rows[] = ['type' => 'expense-share-accounts', 'id' => (string) $grant->id, 'attributes' => $presenter->accountOption($grant)];
        }

        return response()->json(['data' => $rows])->header('Content-Type', self::CONTENT_TYPE);
    }

    public function store(StoreRequest $request, ExpenseShareService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user   = auth()->user();

        try {
            $result = $service->create($user, $request->validated());
        } catch (ExpenseShareException $exception) {
            return $this->renderExpenseShareError($exception);
        }

        $status = $result->created ? 201 : 200;

        return response()->json(['data' => ['type' => 'expense-shares', 'id' => (string) $result->share->public_id, 'attributes' => $presenter->share($result->share)]], $status)->header('Content-Type', self::CONTENT_TYPE);
    }
}
