<?php

namespace App\Services\Sms;

use App\Models\Member;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends SMS through MobiShastra's HTTP API (sendurl.aspx) and reads the credit balance.
 *
 * In test mode (MSHASTRA_LIVE=false) nothing is sent: the message is written to the log and
 * reported as successful, so the rest of the app can be tried without spending credit.
 */
class MshastraGateway
{
    /** Response codes returned when ShowError=C is passed. */
    private const CODES = [
        '000' => 'Sent',
        '001' => 'Invalid receiver',
        '003' => 'Invalid message',
        '005' => 'Authorization failed',
        '006' => 'Number is on Do Not Disturb',
        '007' => 'Cannot work out the country code',
        '008' => 'Empty receiver',
        '009' => 'Profile blocked',
        '010' => 'Invalid profile ID',
        '011' => 'Profile ID expired',
        '012' => 'Sender ID longer than 13 characters',
        '013' => 'Server error',
    ];

    /** Why the last balance() call returned null (MobiShastra's answer, or the error). */
    public ?string $lastBalanceError = null;

    public function isLive(): bool
    {
        return (bool) config('services.mshastra.live');
    }

    public function isConfigured(): bool
    {
        return filled(config('services.mshastra.user'))
            && filled(config('services.mshastra.password'))
            && filled(config('services.mshastra.sender_id'));
    }

    public function senderId(): ?string
    {
        return config('services.mshastra.sender_id');
    }

    /**
     * Send one SMS.
     *
     * @return array{ok: bool, test: bool, phone: ?string, code: ?string, message: string, raw: ?string}
     */
    public function send(string $phone, string $text): array
    {
        $number = Member::normalizePhone($phone);

        if ($number === null) {
            return $this->result(false, null, null, 'Invalid phone number: use 07XXXXXXXX or 2557XXXXXXXX');
        }

        $text = trim($text);
        if ($text === '') {
            return $this->result(false, $number, null, 'The message is empty');
        }

        if (! $this->isLive()) {
            Log::info('SMS (test mode, not sent)', ['to' => $number, 'sender' => $this->senderId(), 'text' => $text]);

            return $this->result(true, $number, 'TEST', 'Test mode: logged, not sent', null, true);
        }

        if (! $this->isConfigured()) {
            return $this->result(false, $number, null, 'SMS is not set up: add the MSHASTRA_ settings to .env');
        }

        try {
            $response = Http::timeout(20)->get($this->url('sendurl.aspx'), [
                'user' => config('services.mshastra.user'),
                'pwd' => config('services.mshastra.password'),
                'senderid' => $this->senderId(),
                'mobileno' => $number,
                'msgtext' => $text,
                'priority' => 'High',
                'CountryCode' => 'ALL',
                'ShowError' => 'C',
            ]);
        } catch (Throwable $e) {
            Log::warning('SMS send failed', ['to' => $number, 'error' => $e->getMessage()]);

            return $this->result(false, $number, null, 'Could not reach MobiShastra: '.$e->getMessage());
        }

        $raw = trim($response->body());
        $code = preg_match('/\b(\d{3})\b/', $raw, $m) && isset(self::CODES[$m[1]]) ? $m[1] : null;
        $ok = $response->successful() && ($code === '000' || stripos($raw, 'Send Successful') !== false);

        if (! $ok) {
            Log::warning('SMS rejected', ['to' => $number, 'response' => $raw]);
        }

        $message = $code !== null ? self::CODES[$code] : ($ok ? 'Sent' : ($raw !== '' ? $raw : 'No answer from MobiShastra'));

        return $this->result($ok, $number, $code ?? ($ok ? '000' : null), $message, $raw);
    }

    /**
     * Credit balance as MobiShastra reports it, or null when it can't be read.
     */
    public function balance(): ?string
    {
        $this->lastBalanceError = null;

        if (! $this->isConfigured()) {
            $this->lastBalanceError = 'SMS login details missing';

            return null;
        }

        try {
            $response = Http::timeout(8)->get($this->url('balance.aspx'), [
                'user' => config('services.mshastra.user'),
                'pwd' => config('services.mshastra.password'),
            ]);
        } catch (Throwable $e) {
            $this->lastBalanceError = 'Could not reach MobiShastra';

            return null;
        }

        $body = mb_substr(trim(strip_tags($response->body())), 0, 60);

        // A balance has a number in it; anything else ("Invalid Password", ...) is an error.
        if (! $response->successful() || ! preg_match('/\d/', $body)) {
            $this->lastBalanceError = $body !== '' ? $body : 'No answer from MobiShastra';

            return null;
        }

        return $body;
    }

    /**
     * How many SMS a text uses: 160 characters for one, 153 each when longer
     * (70 / 67 when the text has characters outside the normal SMS alphabet).
     */
    public static function segments(string $text): int
    {
        $length = mb_strlen($text);
        $unicode = preg_match('/[^\x0A\x0D\x20-\x7E£¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉÄÖÑÜ§¿äöñüà€]/u', $text) === 1;
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.mshastra.base_url'), '/').'/'.$path;
    }

    private function result(bool $ok, ?string $phone, ?string $code, string $message, ?string $raw = null, bool $test = false): array
    {
        return compact('ok', 'test', 'phone', 'code', 'message', 'raw');
    }
}
