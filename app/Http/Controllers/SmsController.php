<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsPurchase;
use App\Models\SmsUsageSummary;
use App\Services\Sms\AutoReminders;
use App\Services\Sms\MshastraGateway;
use App\Services\Sms\SmsSender;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * SMS pages: Messages (the log and this month's counts) and Usage and set-up (account,
 * SMS credit, monthly counts, test SMS, clean-up). Sending and reminders have their own
 * controllers.
 */
class SmsController extends Controller
{
    /** Log clean-up choices: key => [unit, amount]. The monthly counts are kept regardless. */
    private const CLEANUP_PERIODS = [
        '1w' => ['weeks', 1],
        '2w' => ['weeks', 2],
        '1m' => ['months', 1],
        '2m' => ['months', 2],
        '3m' => ['months', 3],
        '6m' => ['months', 6],
        '12m' => ['months', 12],
        '24m' => ['months', 24],
    ];

    /** Messages: every SMS the app has sent, with this month's counts beside it. */
    public function index(Request $request, MshastraGateway $sms): View
    {
        $perPage = in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;
        $filter = in_array($request->query('status'), ['sent', 'failed', 'test'], true) ? $request->query('status') : 'all';
        $search = trim((string) $request->query('q', ''));

        $messages = SmsMessage::with('member:id,name')
            ->when($filter !== 'all', fn ($q) => $q->where('status', $filter))
            ->when($search !== '', function ($q) use ($search) {
                $phone = Member::normalizePhone($search) ?? preg_replace('/\D/', '', $search);

                $q->where(function ($qq) use ($search, $phone) {
                    $qq->whereHas('member', fn ($m) => $m->where('name', 'like', "%{$search}%"))
                        ->orWhere('message', 'like', "%{$search}%");
                    if ($phone !== '') {
                        $qq->orWhere('phone', 'like', "%{$phone}%");
                    }
                });
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $byStatus = SmsMessage::selectRaw('status, COUNT(*) as messages')->groupBy('status')->pluck('messages', 'status');
        $counts = ['all' => (int) $byStatus->sum()];
        foreach ([SmsMessage::STATUS_SENT, SmsMessage::STATUS_FAILED, SmsMessage::STATUS_TEST] as $status) {
            $counts[$status] = (int) ($byStatus[$status] ?? 0);
        }

        // This month at a glance
        $now = now(AutoReminders::TZ);
        $month = SmsMessage::where('created_at', '>=', $now->copy()->startOfMonth()->setTimezone(config('app.timezone')))
            ->selectRaw('status, COUNT(*) as messages, SUM(segments) as parts')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $stats = [
            'sent' => (int) ($month[SmsMessage::STATUS_SENT]->messages ?? 0),
            'parts' => (int) ($month[SmsMessage::STATUS_SENT]->parts ?? 0),
            'failed' => (int) ($month[SmsMessage::STATUS_FAILED]->messages ?? 0),
            'test' => (int) ($month[SmsMessage::STATUS_TEST]->messages ?? 0),
        ];

        $noPhone = Member::query()->get(['id', 'phone', 'phone2', 'sms_to'])
            ->filter(fn (Member $member) => $member->smsNumbers() === [])
            ->count();

        $reminders = AutoReminders::settings();
        $nextReminders = [
            'on' => $reminders['sms_auto'] === '1',
            'today' => $now->format('H:i') < $reminders['sms_send_time'],
            'time' => $reminders['sms_send_time'],
        ];

        $live = $sms->isLive();

        return view('sms.index', compact('messages', 'filter', 'search', 'perPage', 'counts', 'stats', 'noPhone', 'nextReminders', 'live'));
    }

    /** Delete log entries older than the chosen period. The monthly counts are kept. */
    public function cleanup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'older_than' => ['required', Rule::in(array_keys(self::CLEANUP_PERIODS))],
        ]);

        $deleted = SmsMessage::where('created_at', '<', self::cleanupCutoff($data['older_than']))->delete();

        session()->flash('alert-success', __(':count old messages deleted from the log.', ['count' => number_format($deleted)]));

