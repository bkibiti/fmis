<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentType;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * "Where the group fund is": money from "none"-type payments is listed under its own payment
 * type, never as loan interest.
 */
class GroupStatusMoneyTest extends TestCase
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
    }

    public function test_registration_fees_have_their_own_line_instead_of_counting_as_loan_interest(): void
    {
        $registration = $this->paymentType('Registration Fee', PaymentType::ROLE_NONE);
        $this->payment($registration, 100000);
        $this->payment($registration, 100000);
        $this->payment(PaymentType::where('name', 'Monthly Fee')->firstOrFail(), 5000);

        $response = $this->actingAs(User::factory()->create())->get(route('home'));

        $response->assertOk();
        $money = $response->viewData('status')['money'];
        $this->assertSame([['name' => 'Registration Fee', 'total' => 200000.0]], $money['other_payments']->all());
        $this->assertSame(0.0, $money['interest']);
        $this->assertSame(205000.0, $money['fund']);
        $response->assertSeeInOrder(['Fines collected', 'Registration Fee', '200,000', 'Loan interest']);
    }

    public function test_a_deleted_payment_is_left_out_of_its_line(): void
    {
        $registration = $this->paymentType('Registration Fee', PaymentType::ROLE_NONE);
        $this->payment($registration, 100000)->delete();

        $response = $this->actingAs(User::factory()->create())->get(route('home'));

        $response->assertOk();
        $this->assertSame([], $response->viewData('status')['money']['other_payments']->all());
    }

    private function paymentType(string $name, string $role): PaymentType
    {
        $type = new PaymentType;
        $type->name = $name;
        $type->ledger_role = $role;
        $type->is_active = true;
        $type->is_system = false;
        $type->save();

        return $type;
    }

    private function payment(PaymentType $type, float $amount): Payment
    {
        $payment = new Payment;
        $payment->member_id = Member::factory()->create()->id;
        $payment->payment_method_id = (PaymentMethod::first() ?? PaymentMethod::create(['name' => 'M-Koba', 'is_active' => true]))->id;
        $payment->payment_type_id = $type->id;
        $payment->amount = $amount;
        $payment->paid_on = now()->toDateString();
        $payment->save();

        return $payment;
    }
}
