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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Staff who are also members cannot record or delete their own loan; a Superuser can.
 */
class LoanSelfDealingTest extends TestCase
{
    use RefreshDatabase;

    private LoanService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(LoanService::class);
    }

    private function record(Member $member, User $actingUser): Loan
    {
        $loanType = LoanType::create([
            'name' => 'Standard',
            'interest_method' => LoanType::METHOD_FIXED,
            'interest_rate' => 5,
            'min_amount' => 1000,
            'max_amount' => 1_000_000,
            'min_duration_months' => 1,
            'max_duration_months' => 12,
            'penalty_percent' => 5,
            'is_active' => true,
        ]);

        return $this->service->record($member, $loanType, 100000, 6, now()->toDateString(), PaymentMethod::first()->id, $actingUser);
    }

    private function linkedUser(Member $member, ?string $role = null): User
    {
        $user = User::factory()->create();

        if ($role !== null) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }

        $member->user_id = $user->id;
        $member->save();

        return $user;
    }

    public function test_e_staff_cannot_record_their_own_loan(): void
    {
        $member = Member::factory()->create();
        $user = $this->linkedUser($member);

        $this->expectException(ValidationException::class);

        $this->record($member, $user);
    }

    public function test_e_staff_cannot_delete_their_own_loan(): void
    {
        $member = Member::factory()->create();
        $user = $this->linkedUser($member);
        $user->givePermissionTo('Manage Loans');
        $loan = $this->record($member, User::factory()->create());

        $response = $this->actingAs($user)->delete(route('loans.destroy', $loan));

        $response->assertSessionHasErrors('member_id');
        $this->assertModelExists($loan);
    }

    public function test_a_superuser_can_record_and_delete_their_own_loan(): void
    {
        $member = Member::factory()->create();
        $superuser = $this->linkedUser($member, 'Superuser');

        $loan = $this->record($member, $superuser);
        $this->assertSame(Loan::STATUS_DISBURSED, $loan->status);

        $this->service->delete($loan, $superuser);
        $this->assertModelMissing($loan);
    }
}
