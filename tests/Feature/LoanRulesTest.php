<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentType;
use App\Models\User;
use App\Services\LoanLedger;
use App\Services\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The group's two loans. Both: 10% interest and a 5% penalty on the remaining amount for each
 * day late, up to five days. Monthly loan: due after a month, or the interest only and the rest
 * a month later with 10% again. Two-month loan: 10% once, everything due by the second month.
 *
 * Loans here are released on 15 January 2026, so they are due 15 February / 15 March.
 */
class LoanRulesTest extends TestCase
{
    use RefreshDatabase;

    private const RELEASED_ON = '2026-01-15';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function loanType(string $method, int $maxMonths): LoanType
    {
        return LoanType::create([
            'name' => $method,
            'interest_method' => $method,
            'interest_rate' => 10,
            'min_amount' => 50000,
            'max_amount' => 500000,
            'min_duration_months' => 1,
            'max_duration_months' => $maxMonths,
            'penalty_percent' => 5,
            'installment_rounding' => 1000,
            'interest_rounding' => 100,
            'is_active' => true,
        ]);
    }

    private function monthlyLoan(float $amount = 100000): Loan
    {
        return $this->release($this->loanType(LoanType::METHOD_MONTHLY_ROLLOVER, 1), $amount, 1);
    }

    private function twoMonthLoan(float $amount = 500000): Loan
    {
        return $this->release($this->loanType(LoanType::METHOD_END_OF_TERM, 2), $amount, 2);
    }

    private function release(LoanType $type, float $amount, int $months): Loan
    {
        Carbon::setTestNow(self::RELEASED_ON);

        return app(LoanService::class)->record(Member::factory()->create(), $type, $amount, $months, self::RELEASED_ON, PaymentMethod::first()->id, User::factory()->create());
    }

    private function repay(Loan $loan, float $amount, string $paidOn): void
    {
        Payment::create([
            'member_id' => $loan->member_id,
            'payment_method_id' => PaymentMethod::first()->id,
            'payment_type_id' => PaymentType::where('name', 'Loan Repayment')->value('id'),
            'loan_id' => $loan->id,
            'amount' => $amount,
            'paid_on' => $paidOn,
        ]);

        app(LoanLedger::class)->rebuildForLoan($loan);
    }

    private function on(string $date, Loan $loan): Loan
    {
        Carbon::setTestNow($date.' 10:00:00');
        app(LoanLedger::class)->rebuildForLoan($loan);

        return $loan->fresh(['installments', 'penalties']);
    }

    /**
     * @return array<int, array{string, float, float, float}> due date, principal, interest, paid
     */
    private function schedule(Loan $loan): array
    {
        return $loan->installments->map(fn ($i) => [$i->due_date->toDateString(), (float) $i->principal, (float) $i->interest, (float) $i->amount_paid])->all();
    }

    /**
     * @return array<string, float> penalty amount by date
     */
    private function penalties(Loan $loan): array
    {
        return $loan->penalties->mapWithKeys(fn ($p) => [$p->charged_on->toDateString() => (float) $p->amount])->all();
    }

    public function test_a_monthly_loan_starts_as_one_payment_due_after_a_month(): void
    {
        $loan = $this->monthlyLoan()->load('installments', 'penalties');

        $this->assertSame([['2026-02-15', 100000.0, 10000.0, 0.0]], $this->schedule($loan));
        $this->assertSame(110000.0, $loan->outstandingBalance());
    }

    public function test_a_monthly_loan_repaid_on_the_due_date_is_completed_with_one_interest(): void
    {
        $loan = $this->monthlyLoan();
        $this->repay($loan, 110000, '2026-02-15');

        $loan = $this->on('2026-04-01', $loan);

        $this->assertSame(Loan::STATUS_COMPLETED, $loan->status);
        $this->assertCount(1, $loan->installments);
        $this->assertSame([], $this->penalties($loan));
    }

    public function test_paying_the_interest_on_time_moves_the_principal_to_a_second_month_without_penalty(): void
    {
        $loan = $this->monthlyLoan();
        $this->repay($loan, 10000, '2026-02-15');

        $loan = $this->on('2026-03-01', $loan);

        $this->assertSame([['2026-02-15', 0.0, 10000.0, 10000.0], ['2026-03-15', 100000.0, 10000.0, 0.0]], $this->schedule($loan));
        $this->assertSame([], $this->penalties($loan));
        $this->assertSame(110000.0, $loan->outstandingBalance());
    }

    public function test_interest_paid_three_days_late_is_penalised_on_the_whole_amount_for_three_days(): void
    {
        $loan = $this->monthlyLoan();
        $this->on('2026-02-18', $loan);
        $this->repay($loan, 26500, '2026-02-18');

        $loan = $this->on('2026-03-01', $loan);

        $this->assertSame(['2026-02-16' => 5500.0, '2026-02-17' => 5500.0, '2026-02-18' => 5500.0], $this->penalties($loan));
        $this->assertSame([['2026-02-15', 0.0, 10000.0, 10000.0], ['2026-03-15', 100000.0, 10000.0, 0.0]], $this->schedule($loan));
        $this->assertSame(110000.0, $loan->outstandingBalance());
    }

