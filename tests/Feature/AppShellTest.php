<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every page of the app (everything behind the login).
     *
     * @return array<string, array{string}>
     */
    public static function appRoutes(): array
    {
        return [
            'overview' => ['dashboard'],
            'bets' => ['bets.index'],
            'new bet' => ['bets.create'],
            'statistics' => ['statistics'],
            'charts' => ['charts'],
            'accounts' => ['accounts.index'],
            'bankroll' => ['bankroll.index'],
            'lists' => ['lists.index'],
            'settings' => ['settings.index'],
            'settings account' => ['settings.account'],
            'settings preferences' => ['settings.preferences'],
            'settings import' => ['settings.import'],
            'settings export' => ['settings.export'],
            'settings deleted bets' => ['settings.deleted-bets'],
            'settings api tokens' => ['settings.api-tokens'],
        ];
    }

    #[DataProvider('appRoutes')]
    public function test_guests_are_redirected_to_the_login_page(string $routeName): void
    {
        $this->get(route($routeName))->assertRedirect(route('login'));
    }

    public function test_the_root_url_sends_guests_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_the_root_url_sends_signed_in_users_to_the_overview(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/')->assertRedirect(route('dashboard'));
    }

    #[DataProvider('appRoutes')]
    public function test_authenticated_users_see_the_page_with_the_app_navigation(string $routeName): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('aria-label="Main"', escape: false)
            ->assertSee(route('dashboard'))
            ->assertSee(route('bets.index'))
            ->assertSee(route('bets.create'))
            ->assertSee(route('statistics'))
            ->assertSee(route('settings.index'))
            ->assertSee('data-modal="confirm-action"', escape: false);
    }

    public function test_the_current_page_is_marked_in_the_navigation(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('statistics'))->assertOk()->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('<title>Statistics · '.config('app.name').'</title>', $html);
        $this->assertMatchesRegularExpression($this->currentLinkPattern('statistics'), $html);
        $this->assertDoesNotMatchRegularExpression($this->currentLinkPattern('bets.index'), $html);
    }

    public function test_the_bankroll_is_in_the_sidebar_and_under_settings_on_phones(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('bankroll.index'))->assertOk()->getContent();
        $this->assertIsString($html);
        // The sidebar link, and the phone tab bar's Settings tab, are both marked current.
        $this->assertMatchesRegularExpression($this->currentLinkPattern('bankroll.index'), $html);
        $this->assertMatchesRegularExpression($this->currentLinkPattern('settings.index'), $html);

        $this->get(route('settings.index'))->assertOk()->assertSee(route('bankroll.index'));
    }

    private function currentLinkPattern(string $routeName): string
    {
        return '/href="'.preg_quote(route($routeName), '/').'"\s+wire:navigate\s+aria-current="page"/';
    }
}
