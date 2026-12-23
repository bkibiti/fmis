<?php

namespace Tests\Feature;

use App\Models\LoanType;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\LoanService;
use App\Services\Sms\AutoReminders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A one-month loan released on 15 January is due on 15 February.
 */
class LoanStillUnpaidReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array{counts: array, preview: array<int, string>, skipped_reason: ?string}
     */
    private function remindersOn(string $date): array
    {
        Carbon::setTestNow($date.' 09:00:00');

        $loanType = LoanType::create([
            'name' => 'Standard',
            'interest_method' => LoanType::METHOD_MONTHLY_REDUCING,
            'interest_rate' => 2,
            'min_amount' => 50000,
            'max_amount' => 2_000_000,
            'min_duration_months' => 1,
            'max_duration_months' => 12,
            'penalty_percent' => 5,
            'is_active' => true,
        ]);
        app(LoanService::class)->record(Member::factory()->create(['name' => 'Asha Mwita']), $loanType, 100000, 1, '2026-01-15', PaymentMethod::first()->id, User::factory()->create());

        return app(AutoReminders::class)->run(CarbonImmutable::parse($date, AutoReminders::TZ), dryRun: true);
    }

    public function test_a_member_is_reminded_two_weeks_after_a_missed_repayment(): void
    {
        $result = $this->remindersOn('2026-03-01');

        $this->assertSame(1, $result['counts']['loan_still_unpaid']['test']);
        $this->assertStringContainsString('bado halijalipwa (siku 14)', collect($result['preview'])->first(fn ($line) => str_contains($line, 'siku 14')));
    }

    public function test_the_first_weekly_reminder_comes_seven_days_after_the_due_date(): void
    {
        $result = $this->remindersOn('2026-02-22');

        $this->assertSame(1, $result['counts']['loan_still_unpaid']['test']);
    }

    public function test_no_weekly_reminder_is_sent_during_the_penalty_days(): void
    {
        $this->assertArrayNotHasKey('loan_still_unpaid', $this->remindersOn('2026-02-20')['counts']);
    }

    public function test_no_weekly_reminder_is_sent_between_the_weekly_days(): void
    {
        $this->assertArrayNotHasKey('loan_still_unpaid', $this->remindersOn('2026-02-25')['counts']);
    }

    public function test_an_admin_can_change_how_often_the_reminder_repeats(): void
    {
        $this->saveRepeatEvery(3);

        $this->assertSame('3', AutoReminders::settings()['sms_unpaid_every']);
        $this->assertSame(1, $this->remindersOn('2026-02-24')['counts']['loan_still_unpaid']['test']);
    }

    public function test_a_short_repeat_still_waits_until_the_penalty_days_are_over(): void
    {
        $this->saveRepeatEvery(3);

        $this->assertArrayNotHasKey('loan_still_unpaid', $this->remindersOn('2026-02-21')['counts']);
    }

    public function test_the_reminders_page_shows_the_repeat_setting_and_the_template(): void
    {
        $admin = User::factory()->create(['locale' => 'en']);
        $admin->givePermissionTo(['View SMS', 'Send SMS']);

        $this->actingAs($admin)->get(route('sms.templates'))
            ->assertOk()
            ->assertSee('Unpaid loan reminder every (days)')
            ->assertSee('name="sms_unpaid_every"', false)
            ->assertSee('Loan still unpaid');
    }

    private function saveRepeatEvery(int $days): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(['View SMS', 'Send SMS']);

        $this->actingAs($admin)->put(route('sms.reminders.settings'), [
            'sms_auto' => '1',
            'sms_send_time' => '08:00',
            'sms_days_before' => 3,
            'sms_days_after' => 1,
            'sms_summary_day' => 1,
            'sms_unpaid_every' => $days,
        ])->assertRedirect(route('sms.templates'));
    }
}
