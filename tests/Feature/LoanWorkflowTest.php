<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentType;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * An administrator enters a loan once the money is given out: it is live at once, with no
 * application or approval step.
 */
class LoanWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The expenses table predates this app's migrations, so the test database lacks it.
        if (! Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table) {
                $table->id();
                $table->decimal('amount', 20, 2);
                $table->dateTime('created_at');
            });
        }

        Carbon::setTestNow('2026-03-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function loanType(): LoanType
    {
        return LoanType::create([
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
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(['View Loans', 'Manage Loans']);

        return $admin;
    }

    private function recordedLoan(string $releasedOn = '2026-03-15', int $months = 6, ?Member $member = null): Loan
    {
        return app(LoanService::class)->record($member ?? Member::factory()->create(), $this->loanType(), 100000, $months, $releasedOn, PaymentMethod::first()->id, User::factory()->create());
    }

    /**
     * @return array<string, mixed>
     */
    private function form(Member $member, array $overrides = []): array
    {
        return [
            'member_id' => $member->id,
            'loan_type_id' => $this->loanType()->id,
            'amount' => 100000,
            'duration_months' => 6,
            'disbursed_on' => '2026-01-15',
            'payment_method_id' => PaymentMethod::first()->id,
            'reference' => 'MK-123',
            ...$overrides,
        ];
    }

    private function repayment(Loan $loan): Payment
    {
        return Payment::create([
            'member_id' => $loan->member_id,
            'payment_method_id' => PaymentMethod::first()->id,
            'payment_type_id' => PaymentType::where('name', 'Loan Repayment')->value('id'),
            'loan_id' => $loan->id,
            'amount' => 10000,
            'paid_on' => '2026-03-18',
        ]);
    }

    public function test_f_an_admin_records_a_loan_that_is_live_at_once(): void
    {
        $member = Member::factory()->create();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('loans.store'), $this->form($member));

        $loan = Loan::firstOrFail();
        $response->assertRedirect(route('loans.show', $loan));
        $this->assertSame(Loan::STATUS_DISBURSED, $loan->status);
        $this->assertSame('2026-01-15', $loan->disbursed_on->toDateString());
        $this->assertSame($admin->id, (int) $loan->disbursed_by);
        $this->assertSame('MK-123', $loan->disbursement_reference);
        $this->assertSame('2026-01-15', $loan->statusHistory->first()->created_at->toDateString());
    }

    public function test_f_only_a_user_who_manages_loans_can_record_one(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');

        $response = $this->actingAs($treasurer)->post(route('loans.store'), $this->form(Member::factory()->create()));

        $response->assertForbidden();
        $this->assertSame(0, Loan::count());
    }

    public function test_f_a_release_date_in_the_future_is_rejected(): void
    {
        $response = $this->actingAs($this->admin())->post(route('loans.store'), $this->form(Member::factory()->create(), ['disbursed_on' => '2026-03-21']));

        $response->assertSessionHasErrors('disbursed_on');
        $this->assertSame(0, Loan::count());
    }

    public function test_g_the_schedule_has_monthly_due_dates_from_the_release_date(): void
    {
        $installments = $this->recordedLoan('2026-01-15')->installments;

        $this->assertCount(6, $installments);
        $this->assertSame('2026-02-15', $installments[0]->due_date->toDateString());
        $this->assertSame('2026-03-15', $installments[1]->due_date->toDateString());
        $this->assertSame('2026-07-15', $installments[5]->due_date->toDateString());
    }

    public function test_g_a_back_dated_loan_past_its_end_is_charged_penalties_straight_away(): void
    {
        $loan = $this->recordedLoan('2026-01-10', 1);

        $this->assertSame(['2026-02-11', '2026-03-11'], $loan->penalties->map(fn ($p) => $p->charged_on->toDateString())->all());
    }

    public function test_g_the_preview_dates_installments_from_the_release_date(): void
    {
        $member = Member::factory()->create();

        $response = $this->actingAs($this->admin())->getJson(route('loans.preview', $this->form($member)));

        $response->assertOk()
            ->assertJsonPath('within_limits', true)
            ->assertJsonPath('has_active_loan', false)
            ->assertJsonPath('installments.0.due_date', '2026-02-15');
    }

    public function test_m_an_admin_can_correct_the_release_date(): void
    {
        $loan = $this->recordedLoan('2026-03-15');

        $response = $this->actingAs($this->admin())->put(route('loans.disbursement-date', $loan), ['disbursed_on' => '2026-03-01']);

        $response->assertRedirect();
        $this->assertSame('2026-04-01', $loan->installments()->first()->due_date->toDateString());
        $this->assertSame('2026-03-01', $loan->statusHistory()->whereNull('from_status')->first()->created_at->toDateString());
    }

    public function test_m_an_admin_can_delete_a_loan_that_has_no_repayments(): void
    {
        $loan = $this->recordedLoan();

        $response = $this->actingAs($this->admin())->delete(route('loans.destroy', $loan));

        $response->assertRedirect(route('loans.index'));
        $this->assertModelMissing($loan);
        $this->assertDatabaseMissing('loan_installments', ['loan_id' => $loan->id]);
    }

    public function test_m_a_loan_with_a_repayment_cannot_be_deleted(): void
    {
        $loan = $this->recordedLoan();
        $this->repayment($loan);

        $response = $this->actingAs($this->admin())->delete(route('loans.destroy', $loan));

        $response->assertSessionHasErrors('loan');
        $this->assertModelExists($loan);
    }

    public function test_m_a_loan_whose_only_repayment_was_removed_can_be_deleted(): void
    {
        $loan = $this->recordedLoan();
        $payment = $this->repayment($loan);
        $payment->delete();

        $this->actingAs($this->admin())->delete(route('loans.destroy', $loan));

        $this->assertModelMissing($loan);
        $this->assertNull(Payment::withTrashed()->find($payment->id)->loan_id);
    }

    public function test_m_only_a_user_who_manages_loans_can_delete_one(): void
    {
        $loan = $this->recordedLoan();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('View Loans');

        $response = $this->actingAs($viewer)->delete(route('loans.destroy', $loan));

        $response->assertForbidden();
        $this->assertModelExists($loan);
    }

    public function test_n_there_are_no_application_approval_or_guarantor_routes(): void
    {
        foreach (['account.loans.create', 'account.loans.store', 'account.loans.cancel', 'account.guarantees.index', 'loans.approve', 'loans.reject', 'loans.disburse', 'loans.cancel', 'loans.guarantors.store'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
    }

    public function test_n_the_staff_pages_show_a_recorded_loan(): void
    {
        $loan = $this->recordedLoan();
        $admin = $this->admin();
        $admin->givePermissionTo(Permission::findOrCreate('View Members', 'web'));

        $this->actingAs($admin)->get(route('loans.index'))->assertOk()->assertSee('Record loan')->assertSee($loan->member->name);
        $this->actingAs($admin)->get(route('loans.create'))->assertOk()->assertSee('Released on');
        $this->actingAs($admin)->get(route('loans.show', $loan))->assertOk()->assertSee('Delete loan')->assertSee('Correct date');
        $this->actingAs($admin)->get(route('members.show', $loan->member))->assertOk()->assertDontSee('Guarantees given');
        $this->actingAs($admin)->get(route('home'))->assertOk()->assertDontSee('Approved');
    }

    public function test_n_a_member_sees_their_loan_but_cannot_apply_for_one(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->create();
        $user->assignRole('Member Login');
        $member->user_id = $user->id;
        $member->save();

        $this->actingAs($user)->get(route('account.statement'))->assertOk()->assertSee('No active loan')->assertDontSee('Apply for a loan');

        $loan = $this->recordedLoan(member: $member);

        $this->actingAs($user)->get(route('account.statement'))->assertOk()->assertSee('View loan')->assertDontSee('Guarantee');
        $this->actingAs($user)->get(route('account.loans.index'))->assertOk()->assertDontSee('Apply for a loan');
        $this->actingAs($user)->get(route('account.loans.show', $loan))->assertOk()->assertSee('Total to pay');
    }
}
