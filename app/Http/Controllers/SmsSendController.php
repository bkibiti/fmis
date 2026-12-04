<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Services\MemberArrears;
use App\Services\Sms\MshastraGateway;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * SMS > Send message: staff write a message and choose who gets it
 * (all members, members in arrears, or chosen members).
 */
class SmsSendController extends Controller
{
    /** Placeholders a custom message may use. */
    public const PLACEHOLDERS = ['name', 'group', 'total'];

    public function create(MshastraGateway $sms, MemberArrears $arrears): View
    {
        $owing = $arrears->all();

        $members = Member::query()->orderBy('name')->get(['id', 'name', 'phone', 'phone2', 'sms_to'])
            ->map(fn (Member $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'phone' => $m->smsNumbers()[0] ?? null,
                'numbers' => count($m->smsNumbers()),
                'owed' => $owing[$m->id] ?? 0.0,
            ]);

        $reachable = $members->whereNotNull('phone');
        $counts = [
            'all' => $reachable->count(),
            'arrears' => $reachable->filter(fn ($m) => $m['owed'] > 0)->count(),
            'no_phone' => $members->whereNull('phone')->count(),
        ];

        $live = $sms->isLive();
        $groupName = Setting::where('name', 'group_name')->value('value') ?: 'Kikundi';

        return view('sms.send', compact('members', 'counts', 'live', 'groupName'));
    }

    public function store(Request $request, SmsSender $sender, MemberArrears $arrears): RedirectResponse
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(['all', 'arrears', 'chosen'])],
            'member_ids' => ['required_if:audience,chosen', 'array'],
            'member_ids.*' => ['integer'],
            'message' => ['required', 'string', 'max:459'],
        ], [
            'member_ids.required_if' => __('Choose at least one member.'),
        ]);

        $owing = $arrears->all();
        $groupName = Setting::where('name', 'group_name')->value('value') ?: 'Kikundi';

        $members = Member::query()->orderBy('name')
            ->when($data['audience'] === 'chosen', fn ($q) => $q->whereIn('id', $data['member_ids']))
            ->when($data['audience'] === 'arrears', fn ($q) => $q->whereIn('id', array_keys($owing)))
            ->get();

        if ($members->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => __('Nobody to send to.')]);
        }

        @set_time_limit(0);

        $counts = ['sent' => 0, 'test' => 0, 'failed' => 0, 'no_phone' => 0];
        foreach ($members as $member) {
            if ($member->smsNumbers() === []) {
                $counts['no_phone']++;

                continue;
            }

            $text = strtr($data['message'], [
                '{name}' => $member->name,
                '{group}' => $groupName,
                '{total}' => formatAmount($owing[$member->id] ?? 0),
            ]);

            foreach ($sender->sendToMember($member, $text, 'custom') as $sms) {
                $counts[$sms->status === SmsMessage::STATUS_FAILED ? 'failed' : $sms->status]++;
            }
        }

        $parts = [];
        if ($counts['sent']) {
            $parts[] = __(':count sent', ['count' => $counts['sent']]);
        }
        if ($counts['test']) {
            $parts[] = __(':count logged in test mode', ['count' => $counts['test']]);
        }
        if ($counts['failed']) {
            $parts[] = __(':count failed', ['count' => $counts['failed']]);
        }
        if ($counts['no_phone']) {
            $parts[] = __(':count skipped (no valid phone)', ['count' => $counts['no_phone']]);
        }

        session()->flash($counts['failed'] && ! $counts['sent'] && ! $counts['test'] ? 'alert-danger' : 'alert-success', __('Message: :result.', ['result' => implode(', ', $parts)]));

        return redirect()->route('sms.log', $counts['failed'] ? ['status' => 'failed'] : []);
    }
}
