<?php

declare(strict_types=1);

namespace FireflyIII\Models;

use Carbon\Carbon;
use FireflyIII\Support\Models\ReturnsIntegerIdTrait;
use FireflyIII\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property null|User                $grantor
 * @property null|User                $grantee
 * @property null|Account             $account
 * @property null|TransactionCurrency $currency
 * @property null|Carbon              $revoked_at
 */
final class ExpenseShareGrant extends Model
{
    use ReturnsIntegerIdTrait;

    #[Override]
    protected $fillable = [
        'invitation_id',
        'grantor_user_id',
        'grantor_user_group_id',
        'grantee_user_id',
        'grantee_user_group_id',
        'account_id',
        'currency_id',
        'revoked_at',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(TransactionCurrency::class, 'currency_id');
    }

    public function grantee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'grantee_user_id');
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'grantor_user_id');
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(ExpenseShareInvitation::class, 'invitation_id');
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'revoked_at'             => 'datetime',
            'invitation_id'          => 'integer',
            'grantor_user_id'        => 'integer',
            'grantor_user_group_id'  => 'integer',
            'grantee_user_id'        => 'integer',
            'grantee_user_group_id'  => 'integer',
            'account_id'             => 'integer',
            'currency_id'            => 'integer',
        ];
    }
}
