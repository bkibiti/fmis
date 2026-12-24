<?php

namespace Tests\Feature;

use App\Models\SmsMessage;
use App\Models\SmsUsageSummary;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmsUsageSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_sending_an_sms_records_it_in_the_permanent_usage_summary(): void
    {
        $sender = app(SmsSender::class);

        $sender->send('255712345678', 'Hello there', 'custom');
        $sender->send('255712345679', 'Hello again', 'custom');

        $period = now()->startOfMonth()->toDateString();

        $this->assertDatabaseHas('sms_usage_summary', [
            'period' => $period,
            'status' => SmsMessage::STATUS_TEST,
            'messages' => 2,
        ]);
    }

    public function test_deleting_the_message_log_does_not_lose_the_usage_summary(): void
    {
        $sender = app(SmsSender::class);
        $sender->send('255712345678', 'Hello there', 'custom');

        SmsMessage::query()->delete();

        $period = now()->startOfMonth()->toDateString();
        $this->assertSame(0, SmsMessage::count());
        $this->assertDatabaseHas('sms_usage_summary', [
            'period' => $period,
            'status' => SmsMessage::STATUS_TEST,
            'messages' => 1,
        ]);
    }

    public function test_the_usage_page_shows_the_permanent_counts(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('View SMS');

        SmsUsageSummary::record(now(), SmsMessage::STATUS_SENT, 2);
        SmsUsageSummary::record(now(), SmsMessage::STATUS_SENT, 1);
        SmsUsageSummary::record(now(), SmsMessage::STATUS_FAILED, 1);

        $response = $this->actingAs($user)->get(route('sms.setup'));

        $response->assertOk();
        $response->assertSee('2');
        $response->assertSee('1');
    }
}
