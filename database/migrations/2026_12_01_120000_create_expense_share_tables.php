<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('expense_share_invitations', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inviter_user_id');
            $table->unsignedBigInteger('inviter_user_group_id');
            $table->string('invitee_email');
            $table->string('token', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['invitee_email', 'accepted_at'], 'expense_share_invites_email_idx');
            $table->foreign('inviter_user_id', 'expense_share_invites_user_fk')->references('id')->on('users');
            $table->foreign('inviter_user_group_id', 'expense_share_invites_group_fk')->references('id')->on('user_groups');
        });

        Schema::create('expense_share_grants', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('invitation_id');
            $table->unsignedBigInteger('grantor_user_id');
            $table->unsignedBigInteger('grantor_user_group_id');
            $table->unsignedBigInteger('grantee_user_id');
            $table->unsignedBigInteger('grantee_user_group_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('currency_id');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['grantee_user_id', 'revoked_at'], 'expense_share_grants_grantee_idx');
            $table->index(['grantor_user_id', 'revoked_at'], 'expense_share_grants_grantor_idx');
            $table->foreign('invitation_id', 'expense_share_grants_invite_fk')->references('id')->on('expense_share_invitations');
            $table->foreign('grantor_user_id', 'expense_share_grants_grantor_fk')->references('id')->on('users');
            $table->foreign('grantee_user_id', 'expense_share_grants_grantee_fk')->references('id')->on('users');
            $table->foreign('account_id', 'expense_share_grants_account_fk')->references('id')->on('accounts');
            $table->foreign('currency_id', 'expense_share_grants_currency_fk')->references('id')->on('transaction_currencies');
        });

        Schema::create('expense_shares', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('initiator_user_id');
            $table->unsignedBigInteger('initiator_user_group_id');
            $table->unsignedBigInteger('counterparty_user_id');
            $table->unsignedBigInteger('counterparty_user_group_id');
            $table->unsignedBigInteger('grant_id');
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->string('status', 16);
            $table->unsignedBigInteger('currency_id');
            $table->string('total_amount', 32);
            $table->string('initiator_amount', 32);
            $table->string('counterparty_amount', 32);
            $table->unsignedBigInteger('initiator_account_id');
            $table->unsignedBigInteger('counterparty_account_id');
            $table->unsignedBigInteger('initiator_transaction_group_id')->nullable();
            $table->unsignedBigInteger('counterparty_transaction_group_id')->nullable();
            $table->unsignedBigInteger('initiator_journal_id')->nullable();
            $table->unsignedBigInteger('counterparty_journal_id')->nullable();
            $table->dateTime('transaction_date');
            $table->string('transaction_timezone', 64);
            $table->string('description', 1000);
            $table->timestamps();
            $table->unique(['initiator_user_id', 'idempotency_key'], 'expense_shares_idem_unique');
            $table->foreign('initiator_user_id', 'expense_shares_initiator_fk')->references('id')->on('users');
            $table->foreign('counterparty_user_id', 'expense_shares_counterparty_fk')->references('id')->on('users');
            $table->foreign('grant_id', 'expense_shares_grant_fk')->references('id')->on('expense_share_grants');
            $table->foreign('currency_id', 'expense_shares_currency_fk')->references('id')->on('transaction_currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_shares');
        Schema::dropIfExists('expense_share_grants');
        Schema::dropIfExists('expense_share_invitations');
    }
};
