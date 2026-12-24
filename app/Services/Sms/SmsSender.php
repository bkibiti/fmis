<?php

namespace App\Services\Sms;

use App\Models\Member;
use App\Models\SmsMessage;
use App\Models\SmsUsageSummary;

/**
 * Sends an SMS through the gateway and saves it in the message log. Everything in the app
 * that sends SMS goes through here, so every message is recorded.
 */
class SmsSender
{
    public function __construct(private MshastraGateway $gateway) {}

    /**
     * Send to the member's chosen number(s): main, second or both (see Member::smsNumbers).
     * The second number's reference gets "#2", so each number is protected from repeats
     * on its own.
     *
     * @return array<int, SmsMessage> one per number; empty when the member has no valid number
     */
    public function sendToMember(Member $member, string $text, string $type = 'custom', ?string $reference = null): array
    {
        $main = Member::normalizePhone($member->phone);
        $sent = [];

        foreach ($member->smsNumbers() as $number) {
            $ref = $reference === null ? null : ($number === $main ? $reference : $reference.'#2');
            $sent[] = $this->send($number, $text, $type, $member, $ref);
        }

        return $sent;
    }

    /**
     * @param  string|null  $reference  a key such as "due:123:soon"; with one, a message that
     *                                  was already sent (or logged in test mode) is not sent again
     */
    public function send(string $phone, string $text, string $type = 'custom', ?Member $member = null, ?string $reference = null): SmsMessage
    {
        if ($reference !== null) {
            $previous = SmsMessage::where('reference', $reference)
                ->whereIn('status', [SmsMessage::STATUS_SENT, SmsMessage::STATUS_TEST])
                ->first();

            if ($previous) {
                return $previous;
            }
        }

        $result = $this->gateway->send($phone, $text);
        $segments = MshastraGateway::segments(trim($text));
        $status = ! $result['ok'] ? SmsMessage::STATUS_FAILED : ($result['test'] ? SmsMessage::STATUS_TEST : SmsMessage::STATUS_SENT);

        $sms = SmsMessage::create([
            'member_id' => $member?->id,
            'phone' => $result['phone'] ?? mb_substr($phone, 0, 20),
            'message' => trim($text),
            'type' => $type,
            'reference' => $reference,
            'status' => $status,
            'response_code' => $result['code'],
            'response' => mb_substr($result['message'], 0, 255),
            'segments' => $segments,
            'sent_by' => auth()->id(),
        ]);

        // Kept permanently, independent of sms_messages, so the log clean-up never loses a count.
        SmsUsageSummary::record($sms->created_at, $status, $segments);

        return $sms;
    }
}
