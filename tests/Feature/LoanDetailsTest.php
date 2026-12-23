<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LoanDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function viewer(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('View Loans');
        $user->locale = 'en';
        $user->save();

        return $user;
    }

    private function recordedLoan(string $memberName): Loan
    {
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

        return app(LoanService::class)->record(Member::factory()->create(['name' => $memberName]), $loanType, 100000, 6, '2026-03-15', PaymentMethod::first()->id, User::factory()->create());
    }

    public function test_it_lists_every_loan_with_its_status_and_interest(): void
    {
        $loan = $this->recordedLoan('Asha Mwita');
        $interest = (float) $loan->installments()->sum('interest');

        $response = $this->actingAs($this->viewer())->get(route('loans.details'));

        $response->assertOk()
            ->assertSee('Asha Mwita')
            ->assertSee('Active')
            ->assertSee('of '.formatAmount($interest));
    }

    public function test_the_page_is_in_swahili_by_default(): void
    {
        $this->recordedLoan('Asha Mwita');
        $user = User::factory()->create();
        $user->givePermissionTo('View Loans');

        $response = $this->actingAs($user)->get(route('loans.details'));

        $response->assertOk()->assertSee('Maelezo ya mikopo')->assertSee('Riba iliyolipwa')->assertSee('Unaendelea');
    }

    public function test_the_status_filter_hides_loans_in_other_statuses(): void
    {
        $this->recordedLoan('Asha Mwita');

        $response = $this->actingAs($this->viewer())->get(route('loans.details', ['status' => 'completed']));

        $response->assertOk()->assertDontSee('Asha Mwita')->assertSee('No loans found.');
    }

    public function test_a_user_who_cannot_view_loans_is_refused(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('loans.details'));

        $response->assertForbidden();
    }
}
