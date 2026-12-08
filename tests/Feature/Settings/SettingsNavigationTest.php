<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Settings as a grouped list (8.2): /settings is the list, each page stands on its own with
 * a way back on phones, and the pages merged into Account and Preferences keep their URLs.
 */
class SettingsNavigationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function settingsPages(): array
    {
        return [
            'list' => ['settings.index', 'Settings'],
            'account' => ['settings.account', 'Account'],
            'preferences' => ['settings.preferences', 'Preferences'],
            'import' => ['settings.import', 'Import'],
            'export' => ['settings.export', 'Export'],
            'deleted bets' => ['settings.deleted-bets', 'Deleted bets'],
            'api tokens' => ['settings.api-tokens', 'API tokens'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mergedPages(): array
    {
        return [
            'profile' => ['/settings/profile', '/settings/account'],
            'password' => ['/settings/password', '/settings/account#password'],
            'currency' => ['/settings/currency', '/settings/preferences'],
            'appearance' => ['/settings/appearance', '/settings/preferences#appearance'],
        ];
    }

    #[DataProvider('settingsPages')]
    public function test_guests_are_sent_to_the_login_page(string $routeName): void
    {
        $this->get(route($routeName))->assertRedirect(route('login'));
    }

    #[DataProvider('settingsPages')]
    public function test_every_settings_page_has_its_own_title(string $routeName, string $title): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('<title>'.$title.' · '.config('app.name').'</title>', escape: false);
    }

    #[DataProvider('mergedPages')]
    public function test_the_merged_pages_redirect_to_where_they_went(string $oldPath, string $newPath): void
    {
        $this->actingAs(User::factory()->create());

        $this->get($oldPath)->assertRedirect(url($newPath));
    }

    #[DataProvider('mergedPages')]
    public function test_the_merged_pages_still_need_a_login(string $oldPath): void
    {
        $this->get($oldPath)->assertRedirect(route('login'));
    }

    public function test_the_list_groups_the_settings_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSeeInOrder([
                route('settings.account'),
                route('settings.preferences'),
                'Your data',
                route('settings.import'),
                route('settings.export'),
                route('settings.deleted-bets'),
                route('settings.api-tokens'),
                'Money and lists',
                route('bookmakers.index'),
                route('bankroll.index'),
                route('lists.index'),
                route('logout'),
                'Log out',
            ], escape: false)
            ->assertDontSee('Log Out');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pagesWithABackLink(): array
    {
        return [
            'account' => ['settings.account'],
            'preferences' => ['settings.preferences'],
            'import' => ['settings.import'],
            'export' => ['settings.export'],
            'deleted bets' => ['settings.deleted-bets'],
            'api tokens' => ['settings.api-tokens'],
            'bookmakers' => ['bookmakers.index'],
            'bankroll' => ['bankroll.index'],
            'lists' => ['lists.index'],
        ];
    }

    #[DataProvider('pagesWithABackLink')]
    public function test_pages_under_settings_link_back_to_the_list(string $routeName): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route($routeName))->assertOk()->getContent();

        $this->assertIsString($html);
        $this->assertMatchesRegularExpression(
            '/href="'.preg_quote(route('settings.index'), '/').'"\s+wire:navigate\s+class="[^"]*lg:hidden[^"]*"\s*>.*?Back to <\/span>Settings/s',
            $html,
        );
    }

    public function test_the_account_page_holds_the_profile_password_and_danger_zone(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('settings.account'))
            ->assertOk()
            ->assertSeeInOrder(['Profile', 'Password', 'Danger zone', 'Reset account', 'Delete account'])
            ->assertDontSee(['Reset Account', 'Delete Account']);
    }

    public function test_the_preferences_page_holds_the_currency_time_zone_and_appearance(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('settings.preferences'))
            ->assertOk()
            ->assertSeeInOrder(['Currency and time zone', 'Base currency', 'Time zone', 'Appearance']);
    }
}