        return redirect()->route('sms.setup');
    }

    /** Delete a single message from the log. The monthly counts are kept. */
    public function destroy(SmsMessage $sms): RedirectResponse
    {
        $sms->delete();

        session()->flash('alert-success', __('Message deleted from the log.'));

        return back();
    }

    /**
     * Usage and set-up: provider account, SMS credit, monthly counts, test SMS and log
     * clean-up. The counts come from sms_usage_summary, so they survive the clean-up, which
     * only deletes from sms_messages.
     */
    public function setup(MshastraGateway $sms): View
    {
        $status = $this->status($sms);
        $groupName = Setting::where('name', 'group_name')->value('value');
        $credit = self::creditSummary();

        $months = SmsUsageSummary::query()
            ->selectRaw('period, status, messages, segments')
            ->get()
            ->groupBy('period')
            ->sortKeysDesc()
            ->map(function ($rows, $period) {
                $byStatus = $rows->keyBy('status');

                return [
                    'period' => Carbon::parse($period),
                    'sent' => (int) ($byStatus[SmsMessage::STATUS_SENT]->messages ?? 0),
                    'parts' => (int) ($byStatus[SmsMessage::STATUS_SENT]->segments ?? 0),
                    'failed' => (int) ($byStatus[SmsMessage::STATUS_FAILED]->messages ?? 0),
                    'test' => (int) ($byStatus[SmsMessage::STATUS_TEST]->messages ?? 0),
                ];
            })
            ->values();

        $totals = [
            'sent' => $months->sum('sent'),
            'parts' => $months->sum('parts'),
            'failed' => $months->sum('failed'),
            'test' => $months->sum('test'),
        ];

        // Clean-up choices: key => [label, how many messages are older than that].
        $cleanup = collect(self::CLEANUP_PERIODS)->map(fn ($period, $key) => [
            'label' => self::cleanupLabel($key),
            'count' => SmsMessage::where('created_at', '<', self::cleanupCutoff($key))->count(),
        ]);

        return view('sms.setup', compact('status', 'groupName', 'credit', 'months', 'totals', 'cleanup'));
    }

    /**
     * SMS credit: what has been bought from the provider and what it's gone on. The used
     * figure comes from sms_usage_summary, so it survives the message log clean-up.
     */
    public function purchases(MshastraGateway $sms): View
    {
        $live = $sms->isLive();
        $credit = self::creditSummary();
        $purchases = SmsPurchase::latest('purchased_on')->latest('id')->get();

        return view('sms.purchases', compact('live', 'credit', 'purchases'));
    }

    /** Record SMS credit bought from the provider: how many and what was paid. */
    public function storePurchase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sms_count' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0'],
            'purchased_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        SmsPurchase::create([
            'sms_count' => $data['sms_count'],
            'price' => $data['price'],
            'purchased_on' => $data['purchased_on'] ?? now()->toDateString(),
            'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        session()->flash('alert-success', __(':count SMS added to credit.', ['count' => number_format($data['sms_count'])]));

        return redirect()->route('sms.purchases');
    }

    /** @return array{purchased: int, used: int, remaining: int} */
    private static function creditSummary(): array
    {
        $purchased = (int) SmsPurchase::sum('sms_count');
        $used = (int) SmsUsageSummary::where('status', SmsMessage::STATUS_SENT)->sum('segments');

        return ['purchased' => $purchased, 'used' => $used, 'remaining' => $purchased - $used];
    }

    public function sendTest(Request $request, SmsSender $sender): RedirectResponse
    {
        $data = $request->validate([
            'test_phone' => 'required|string|max:20',
            'test_message' => 'required|string|max:480',
        ]);

        $member = ($phone = Member::normalizePhone($data['test_phone']))
            ? Member::where('phone', $phone)->orWhere('phone2', $phone)->first()
            : null;
        $sms = $sender->send($data['test_phone'], $data['test_message'], 'test', $member);

        if ($sms->status === SmsMessage::STATUS_TEST) {
            session()->flash('alert-success', __('Test mode: the SMS to :phone was written to the log, not sent.', ['phone' => $sms->phone]));
        } elseif ($sms->status === SmsMessage::STATUS_SENT) {
            session()->flash('alert-success', __('SMS sent to :phone.', ['phone' => $sms->phone]));
        } else {
            session()->flash('alert-danger', __('SMS not sent: :reason', ['reason' => $sms->response]));
        }

        return back()->withInput($request->only('test_phone', 'test_message'));
    }

    /**
     * @return array{live: bool, configured: bool, sender_id: ?string}
     */
    private function status(MshastraGateway $sms): array
    {
        return [
            'live' => $sms->isLive(),
            'configured' => $sms->isConfigured(),
            'sender_id' => $sms->senderId(),
        ];
    }

    private static function cleanupCutoff(string $key): Carbon
    {
        [$unit, $amount] = self::CLEANUP_PERIODS[$key];

        return $unit === 'weeks' ? now()->subWeeks($amount) : now()->subMonths($amount);
    }

    private static function cleanupLabel(string $key): string
    {
        [$unit, $amount] = self::CLEANUP_PERIODS[$key];

        if ($unit === 'weeks') {
            return trans_choice(':count week|:count weeks', $amount);
        }

        return $amount >= 12 && $amount % 12 === 0
            ? trans_choice(':count year|:count years', $amount / 12)
            : trans_choice(':count month|:count months', $amount);
    }
}