    public function test_a_monthly_loan_with_nothing_paid_is_penalised_for_five_days_after_each_due_date(): void
    {
        $loan = $this->on('2026-04-30', $this->monthlyLoan());

        $this->assertSame([
            '2026-02-16' => 5500.0, '2026-02-17' => 5500.0, '2026-02-18' => 5500.0, '2026-02-19' => 5500.0, '2026-02-20' => 5500.0,
            '2026-03-16' => 6000.0, '2026-03-17' => 6000.0, '2026-03-18' => 6000.0, '2026-03-19' => 6000.0, '2026-03-20' => 6000.0,
        ], $this->penalties($loan));
        // 100,000 principal + two months of interest + 27,500 and 30,000 of penalties.
        $this->assertSame(177500.0, $loan->outstandingBalance());
        $this->assertCount(2, $loan->installments);
    }

    public function test_principal_repaid_in_the_first_month_reduces_the_second_months_interest(): void
    {
        $loan = $this->monthlyLoan();
        $this->repay($loan, 60000, '2026-02-10');

        $loan = $this->on('2026-02-16', $loan);

        $this->assertSame([['2026-02-15', 50000.0, 10000.0, 60000.0], ['2026-03-15', 50000.0, 5000.0, 0.0]], $this->schedule($loan));
        $this->assertSame([], $this->penalties($loan));
    }

    public function test_rebuilding_a_monthly_loan_again_changes_nothing(): void
    {
        $loan = $this->monthlyLoan();
        $this->repay($loan, 20000, '2026-02-17');

        $first = $this->on('2026-04-30', $loan);
        $second = $this->on('2026-04-30', $loan);

        $this->assertSame($this->schedule($first), $this->schedule($second));
        $this->assertSame($this->penalties($first), $this->penalties($second));
    }

    public function test_removing_a_repayment_puts_a_completed_monthly_loan_into_its_second_month(): void
    {
        $loan = $this->monthlyLoan();
        $this->repay($loan, 110000, '2026-02-15');
        Payment::where('loan_id', $loan->id)->firstOrFail()->delete();

        $loan = $this->on('2026-02-25', $loan);

        $this->assertSame(Loan::STATUS_DISBURSED, $loan->status);
        $this->assertCount(2, $loan->installments);
    }

    public function test_a_two_month_loan_is_one_payment_with_interest_once(): void
    {
        $loan = $this->on('2026-03-15', $this->twoMonthLoan());

        $this->assertSame([['2026-03-15', 500000.0, 50000.0, 0.0]], $this->schedule($loan));
        $this->assertSame([], $this->penalties($loan));
    }

    public function test_a_late_two_month_loan_is_penalised_for_five_days_only(): void
    {
        $loan = $this->on('2026-06-01', $this->twoMonthLoan());

        $this->assertSame([
            '2026-03-16' => 27500.0, '2026-03-17' => 27500.0, '2026-03-18' => 27500.0, '2026-03-19' => 27500.0, '2026-03-20' => 27500.0,
        ], $this->penalties($loan));
        $this->assertCount(1, $loan->installments);
        $this->assertSame(687500.0, $loan->outstandingBalance());
    }

    public function test_the_daily_penalty_follows_the_remaining_amount(): void
    {
        $loan = $this->twoMonthLoan();
        // Paid on the second late day: both days are already charged, then 55,000 clears those
        // penalties and 250,000 comes off the loan.
        $this->repay($loan, 305000, '2026-03-17');

        $loan = $this->on('2026-06-01', $loan);

        $this->assertSame([
            '2026-03-16' => 27500.0, '2026-03-17' => 27500.0, '2026-03-18' => 15000.0, '2026-03-19' => 15000.0, '2026-03-20' => 15000.0,
        ], $this->penalties($loan));
    }

    public function test_correcting_the_release_date_of_a_two_month_loan_keeps_it_due_two_months_later(): void
    {
        $loan = $this->twoMonthLoan();

        app(LoanService::class)->changeDisbursementDate($loan, User::factory()->create(), '2026-01-01');

        $this->assertSame('2026-03-01', $loan->installments()->first()->due_date->toDateString());
    }

    public function test_correcting_the_release_date_of_a_monthly_loan_moves_both_months(): void
    {
        $loan = $this->on('2026-02-20', $this->monthlyLoan());

        $loan = app(LoanService::class)->changeDisbursementDate($loan, User::factory()->create(), '2026-01-01');

        $this->assertSame(['2026-02-01', '2026-03-01'], $loan->installments()->get()->map(fn ($i) => $i->due_date->toDateString())->all());
    }

    public function test_the_loan_page_explains_how_a_running_monthly_loan_is_repaid(): void
    {
        $loan = $this->monthlyLoan();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('View Loans');

        $this->actingAs($viewer)->get(route('loans.show', $loan))->assertOk()->assertSee('Interest of TZS 10,000 is due on 15 Feb 2026');

        $this->on('2026-02-16', $loan);

        $this->actingAs($viewer)->get(route('loans.show', $loan))->assertOk()->assertSee('everything still owed is due on 15 Mar 2026');
    }

    public function test_a_monthly_loan_type_must_be_for_one_month(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Manage Loan Types');

        $response = $this->actingAs($user)->post(route('loan-types.store'), [
            'name' => 'Monthly Loan',
            'interest_method' => LoanType::METHOD_MONTHLY_ROLLOVER,
            'interest_rate' => 10,
            'min_amount' => 50000,
            'max_amount' => 300000,
            'min_duration_months' => 1,
            'max_duration_months' => 2,
            'penalty_percent' => 5,
            'installment_rounding' => 1000,
            'interest_rounding' => 100,
        ]);

        $response->assertSessionHasErrors('max_duration_months');
        $this->assertSame(0, LoanType::count());
    }
}
