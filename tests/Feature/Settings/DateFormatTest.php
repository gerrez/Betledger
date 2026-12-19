<?php

namespace Tests\Feature\Settings;

use App\Domain\DateFormat;
use App\Livewire\Settings\DateFormatSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The date format, chosen on Settings → Preferences (8.15).
 */
class DateFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_user_reads_dates_as_day_month_year(): void
    {
        $user = User::factory()->create();

        $this->assertSame(DateFormat::DayMonthYear, $user->refresh()->date_format);
    }

    public function test_the_preferences_page_shows_the_formats_with_todays_date(): void
    {
        $this->travelTo('2026-12-19 12:00:00');
        $this->actingAs(User::factory()->create());

        $this->get(route('settings.preferences'))
            ->assertOk()
            ->assertSeeInOrder(['Date format', 'dd/mm/yyyy', 'Today: 19/12/2026', 'yyyy-mm-dd', 'Today: 2026-12-19', 'mm/dd/yyyy', 'Today: 12/19/2026']);

        Livewire::test(DateFormatSetting::class)->assertSet('date_format', 'dd/mm/yyyy');
    }

    public function test_the_date_format_can_be_changed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(DateFormatSetting::class)
            ->set('date_format', 'mm/dd/yyyy')
            ->call('updateDateFormat')
            ->assertHasNoErrors()
            ->assertDispatched('date-format-updated');

        $this->assertSame(DateFormat::MonthDayYear, $user->refresh()->date_format);
    }

    public function test_only_the_offered_formats_are_accepted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(DateFormatSetting::class)
            ->set('date_format', 'Y-m-d')
            ->call('updateDateFormat')
            ->assertHasErrors('date_format')
            ->assertSee('Choose one of the date formats.');

        $this->assertSame(DateFormat::DayMonthYear, $user->refresh()->date_format);
    }
}
