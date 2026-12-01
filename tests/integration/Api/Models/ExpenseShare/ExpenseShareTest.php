<?php

declare(strict_types=1);

namespace Tests\integration\Api\Models\ExpenseShare;

use FireflyIII\Enums\AccountTypeEnum;
use FireflyIII\Events\Model\TransactionGroup\CreatedSingleTransactionGroup;
use FireflyIII\Events\Model\Webhook\WebhookMessagesRequestSending;
use FireflyIII\Models\Account;
use FireflyIII\Models\AccountMeta;
use FireflyIII\Models\Budget;
use FireflyIII\Models\Category;
use FireflyIII\Models\ExpenseShare;
use FireflyIII\Models\ExpenseShareGrant;
use FireflyIII\Models\GroupMembership;
use FireflyIII\Models\TransactionCurrency;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\TransactionJournal;
use FireflyIII\Models\UserGroup;
use FireflyIII\Models\UserRole;
use FireflyIII\Services\ExpenseShare\StoreRuleRunner;
use FireflyIII\Services\ExpenseShare\StoreRuleRunnerInterface;
use FireflyIII\Services\ExpenseShare\TransactionGroupCreator;
use FireflyIII\Services\ExpenseShare\TransactionGroupCreatorInterface;
use FireflyIII\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Override;
use Tests\integration\TestCase;
use FireflyIII\Models\ExpenseShareInvitation;

/**
 * @internal
 *
 * @covers \FireflyIII\Services\ExpenseShare\ExpenseShareService
 */
final class ExpenseShareTest extends TestCase
{
    private TransactionCurrency $eur;

    private TransactionCurrency $hkd;

    public function testCannotBookBeforeAcceptance(): void
    {
        [$alice, $aliceAccount] = $this->pair();
        $this->actingAs($alice, 'api');
        $before                 = TransactionJournal::query()->count();

        $response               = $this->postJson(route('api.v1.expense-shares.store'), $this->payload(1, $aliceAccount->id));

        $response->assertUnprocessable();
        $this->assertSame($before, TransactionJournal::query()->count());
    }

