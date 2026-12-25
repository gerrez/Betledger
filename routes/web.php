<?php

use App\Domain\Navigation\RememberedFilters;
use App\Http\Controllers\Settings\ExportBetsController;
use App\Http\Middleware\RestoreRememberedFilters;
use App\Livewire\Accounts\Index as AccountsIndex;
use App\Livewire\Bankroll\Index as BankrollIndex;
use App\Livewire\Bets\Create as CreateBet;
use App\Livewire\Bets\Edit as EditBet;
use App\Livewire\Bets\Index as BetsIndex;
use App\Livewire\Bets\Show as ShowBet;
use App\Livewire\Charts\Index as ChartsIndex;
use App\Livewire\Lists\Index as ListsIndex;
use App\Livewire\Overview\Index as Overview;
use App\Livewire\Settings\Account;
use App\Livewire\Settings\ApiTokens;
use App\Livewire\Settings\DeletedBets;
use App\Livewire\Settings\Export;
use App\Livewire\Settings\Import;
use App\Livewire\Settings\Index as SettingsIndex;
use App\Livewire\Settings\Preferences;
use App\Livewire\Statistics\Index as StatisticsIndex;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', Overview::class)->name('dashboard');

    Route::get('bets', BetsIndex::class)->middleware(RestoreRememberedFilters::class.':'.RememberedFilters::BETS)->name('bets.index');

    Route::get('bets/create', CreateBet::class)->name('bets.create');
    Route::get('bets/{bet}', ShowBet::class)->name('bets.show');
    Route::get('bets/{bet}/edit', EditBet::class)->name('bets.edit');

    Route::get('statistics', StatisticsIndex::class)->middleware(RestoreRememberedFilters::class.':'.RememberedFilters::STATISTICS)->name('statistics');
    Route::get('charts', ChartsIndex::class)->middleware(RestoreRememberedFilters::class.':'.RememberedFilters::CHARTS)->name('charts');

    Route::get('accounts', AccountsIndex::class)->name('accounts.index');
    // Bookmakers became Accounts (4.10b); old links and bookmarks still work.
    Route::redirect('bookmakers', '/accounts');

    Route::get('bankroll', BankrollIndex::class)->name('bankroll.index');

    Route::get('lists', ListsIndex::class)->name('lists.index');

    Route::get('settings/import', Import::class)->name('settings.import');
    Route::get('settings/deleted-bets', DeletedBets::class)->name('settings.deleted-bets');
    Route::get('settings/api-tokens', ApiTokens::class)->name('settings.api-tokens');
});

Route::middleware(['auth'])->group(function () {
    Route::get('settings', SettingsIndex::class)->name('settings.index');
    Route::get('settings/account', Account::class)->name('settings.account');
    Route::get('settings/preferences', Preferences::class)->name('settings.preferences');

    // Merged into Account and Preferences (8.2); old links and bookmarks still work.
    Route::redirect('settings/profile', '/settings/account');
    Route::redirect('settings/password', '/settings/account#password');
    Route::redirect('settings/currency', '/settings/preferences');
    Route::redirect('settings/appearance', '/settings/preferences#appearance');

    // Not behind "verified": the delete-account dialog links to the download as a backup.
    Route::get('settings/export', Export::class)->name('settings.export');
    Route::get('settings/export/bets', ExportBetsController::class)->name('settings.export.download');
});

require __DIR__.'/auth.php';

/*
 * An address that matches no page still loads the session, so a signed-in user gets the
 * 404 page in the app layout (8.12). The API answers its own unknown addresses in JSON.
 */
Route::fallback(fn () => abort(404))->where('fallbackPlaceholder', '(?!api/).*');
