<?php

namespace Tests\Feature\Errors;

use App\Models\Bet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * The 403, 404 and 500 pages lead back into the app (8.12).
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth'])->group(function () {
            Route::get('/error-pages-test/forbidden', fn () => abort(403));
            Route::get('/error-pages-test/broken', fn () => throw new RuntimeException('Broken'));
        });
    }

    public function test_another_users_bet_is_not_found_and_leads_back_to_bets(): void
    {
        $bet = Bet::factory()->create(['notes' => 'Secret note']);

        $this->actingAs(User::factory()->create())
            ->get(route('bets.show', $bet))
            ->assertNotFound()
            ->assertSee("We couldn't find that page")
            ->assertSee(route('bets.index'), false)
            ->assertSee('Back to your bets')
            ->assertDontSee('Secret note');
    }

    public function test_a_missing_bet_gives_the_same_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('bets.show', 999999))
            ->assertNotFound()
            ->assertSee("We couldn't find that page")
            ->assertSee('Back to your bets');
    }

    public function test_a_signed_in_user_on_an_unknown_address_gets_the_app_layout(): void
    {
        $user = User::factory()->create();

        // Signed in through the session, as in a real request, rather than actingAs().
        $this->withSession([Auth::guard('web')->getName() => $user->id])
            ->get('/no-such-page')
            ->assertNotFound()
            ->assertSee("We couldn't find that page")
            ->assertSee('Back to your bets');
    }

    public function test_an_unknown_api_address_still_answers_in_json(): void
    {
        $this->get('/api/v1/no-such-endpoint')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_a_guest_on_an_unknown_address_is_offered_the_login_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee("We couldn't find that page")
            ->assertSee(route('login'), false)
            ->assertSee('Log in')
            ->assertDontSee('Back to your bets');
    }

    public function test_the_forbidden_page_leads_back_to_bets(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/error-pages-test/forbidden')
            ->assertForbidden()
            ->assertSee("You can't do that")
            ->assertSee('Back to your bets');
    }

    public function test_the_server_error_page_leads_back_to_bets_without_details(): void
    {
        config(['app.debug' => false]);

        $this->actingAs(User::factory()->create())
            ->get('/error-pages-test/broken')
            ->assertInternalServerError()
            ->assertSee('Something went wrong')
            ->assertSee('Back to your bets')
            ->assertDontSee('Broken');
    }
}
