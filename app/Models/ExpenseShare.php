<?php

declare(strict_types=1);

namespace FireflyIII\Models;

use FireflyIII\Support\Models\ReturnsIntegerIdTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

final class ExpenseShare extends Model
{
    use ReturnsIntegerIdTrait;

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_PENDING   = 'pending';

    #[Override]
    protected $fillable                  = [
        'public_id',
        'initiator_user_id',
        'initiator_user_group_id',
        'counterparty_user_id',
        'counterparty_user_group_id',
        'grant_id',
        'idempotency_key',
        'request_hash',
        'status',
        'currency_id',
        'total_amount',
        'initiator_amount',
        'counterparty_amount',
        'initiator_account_id',
        'counterparty_account_id',
        'initiator_transaction_group_id',
        'counterparty_transaction_group_id',
        'initiator_journal_id',
        'counterparty_journal_id',
        'transaction_date',
        'transaction_timezone',
        'description',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(TransactionCurrency::class, 'currency_id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(ExpenseShareGrant::class, 'grant_id');
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'transaction_date'                   => 'datetime',
            'initiator_user_id'                  => 'integer',
            'initiator_user_group_id'            => 'integer',
            'counterparty_user_id'               => 'integer',
            'counterparty_user_group_id'         => 'integer',
            'grant_id'                           => 'integer',
            'currency_id'                        => 'integer',
            'initiator_account_id'               => 'integer',
            'counterparty_account_id'            => 'integer',
            'initiator_transaction_group_id'     => 'integer',
            'counterparty_transaction_group_id'  => 'integer',
            'initiator_journal_id'               => 'integer',
            'counterparty_journal_id'            => 'integer',
        ];
    }
}
