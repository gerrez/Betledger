<?php

namespace Tests\Feature\Errors;

use App\Models\BankrollTransaction;
use App\Models\BankrollTransfer;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Competition;
use App\Models\Market;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every policy refuses another user's record with 404, so the answer doesn't confirm that
 * the record exists (8.12).
 */
class OtherUsersRecordsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{class-string<Model>, list<string>}>
     */
    public static function policies(): array
    {
        return [
            'bet' => [Bet::class, ['view', 'update', 'delete', 'restore', 'forceDelete']],
            'account' => [Bookmaker::class, ['update']],
            'transaction' => [BankrollTransaction::class, ['update', 'delete']],
            'transfer' => [BankrollTransfer::class, ['update', 'delete']],
            'sport' => [Sport::class, ['update', 'delete']],
            'competition' => [Competition::class, ['update', 'delete']],
            'market' => [Market::class, ['update', 'delete']],
            'team' => [Team::class, ['update', 'delete']],
            'tipster' => [Tipster::class, ['update', 'delete']],
            'tag' => [Tag::class, ['update', 'delete']],
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $abilities
     */
    #[DataProvider('policies')]
    public function test_another_users_record_is_not_found(string $modelClass, array $abilities): void
    {
        /** @var Model&object{user_id: int} $record */
        $record = $modelClass::factory()->create();
        $owner = User::findOrFail($record->user_id);
        $otherUser = User::factory()->create();

        foreach ($abilities as $ability) {
            $this->assertTrue(Gate::forUser($owner)->allows($ability, $record), $ability);
            $this->assertSame(404, Gate::forUser($otherUser)->inspect($ability, $record)->status(), $ability);
        }
    }

    public function test_adding_a_transaction_to_another_users_account_is_not_found(): void
    {
        $account = Bookmaker::factory()->create();

        $response = Gate::forUser(User::factory()->create())->inspect('create', [BankrollTransaction::class, $account]);

        $this->assertSame(404, $response->status());
    }

    public function test_adding_a_transaction_to_an_inactive_account_of_your_own_stays_forbidden(): void
    {
        $account = Bookmaker::factory()->create(['is_active' => false]);

        $response = Gate::forUser($account->user)->inspect('create', [BankrollTransaction::class, $account]);

        $this->assertTrue($response->denied());
        $this->assertNull($response->status());
    }
}
