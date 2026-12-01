<?php

declare(strict_types=1);

namespace FireflyIII\Http\Controllers;

use FireflyIII\Exceptions\ExpenseShareException;
use FireflyIII\Http\Requests\ExpenseShareAcceptRequest;
use FireflyIII\Http\Requests\ExpenseShareInviteRequest;
use FireflyIII\Http\Requests\ExpenseShareStoreRequest;
use FireflyIII\Services\ExpenseShare\ExpenseShareInvitationService;
use FireflyIII\Services\ExpenseShare\ExpenseShareService;
use FireflyIII\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

final class ExpenseShareController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware(static function ($request, $next) {
            app('view')->share('title', (string) trans('expense_shares.title'));
            app('view')->share('mainTitleIcon', 'bi-people');

            return $next($request);
        });
    }

    public function accept(ExpenseShareAcceptRequest $request, ExpenseShareInvitationService $service): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $service->accept($user, (int) $request->input('invitation_id'), (string) $request->input('token'), (int) $request->input('account_id'));
        } catch (ExpenseShareException $exception) {
            return $this->redirectError($exception);
        }

        return redirect()->route('expense-shares.index')->with('success', (string) trans('expense_shares.accepted'));
    }

    public function index(ExpenseShareInvitationService $invitations, ExpenseShareService $shares): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('expense-shares.index', [
            'invitations' => $invitations->visibleInvitations($user),
            'grants'      => $invitations->visibleGrants($user),
            'accounts'    => $invitations->candidateAccounts($user),
            'shareable'   => $shares->shareableAccounts($user),
            'viewerId'    => (int) $user->id,
            'idempotency' => (string) Str::uuid(),
        ]);
    }

    public function revokeGrant(int $grant, ExpenseShareInvitationService $service): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $service->revokeGrant($user, $grant);
        } catch (ExpenseShareException $exception) {
            return $this->redirectError($exception);
        }

        return redirect()->route('expense-shares.index')->with('success', (string) trans('expense_shares.grant_revoked'));
    }

    public function revokeInvitation(int $invitation, ExpenseShareInvitationService $service): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $service->revokeInvitation($user, $invitation);
        } catch (ExpenseShareException $exception) {
            return $this->redirectError($exception);
        }

        return redirect()->route('expense-shares.index')->with('success', (string) trans('expense_shares.invitation_revoked'));
    }

    public function store(ExpenseShareStoreRequest $request, ExpenseShareService $service): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $service->create($user, $request->validated());
        } catch (ExpenseShareException $exception) {
            return $this->redirectError($exception);
        }

        return redirect()->route('expense-shares.index')->with('success', (string) trans('expense_shares.created'));
    }

    public function storeInvitation(ExpenseShareInviteRequest $request, ExpenseShareInvitationService $service): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $service->invite($user, (string) $request->input('email'), (int) $request->input('expires_in_hours', 168));
        } catch (ExpenseShareException $exception) {
            return $this->redirectError($exception);
        }

        return redirect()->route('expense-shares.index')->with('success', (string) trans('expense_shares.invited'));
    }

    private function redirectError(ExpenseShareException $exception): RedirectResponse
    {
        if (in_array($exception->status, [403, 404, 409], true)) {
            abort($exception->status, $exception->getMessage());
        }

        return redirect()->route('expense-shares.index')->withErrors(['expense_share' => $exception->getMessage()])->withInput();
    }
}
