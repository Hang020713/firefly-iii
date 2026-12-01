<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Controllers\Models\ExpenseShare;

use FireflyIII\Api\V1\Controllers\Controller;
use FireflyIII\Api\V1\Requests\Models\ExpenseShare\AcceptRequest;
use FireflyIII\Api\V1\Requests\Models\ExpenseShare\InviteRequest;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Services\ExpenseShare\ExpenseShareInvitationService;
use FireflyIII\Services\ExpenseShare\ExpenseSharePresenter;
use FireflyIII\User;
use Illuminate\Http\JsonResponse;
use Override;

final class InvitationController extends Controller
{
    use RendersExpenseShareErrors;

    #[Override]
    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function accept(AcceptRequest $request, int $invitation, ExpenseShareInvitationService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $grant = $service->accept($user, $invitation, (string) $request->input('token'), (int) $request->input('account_id'));
        } catch (ExpenseShareException $exception) {
            return $this->renderExpenseShareError($exception);
        }

        return response()->json(['data' => ['type' => 'expense-share-grants', 'id' => (string) $grant->id, 'attributes' => $presenter->grant($grant, (int) $user->id)]])->header('Content-Type', self::CONTENT_TYPE);
    }

    public function destroy(int $invitation, ExpenseShareInvitationService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $record = $service->revokeInvitation($user, $invitation);
        } catch (ExpenseShareException $exception) {
            return $this->renderExpenseShareError($exception);
        }

        return response()->json(['data' => ['type' => 'expense-share-invitations', 'id' => (string) $record->id, 'attributes' => $presenter->invitation($record, false)]])->header('Content-Type', self::CONTENT_TYPE);
    }

    public function index(ExpenseShareInvitationService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $rows = [];
        foreach ($service->visibleInvitations($user) as $invitation) {
            $includeToken = (int) $invitation->inviter_user_id === (int) $user->id
                || strtolower((string) $user->email) === strtolower($invitation->invitee_email);
            $rows[]       = ['type' => 'expense-share-invitations', 'id' => (string) $invitation->id, 'attributes' => $presenter->invitation($invitation, $includeToken)];
        }

        return response()->json(['data' => $rows])->header('Content-Type', self::CONTENT_TYPE);
    }

    public function store(InviteRequest $request, ExpenseShareInvitationService $service, ExpenseSharePresenter $presenter): JsonResponse
    {
        /** @var User $user */
        $user  = auth()->user();
        $hours = (int) $request->input('expires_in_hours', 168);

        try {
            $invitation = $service->invite($user, (string) $request->input('email'), $hours);
        } catch (ExpenseShareException $exception) {
            return $this->renderExpenseShareError($exception);
        }

        return response()->json(['data' => ['type' => 'expense-share-invitations', 'id' => (string) $invitation->id, 'attributes' => $presenter->invitation($invitation, true)]], 201)->header('Content-Type', self::CONTENT_TYPE);
    }
}
