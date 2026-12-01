<?php

declare(strict_types=1);

namespace FireflyIII\Models;

use Carbon\Carbon;
use FireflyIII\Support\Models\ReturnsIntegerIdTrait;
use FireflyIII\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * @property User        $inviter
 * @property Carbon      $expires_at
 * @property null|Carbon $accepted_at
 * @property null|Carbon $revoked_at
 */
final class ExpenseShareInvitation extends Model
{
    use ReturnsIntegerIdTrait;

    #[Override]
    protected $fillable = [
        'inviter_user_id',
        'inviter_user_group_id',
        'invitee_email',
        'token',
        'expires_at',
        'accepted_at',
        'revoked_at',
    ];

    public function grants(): HasMany
    {
        return $this->hasMany(ExpenseShareGrant::class, 'invitation_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_user_id');
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'expires_at'            => 'datetime',
            'accepted_at'           => 'datetime',
            'revoked_at'            => 'datetime',
            'inviter_user_id'       => 'integer',
            'inviter_user_group_id' => 'integer',
        ];
    }
}
