<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Services\Sms\MshastraGateway;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SMS pages: overview (status, credit, this month), message log and test SMS.
 * Templates have their own controller.
 */
class SmsController extends Controller
{
    public function index(MshastraGateway $sms): View
    {
        $status = $this->status($sms, true);

        // This month at a glance
        $monthStart = now('Africa/Dar_es_Salaam')->startOfMonth()->setTimezone(config('app.timezone'));
        $month = SmsMessage::where('created_at', '>=', $monthStart)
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

        $lastMessage = SmsMessage::latest('id')->first();

        return view('sms.index', compact('status', 'stats', 'lastMessage'));
    }

    public function log(Request $request): View
    {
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
            ->paginate(25)
            ->withQueryString();

        return view('sms.log', compact('messages', 'filter', 'search'));
    }

    public function testForm(MshastraGateway $sms): View
    {
        $status = $this->status($sms);
        $groupName = Setting::where('name', 'group_name')->value('value');
        $recentTests = SmsMessage::where('type', 'test')->latest('id')->limit(5)->get();

        return view('sms.test', compact('status', 'groupName', 'recentTests'));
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
     * @return array{live: bool, configured: bool, sender_id: ?string, balance: ?string}
     */
    private function status(MshastraGateway $sms, bool $withBalance = false): array
    {
        return [
            'live' => $sms->isLive(),
            'configured' => $sms->isConfigured(),
            'sender_id' => $sms->senderId(),
            'balance' => $withBalance && $sms->isLive() ? $sms->balance() : null,
            'balance_error' => $sms->lastBalanceError,
        ];
    }
}
