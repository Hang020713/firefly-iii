<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use Carbon\Carbon;
use FireflyIII\Models\ExpenseShare;
use FireflyIII\Models\ExpenseShareGrant;
use FireflyIII\Models\ExpenseShareInvitation;

final class ExpenseSharePresenter
{
    public function accountOption(ExpenseShareGrant $grant): array
    {
        return [
            'grant_id'         => (int) $grant->id,
            'account_id'       => (int) $grant->account_id,
            'name'             => (string) $grant->account?->name,
            'currency_code'    => (string) $grant->currency?->code,
            'decimal_places'   => (int) $grant->currency?->decimal_places,
        ];
    }

    public function grant(ExpenseShareGrant $grant, int $viewerId): array
    {
        $outgoing = (int) $grant->grantor_user_id === $viewerId;

        return [
            'id'              => (int) $grant->id,
            'direction'       => $outgoing ? 'granted' : 'received',
            'status'          => null === $grant->revoked_at ? 'active' : 'revoked',
            'grantor_email'   => (string) $grant->grantor?->email,
            'grantee_email'   => (string) $grant->grantee?->email,
            'account_name'    => (string) $grant->account?->name,
            'currency_code'   => (string) $grant->currency?->code,
            'revoked_at'      => $grant->revoked_at?->toAtomString(),
        ];
    }

    public function invitation(ExpenseShareInvitation $invitation, bool $includeToken): array
    {
        $data = [
            'id'            => (int) $invitation->id,
            'invitee_email' => $invitation->invitee_email,
            'expires_at'    => $invitation->expires_at->toAtomString(),
            'accepted_at'   => $invitation->accepted_at?->toAtomString(),
            'revoked_at'    => $invitation->revoked_at?->toAtomString(),
            'status'        => $this->invitationStatus($invitation),
        ];
        if ($includeToken && null === $invitation->accepted_at && null === $invitation->revoked_at) {
            $data['token'] = $invitation->token;
        }

        return $data;
    }

    public function share(ExpenseShare $share): array
    {
        return [
            'id'                                => (string) $share->public_id,
            'grant_id'                          => (int) $share->grant_id,
            'idempotency_key'                   => $share->idempotency_key,
            'currency_code'                     => (string) $share->currency?->code,
            'total_amount'                      => $share->total_amount,
            'initiator_amount'                  => $share->initiator_amount,
            'counterparty_amount'               => $share->counterparty_amount,
            'description'                       => $share->description,
            'date'                              => Carbon::parse((string) $share->getRawOriginal('transaction_date'))->format('Y-m-d H:i:s'),
            'timezone'                          => $share->transaction_timezone,
            'initiator_transaction_group_id'    => $share->initiator_transaction_group_id,
            'counterparty_transaction_group_id' => $share->counterparty_transaction_group_id,
        ];
    }

    private function invitationStatus(ExpenseShareInvitation $invitation): string
    {
        if (null !== $invitation->revoked_at) {
            return 'revoked';
        }
        if (null !== $invitation->accepted_at) {
            return 'accepted';
        }
        if ($invitation->expires_at->isPast()) {
            return 'expired';
        }

        return 'pending';
    }
}
