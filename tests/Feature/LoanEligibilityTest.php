<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoanEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private LoanService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(LoanService::class);
    }

    private function loanType(array $overrides = []): LoanType
    {
        return LoanType::create([
            'name' => 'Standard',
            'interest_method' => LoanType::METHOD_MONTHLY_REDUCING,
            'interest_rate' => 2,
            'min_amount' => 50000,
            'max_amount' => 2000000,
            'min_duration_months' => 1,
            'max_duration_months' => 12,
            'penalty_percent' => 5,
            'is_active' => true,
            ...$overrides,
        ]);
    }

    private function record(Member $member, LoanType $loanType, float $amount, int $months): Loan
    {
        return $this->service->record($member, $loanType, $amount, $months, now()->toDateString(), PaymentMethod::first()->id, User::factory()->create());
    }

    public function test_c_a_member_with_an_unpaid_loan_cannot_be_given_another(): void
    {
        $member = Member::factory()->create();
        $loanType = $this->loanType();
        $this->record($member, $loanType, 100000, 6);

        $this->expectException(ValidationException::class);

        $this->record($member, $loanType, 100000, 6);
    }

    public function test_c_a_member_whose_loan_is_completed_can_be_given_another(): void
    {
        $member = Member::factory()->create();
        $loanType = $this->loanType();
        $first = $this->record($member, $loanType, 100000, 6);
        $first->status = Loan::STATUS_COMPLETED;
        $first->save();

        $second = $this->record($member, $loanType, 100000, 6);

        $this->assertSame(Loan::STATUS_DISBURSED, $second->status);
    }

    public function test_d_an_amount_outside_the_loan_type_limits_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->record(Member::factory()->create(), $this->loanType(), 3_000_000, 6);
    }

    public function test_d_a_duration_outside_the_loan_type_limits_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->record(Member::factory()->create(), $this->loanType(), 100000, 24);
    }

    public function test_d_an_inactive_loan_type_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->record(Member::factory()->create(), $this->loanType(['is_active' => false]), 100000, 6);
    }
}
