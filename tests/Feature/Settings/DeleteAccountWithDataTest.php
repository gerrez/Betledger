<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\DeleteUserForm;
use App\Models\BankrollTransfer;
use App\Models\Bookmaker;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteAccountWithDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_an_account_removes_all_of_its_data_and_none_of_another_users(): void
    {
        $this->seed(DemoDataSeeder::class);
        $demo = User::query()->where('email', DemoDataSeeder::DEMO_EMAIL)->sole();
        $other = User::query()->where('email', DemoDataSeeder::OTHER_EMAIL)->sole();
        $this->giveTransferAndApiToken($demo);
        $this->giveTransferAndApiToken($other);

        $tables = $this->userOwnedTables();
        $otherRowsBefore = $this->rowCounts($tables, $other);
        // Sessions are kept by the session driver, which is not the database in tests.
        $this->assertSame(['sessions' => 0], array_filter($this->rowCounts($tables, $demo), fn (int $count): bool => $count === 0));

        $this->actingAs($demo);
        Livewire::test(DeleteUserForm::class)
            ->set('password', DemoDataSeeder::PASSWORD)
            ->call('deleteUser')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($demo->fresh());
        $this->assertFalse(auth()->check());
        $this->assertSame(array_fill_keys($tables, 0), $this->rowCounts($tables, $demo));
        $this->assertSame(0, $demo->tokens()->count());
        $this->assertNotNull($other->fresh());
        $this->assertSame($otherRowsBefore, $this->rowCounts($tables, $other));
        $this->assertSame(1, $other->tokens()->count());
    }

    /**
     * The demo data has no API tokens, and the other user has no transfer: add one of
     * each, so the transfer foreign keys and the tokens are part of the delete.
     */
    private function giveTransferAndApiToken(User $user): void
    {
        $from = $user->bookmakers()->orderBy('id')->firstOrFail();
        BankrollTransfer::factory()->between($from, Bookmaker::factory()->for($user)->create())->create();
        $user->createToken('Script');
    }

    /**
     * Every table with a `user_id` column. Rows owned through a polymorphic relation (only
     * Sanctum's API tokens so far) have no such column and are checked on their own.
     *
     * @return list<string>
     */
    private function userOwnedTables(): array
    {
        $tables = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $table): bool => Schema::hasColumn($table, 'user_id'))
            ->sort()
            ->values()
            ->all();

        $this->assertContains('bankroll_transfers', $tables);
        $this->assertContains('selection_team', $tables);

        return $tables;
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    private function rowCounts(array $tables, User $user): array
    {
        return collect($tables)
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->where('user_id', $user->id)->count()])
            ->all();
    }
}