    public function testAcceptedGrantCreatesBothWithdrawals(): void
    {
        [$alice, $aliceAccount, $bob, $bobAccount, $grant] = $this->acceptedPair();
        $this->actingAs($alice, 'api');

        $response                                          = $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, [
            'notes' => 'late dinner',
        ]));

        $response->assertCreated();
        $response->assertJsonPath('data.attributes.initiator_amount', '50.01');
        $response->assertJsonPath('data.attributes.counterparty_amount', '50.00');
        $response->assertJsonPath('data.attributes.total_amount', '100.01');
        $share                                             = ExpenseShare::query()->firstOrFail();
        $this->assertSame(0, bccomp('100.01', bcadd($share->initiator_amount, $share->counterparty_amount, 2), 2));
        $this->assertNotSame($share->initiator_journal_id, $share->counterparty_journal_id);

        $aliceJournal                                      = TransactionJournal::query()->findOrFail($share->initiator_journal_id);
        $bobJournal                                        = TransactionJournal::query()->findOrFail($share->counterparty_journal_id);
        $this->assertSame((int) $alice->user_group_id, (int) $aliceJournal->user_group_id);
        $this->assertSame((int) $bob->user_group_id, (int) $bobJournal->user_group_id);
        $this->assertSame((int) $alice->id, (int) $aliceJournal->user_id);
        $this->assertSame((int) $bob->id, (int) $bobJournal->user_id);
        $this->assertSame((int) $aliceAccount->user_id, (int) $aliceAccount->fresh()->user_id);
        $this->assertSame((int) $bobAccount->user_group_id, (int) $bobAccount->fresh()->user_group_id);
        $this->assertSame('late dinner', (string) $aliceJournal->notes()->first()?->text);
        $this->assertSame('late dinner', (string) $bobJournal->notes()->first()?->text);
        $this->assertSame('+08:00', $aliceJournal->date_tz);
        $this->assertSame('2026-12-01 19:30:00', substr((string) $aliceJournal->getRawOriginal('date'), 0, 19));
    }

    public function testInvitationExpiryReplayWrongRecipientAndRevocation(): void
    {
        [$alice, $aliceAccount, $bob, $bobAccount] = $this->pair();
        $carol                                     = $this->makeUser('c@example.com');
        $this->actingAs($alice, 'api');
        $created                                   = $this->postJson(route('api.v1.expense-shares.invitations.store'), ['email' => 'b@example.com', 'expires_in_hours' => 24]);
        $created->assertCreated();
        $invitationId                              = (int) $created->json('data.id');
        $token                                     = (string) $created->json('data.attributes.token');

        $this->actingAs($carol, 'api');
        $this->postJson(route('api.v1.expense-shares.invitations.accept', $invitationId), [
            'token'      => $token,
            'account_id' => $bobAccount->id,
        ])->assertNotFound();

        $invitation                                = ExpenseShareInvitation::query()->findOrFail($invitationId);
        $invitation->expires_at                    = now()->subMinute();
        $invitation->save();
        $this->actingAs($bob, 'api');
        $this->postJson(route('api.v1.expense-shares.invitations.accept', $invitationId), [
            'token'      => $token,
            'account_id' => $bobAccount->id,
        ])->assertUnprocessable();

        $invitation->expires_at                    = now()->addDay();
        $invitation->save();
        $this->actingAs($bob, 'api');
        $accepted                                  = $this->postJson(route('api.v1.expense-shares.invitations.accept', $invitationId), [
            'token'      => $token,
            'account_id' => $bobAccount->id,
        ]);
        $accepted->assertOk();
        $this->postJson(route('api.v1.expense-shares.invitations.accept', $invitationId), [
            'token'      => $token,
            'account_id' => $bobAccount->id,
        ])->assertUnprocessable();
        $this->assertSame(1, ExpenseShareGrant::query()->count());

        $grantId                                   = (int) $accepted->json('data.id');
        $this->actingAs($carol, 'api');
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grantId, $aliceAccount->id))->assertUnprocessable();

        $this->actingAs($bob, 'api');
        $this->deleteJson(route('api.v1.expense-shares.grants.destroy', $grantId))->assertOk();
        $this->actingAs($alice, 'api');
        $before                                    = TransactionJournal::query()->count();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grantId, $aliceAccount->id))->assertUnprocessable();
        $this->assertSame($before, TransactionJournal::query()->count());
    }

    public function testRevokedInvitationCannotBeAccepted(): void
    {
        [$alice, , $bob, $bobAccount] = $this->pair();
        $this->actingAs($alice, 'api');
        $created                      = $this->postJson(route('api.v1.expense-shares.invitations.store'), ['email' => 'b@example.com']);
        $id                           = (int) $created->json('data.id');
        $token                        = (string) $created->json('data.attributes.token');
        $this->deleteJson(route('api.v1.expense-shares.invitations.destroy', $id))->assertOk();

        $this->actingAs($bob, 'api');
        $this->postJson(route('api.v1.expense-shares.invitations.accept', $id), [
            'token'      => $token,
            'account_id' => $bobAccount->id,
        ])->assertUnprocessable();
    }

    public function testRejectsMismatchedCurrencyWrongAccountAndInvalidAmounts(): void
    {
        [$alice, $aliceAccount, $bob, $bobAccount, $grant] = $this->acceptedPair();
        $euroAccount                                       = $this->makeAsset($alice, 'Alice EUR', 'EUR');
        $this->actingAs($alice, 'api');
        $before                                            = TransactionJournal::query()->count();

        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $euroAccount->id))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $bobAccount->id))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, ['amount' => '0']))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, ['amount' => '-5']))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, ['amount' => '100.001']))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, ['type' => 'deposit']))->assertUnprocessable();
        $this->assertSame($before, TransactionJournal::query()->count());
    }

    public function testNamesAreResolvedSeparatelyAndForeignIdsAreRejected(): void
    {
        [$alice, $aliceAccount, $bob, $bobAccount, $grant] = $this->acceptedPair();
        $aliceCategory                                     = Category::query()->create(['user_id' => $alice->id, 'user_group_id' => $alice->user_group_id, 'name' => 'Food']);
        $bobCategory                                       = Category::query()->create(['user_id' => $bob->id, 'user_group_id' => $bob->user_group_id, 'name' => 'Food']);
        Budget::query()->create(['user_id' => $alice->id, 'user_group_id' => $alice->user_group_id, 'name' => 'Dining', 'active' => true, 'order' => 1]);
        $bobBudget                                         = Budget::query()->create(['user_id' => $bob->id, 'user_group_id' => $bob->user_group_id, 'name' => 'Dining', 'active' => true, 'order' => 1]);
        $this->actingAs($alice, 'api');

        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, [
            'category_name' => 'Missing',
        ]))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, [
            'budget_name' => 'Missing budget',
        ]))->assertUnprocessable();
        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, [
            'category_id' => $bobCategory->id,
        ]))->assertUnprocessable();

        $created                                           = $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id, [
            'category_name'   => 'Food',
            'budget_name'     => 'Dining',
            'idempotency_key' => 'names-are-local-1',
        ]));
        $created->assertCreated();
        $share                                             = ExpenseShare::query()->firstOrFail();
        $aliceJournal                                      = TransactionJournal::query()->findOrFail($share->initiator_journal_id);
        $bobJournal                                        = TransactionJournal::query()->findOrFail($share->counterparty_journal_id);
        $this->assertSame($aliceCategory->id, (int) $aliceJournal->categories()->first()?->id);
        $this->assertSame($bobCategory->id, (int) $bobJournal->categories()->first()?->id);
        $this->assertNotSame((int) $aliceJournal->budgets()->first()?->id, (int) $bobJournal->budgets()->first()?->id);
        $this->assertSame($bobBudget->id, (int) $bobJournal->budgets()->first()?->id);
        $this->assertSame((int) $bobAccount->user_group_id, (int) $bobJournal->user_group_id);
    }

    public function testReplayDoesNotDuplicateAndConflictIsRejected(): void
    {
        [$alice, $aliceAccount, , , $grant] = $this->acceptedPair();
        $this->actingAs($alice, 'api');
        $body                               = $this->payload($grant->id, $aliceAccount->id, ['idempotency_key' => 'dinner-replay-01']);

        $first                              = $this->postJson(route('api.v1.expense-shares.store'), $body);
        $first->assertCreated();
        $second                             = $this->postJson(route('api.v1.expense-shares.store'), $body);
        $second->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, ExpenseShare::query()->count());
        $this->assertSame(2, TransactionJournal::query()->count());

        $body['description']                = 'Different dinner';
        $this->postJson(route('api.v1.expense-shares.store'), $body)->assertStatus(409);
        $this->assertSame(2, TransactionJournal::query()->count());
    }

    public function testIdempotencyKeyIsUniquePerInitiator(): void
    {
        $indexes = collect(Schema::getIndexes('expense_shares'));
        $unique  = $indexes->first(static fn (array $index): bool => 'expense_shares_idem_unique' === ($index['name'] ?? ''));
        $this->assertIsArray($unique);
        $this->assertTrue((bool) ($unique['unique'] ?? false));
    }

    public function testSecondJournalFailureRollsBackTheFirst(): void
    {
        [$alice, $aliceAccount, , , $grant] = $this->acceptedPair();
        $this->app->instance(TransactionGroupCreatorInterface::class, new SecondJournalFails());
        Event::fake([CreatedSingleTransactionGroup::class, WebhookMessagesRequestSending::class]);
        $this->actingAs($alice, 'api');
        $before                             = TransactionJournal::query()->count();

        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id))
            ->assertUnprocessable()
        ;

        $this->assertSame($before, TransactionJournal::query()->count());
        $this->assertSame(0, ExpenseShare::query()->count());
        Event::assertNotDispatched(CreatedSingleTransactionGroup::class);
        Event::assertNotDispatched(WebhookMessagesRequestSending::class);
        $this->app->bind(TransactionGroupCreatorInterface::class, TransactionGroupCreator::class);
    }

    public function testRuleThatLeavesTheGrantRollsBackBothJournals(): void
    {
        [$alice, $aliceAccount, , , $grant] = $this->acceptedPair();
        $this->app->instance(StoreRuleRunnerInterface::class, new RuleChangesTransactionType());
        $this->actingAs($alice, 'api');

        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id))->assertUnprocessable();

        $this->assertSame(0, ExpenseShare::query()->count());
        $this->assertSame(0, TransactionJournal::query()->count());
        $this->app->bind(StoreRuleRunnerInterface::class, StoreRuleRunner::class);
    }

    public function testWebhooksAreDispatchedAfterCommit(): void
    {
        [$alice, $aliceAccount, , , $grant] = $this->acceptedPair();
        Event::fake([CreatedSingleTransactionGroup::class, WebhookMessagesRequestSending::class]);
        $this->actingAs($alice, 'api');

        $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id))->assertCreated();

        Event::assertDispatchedTimes(CreatedSingleTransactionGroup::class, 2);
        Event::assertDispatchedTimes(WebhookMessagesRequestSending::class, 1);
    }

    public function testAccountMenuDoesNotLeakPrivateDataAndExistingIsolationHolds(): void
    {
        [$alice, $aliceAccount, $bob, $bobAccount, $grant] = $this->acceptedPair();
        $private                                           = $this->makeAsset($bob, 'B-private-ledger-9f3a', 'HKD');
        $this->actingAs($alice, 'api');
        $created                                           = $this->postJson(route('api.v1.expense-shares.store'), $this->payload($grant->id, $aliceAccount->id));
        $created->assertCreated();
        $share                                             = ExpenseShare::query()->firstOrFail();

        $menu                                              = $this->getJson(route('api.v1.expense-shares.accounts'));
        $menu->assertOk();
        $encoded                                           = $menu->getContent();
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('virtual_balance', $encoded);
        $this->assertStringNotContainsString('iban', $encoded);
        $this->assertStringNotContainsString('B-private-ledger-9f3a', $encoded);
        $this->assertStringContainsString($bobAccount->name, $encoded);

        $this->getJson(route('api.v1.accounts.show', $bobAccount->id))->assertNotFound();
        $this->getJson(route('api.v1.accounts.show', $private->id))->assertNotFound();
        $this->getJson(route('api.v1.transactions.show', $share->counterparty_transaction_group_id))->assertNotFound();
        $this->deleteJson(route('api.v1.transactions.delete', $share->counterparty_transaction_group_id))->assertNotFound();
        $index                                             = $this->getJson(route('api.v1.accounts.index'));
        $index->assertOk();
        $this->assertStringNotContainsString('B-private-ledger-9f3a', (string) $index->getContent());
        $this->assertSame(1, TransactionGroup::query()->where('user_group_id', $bob->user_group_id)->count());
        $this->assertNotNull($bobAccount->fresh());
    }

    public function testWebPageListsTheManagementForm(): void
    {
        $directory = public_path('build');
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory.'/manifest.json', json_encode([
            'sass/app.scss'     => ['file' => 'assets/app.css', 'src' => 'sass/app.scss', 'isEntry' => true],
            'js/pages/blank.js' => ['file' => 'assets/blank.js', 'src' => 'js/pages/blank.js', 'isEntry' => true],
        ], JSON_THROW_ON_ERROR));

        [$alice]   = $this->pair();
        $this->actingAs($alice);

        $response  = $this->get(route('expense-shares.index'));

        $response->assertOk();
        $response->assertSee('Shared expenses');
        $response->assertSee('Invite');
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->hkd = TransactionCurrency::query()->where('code', 'HKD')->firstOrFail();
        $this->eur = TransactionCurrency::query()->where('code', 'EUR')->firstOrFail();
    }

    /**
     * @return array{0: User, 1: Account, 2: User, 3: Account, 4: ExpenseShareGrant}
     */
    private function acceptedPair(): array
    {
        [$alice, $aliceAccount, $bob, $bobAccount] = $this->pair();
        $this->actingAs($alice, 'api');
        $created                                   = $this->postJson(route('api.v1.expense-shares.invitations.store'), ['email' => 'b@example.com']);
        $created->assertCreated();
        $this->actingAs($bob, 'api');
        $accepted                                  = $this->postJson(route('api.v1.expense-shares.invitations.accept', (int) $created->json('data.id')), [
            'token'      => (string) $created->json('data.attributes.token'),
            'account_id' => $bobAccount->id,
        ]);
        $accepted->assertOk();
        $grant                                     = ExpenseShareGrant::query()->findOrFail((int) $accepted->json('data.id'));

        return [$alice, $aliceAccount, $bob, $bobAccount, $grant];
    }

    private function makeAsset(User $user, string $name, string $code): Account
    {
        $currency = 'HKD' === $code ? $this->hkd : $this->eur;
        $account  = Account::factory()->for($user)->withType(AccountTypeEnum::ASSET)->create([
            'name'          => $name,
            'user_group_id' => $user->user_group_id,
            'active'        => true,
        ]);
        AccountMeta::query()->create(['account_id' => $account->id, 'name' => 'currency_id', 'data' => $currency->id]);

        return $account;
    }

    private function makeUser(string $email): User
    {
        $group = UserGroup::query()->create(['title' => $email]);
        $role  = UserRole::query()->where('title', 'owner')->firstOrFail();
        $user  = User::query()->create(['email' => $email, 'password' => 'password', 'user_group_id' => $group->id]);
        GroupMembership::query()->create(['user_id' => $user->id, 'user_group_id' => $group->id, 'user_role_id' => $role->id]);

        return $user;
    }

    /**
     * @return array{0: User, 1: Account, 2: User, 3: Account}
     */
    private function pair(): array
    {
        $alice = $this->makeUser('a@example.com');
        $bob   = $this->makeUser('b@example.com');

        return [$alice, $this->makeAsset($alice, 'Alice HKD', 'HKD'), $bob, $this->makeAsset($bob, 'Bob HKD', 'HKD')];
    }

    private function payload(int $grantId, int $sourceId, array $extra = []): array
    {
        return array_merge([
            'idempotency_key'   => 'dinner-2026-12-01',
            'grant_id'          => $grantId,
            'source_account_id' => $sourceId,
            'amount'            => '100.01',
            'description'       => 'Dinner',
            'date'              => '2026-12-01T19:30:00+08:00',
            'destination_name'  => 'Restaurant',
        ], $extra);
    }
}
