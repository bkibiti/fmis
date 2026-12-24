<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\PaymentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * "View Shares" and "View Contributions" are independent permissions: holding one never
 * implies the other. Buying shares is a "Manage Shares" action, not a generic "Record
 * Payments" one, the same way loan repayments need their own "Record Loan Repayments"
 * on top of it (see PaymentController::validated()).
 */
class ShareAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_without_permission_is_forbidden_from_the_shares_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('shares.index'));

        $response->assertForbidden();
    }

    public function test_view_contributions_alone_does_not_grant_view_shares(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'View Contributions', 'guard_name' => 'web']));

        $response = $this->actingAs($user)->get(route('shares.index'));

        $response->assertForbidden();
    }

    public function test_a_user_with_view_shares_can_see_the_page_but_not_the_buy_button(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'View Shares', 'guard_name' => 'web']));

        $response = $this->actingAs($user)->get(route('shares.index'));

        $response->assertOk();
        $response->assertDontSee('Buy shares');
    }

    public function test_a_user_with_view_shares_and_record_payments_cannot_buy_shares(): void
    {
        $member = Member::factory()->create();
        $method = PaymentMethod::first();
        $sharesType = PaymentType::where('ledger_role', PaymentType::ROLE_SHARES)->firstOrFail();

        $user = User::factory()->create();
        $user->givePermissionTo(
            Permission::firstOrCreate(['name' => 'View Shares', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Record Payments', 'guard_name' => 'web']),
        );

        $response = $this->actingAs($user)->post(route('contributions.payments.store'), [
            'member_id' => $member->id,
            'payment_method_id' => $method->id,
            'payment_type_id' => $sharesType->id,
            'amount' => 1000,
            'paid_on' => now()->toDateString(),
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('payments', ['member_id' => $member->id]);
    }

    public function test_a_user_with_manage_shares_can_buy_shares(): void
    {
        $member = Member::factory()->create();
        $method = PaymentMethod::first();
        $sharesType = PaymentType::where('ledger_role', PaymentType::ROLE_SHARES)->firstOrFail();

        $user = User::factory()->create();
        $user->givePermissionTo(
            Permission::firstOrCreate(['name' => 'View Shares', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Record Payments', 'guard_name' => 'web']),
            Permission::firstOrCreate(['name' => 'Manage Shares', 'guard_name' => 'web']),
        );

        $response = $this->actingAs($user)->post(route('contributions.payments.store'), [
            'member_id' => $member->id,
            'payment_method_id' => $method->id,
            'payment_type_id' => $sharesType->id,
            'amount' => 1000,
            'paid_on' => now()->toDateString(),
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('payments', ['member_id' => $member->id, 'shares' => 1]);
    }
}
