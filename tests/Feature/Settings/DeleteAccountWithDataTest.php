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

    /**
     * Tables with a `user_id` column that the demo account has no rows in: sessions are
     * kept by the session driver, which is not the database in tests.
     */
    private const TABLES_WITHOUT_DEMO_ROWS = ['sessions'];

    public function test_deleting_an_account_removes_all_of_its_data_and_none_of_another_users(): void
    {
        $this->seed(DemoDataSeeder::class);
        $demo = User::query()->where('email', DemoDataSeeder::DEMO_EMAIL)->sole();
        $other = User::query()->where('email', DemoDataSeeder::OTHER_EMAIL)->sole();
        foreach ([$demo, $other] as $user) {
            $this->giveTransferAndApiToken($user);
        }

        $tables = $this->userOwnedTables();
        $demoRows = $this->rowCounts($tables, $demo);
        $otherRowsBefore = $this->rowCounts($tables, $other);
        foreach ($demoRows as $table => $count) {
            if (! in_array($table, self::TABLES_WITHOUT_DEMO_ROWS, true)) {
                $this->assertGreaterThan(0, $count, "The demo account has no rows in {$table}.");
            }
        }

        $this->actingAs($demo);
        Livewire::test(DeleteUserForm::class)
            ->set('password', DemoDataSeeder::PASSWORD)
            ->call('deleteUser')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($demo->fresh());
        $this->assertFalse(auth()->check());
        $this->assertSame(array_fill_keys($tables, 0), $this->rowCounts($tables, $demo));
        $this->assertSame($otherRowsBefore, $this->rowCounts($tables, $other));
        $this->assertNotNull($other->fresh());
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
     * Every table that holds rows owned by a user: those with a `user_id` column, and
     * Sanctum's API tokens, which point at their user through `tokenable_id`.
     *
     * @return list<string>
     */
    private function userOwnedTables(): array
    {
        $tables = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $table): bool => Schema::hasColumn($table, 'user_id'))
            ->push('personal_access_tokens')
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
        $counts = [];
        foreach ($tables as $table) {
            $query = DB::table($table);
            $counts[$table] = $table === 'personal_access_tokens'
                ? $query->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)->count()
                : $query->where('user_id', $user->id)->count();
        }

        return $counts;
    }
}
