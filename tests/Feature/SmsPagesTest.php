<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SmsMessage;
use App\Models\SmsPurchase;
use App\Models\SmsTemplate;
use App\Models\SmsUsageSummary;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SmsPagesTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string ...$permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }

        return $user;
    }

    public function test_the_messages_page_lists_and_filters_the_log(): void
    {
        app(SmsSender::class)->send('255712345678', 'Habari ya leo', 'custom');
        $user = $this->staff('View SMS');

        $this->actingAs($user)->get(route('sms.index'))->assertOk()->assertSee('Habari ya leo');
        $this->actingAs($user)->get(route('sms.index', ['status' => 'failed']))->assertOk()->assertDontSee('Habari ya leo');
        $this->actingAs($user)->get(route('sms.index', ['q' => 'leo']))->assertOk()->assertSee('Habari ya leo');
    }

    public function test_every_sms_page_opens_in_both_languages(): void
    {
        $user = $this->staff('View SMS', 'Send SMS', 'View Members');

        foreach (['sw', 'en'] as $locale) {
            foreach ([route('sms.index'), route('sms.setup'), route('sms.purchases'), route('sms.templates'), route('sms.templates', ['edit' => 'loan_overdue']), route('sms.send')] as $url) {
                $this->actingAs($user)->withSession(['locale' => $locale])->get($url)->assertOk();
            }
        }
    }

    public function test_view_only_staff_get_no_sending_or_editing_controls(): void
    {
        $user = $this->staff('View SMS');

        $this->actingAs($user)->get(route('sms.index'))->assertDontSee(route('sms.send'));
        $this->actingAs($user)->get(route('sms.setup'))->assertOk()->assertDontSee('name="test_phone"', false)->assertDontSee('name="older_than"', false);
        $this->actingAs($user)->get(route('sms.purchases'))->assertOk()->assertDontSee('name="sms_count"', false);
        $this->actingAs($user)->get(route('sms.templates'))->assertOk()->assertDontSee('name="mode"', false);
        $this->actingAs($user)->put(route('sms.templates.switch', 'loan_overdue'))->assertForbidden();
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        $user = $this->staff('View SMS');

        $this->actingAs($user)->get('/sms/log?status=failed')->assertRedirect(route('sms.index', ['status' => 'failed']));
        $this->actingAs($user)->get('/sms/history')->assertRedirect(route('sms.setup'));
        $this->actingAs($user)->get('/sms/test')->assertRedirect(route('sms.setup'));
    }

    public function test_the_switch_turns_a_reminder_off_and_on_without_touching_its_wording(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');
        $body = SmsTemplate::for('loan_overdue')->body;

        $this->actingAs($user)->put(route('sms.templates.switch', 'loan_overdue'))->assertRedirect();
        $this->assertFalse(SmsTemplate::for('loan_overdue')->enabled);
        $this->assertSame($body, SmsTemplate::for('loan_overdue')->body);

        $this->actingAs($user)->put(route('sms.templates.switch', 'loan_overdue'), ['enabled' => '1'])->assertRedirect();
        $this->assertTrue(SmsTemplate::for('loan_overdue')->enabled);
    }

    public function test_saving_the_wording_does_not_turn_a_reminder_back_on(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');
        SmsTemplate::for('loan_overdue')->update(['enabled' => false]);

        $this->actingAs($user)->put(route('sms.templates.update', 'loan_overdue'), ['body' => 'Habari {name}'])
            ->assertRedirect(route('sms.templates', ['edit' => 'loan_overdue']));

        $this->assertSame('Habari {name}', SmsTemplate::for('loan_overdue')->body);
        $this->assertFalse(SmsTemplate::for('loan_overdue')->enabled);
    }

    public function test_every_reminder_is_listed_in_one_group(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(SmsTemplate::DEFAULTS), array_merge(...array_values(SmsTemplate::GROUPS)));
    }

    public function test_sending_to_chosen_members_ends_on_the_messages_page(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');
        $member = Member::factory()->create(['phone' => '255712345678']);

        $this->actingAs($user)->post(route('sms.send.store'), ['audience' => 'chosen', 'member_ids' => [$member->id], 'message' => 'Habari {name}'])
            ->assertRedirect(route('sms.index'));

        $this->assertSame('Habari '.$member->name, SmsMessage::sole()->message);
    }

    public function test_staff_can_delete_one_message_from_the_log(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');
        app(SmsSender::class)->send('255712345678', 'Delete me', 'custom');
        $sms = SmsMessage::sole();

        $this->actingAs($user)->delete(route('sms.destroy', $sms))->assertRedirect();

        $this->assertDatabaseMissing('sms_messages', ['id' => $sms->id]);
    }

    public function test_view_only_staff_cannot_delete_a_message(): void
    {
        $user = $this->staff('View SMS');
        app(SmsSender::class)->send('255712345678', 'Keep me', 'custom');
        $sms = SmsMessage::sole();

        $this->actingAs($user)->delete(route('sms.destroy', $sms))->assertForbidden();

        $this->assertDatabaseHas('sms_messages', ['id' => $sms->id]);
    }

    public function test_cleanup_accepts_a_short_period_and_keeps_newer_messages(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');
        app(SmsSender::class)->send('255712345678', 'Recent', 'custom');
        $old = SmsMessage::sole();
        $old->created_at = now()->subWeeks(3);
        $old->save();

        $this->actingAs($user)->delete(route('sms.log.cleanup'), ['older_than' => '2w'])->assertRedirect(route('sms.setup'));

        $this->assertDatabaseMissing('sms_messages', ['id' => $old->id]);
    }

    public function test_cleanup_rejects_an_unknown_period(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');

        $this->actingAs($user)->delete(route('sms.log.cleanup'), ['older_than' => '5m'])->assertSessionHasErrors('older_than');
    }

    public function test_recording_a_purchase_adds_to_the_sms_credit_shown(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');

        $this->actingAs($user)->post(route('sms.purchases.store'), [
            'sms_count' => 1000,
            'price' => 50000,
            'purchased_on' => '2026-12-01',
        ])->assertRedirect(route('sms.purchases'));

        $this->assertDatabaseHas('sms_purchases', ['sms_count' => 1000, 'price' => 50000.00]);
        $this->actingAs($user)->get(route('sms.purchases'))->assertOk()->assertSee('1,000');
        $this->actingAs($user)->get(route('sms.setup'))->assertOk()->assertSee('1,000');
    }

    public function test_sms_credit_goes_down_as_sms_are_sent(): void
    {
        $user = $this->staff('View SMS', 'Send SMS');
        SmsPurchase::create(['sms_count' => 100, 'price' => 1000, 'purchased_on' => now()->toDateString()]);
        SmsUsageSummary::record(now(), SmsMessage::STATUS_SENT, 30);

        $this->actingAs($user)->get(route('sms.setup'))->assertOk()->assertSee('70');
    }

    public function test_view_only_staff_cannot_record_a_purchase(): void
    {
        $user = $this->staff('View SMS');

        $this->actingAs($user)->post(route('sms.purchases.store'), ['sms_count' => 100, 'price' => 1000])->assertForbidden();
    }
}
