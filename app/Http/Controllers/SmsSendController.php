<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Services\MemberArrears;
use App\Services\Sms\MemberSmsValues;
use App\Services\Sms\MshastraGateway;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * SMS > Send message: staff write a message, or start from one of the reminder templates,
 * and choose who gets it (all members, members in arrears, members with a loan, or chosen
 * members). Each member's {placeholders} are filled in with their own figures.
 */
class SmsSendController extends Controller
{
    /** Placeholders a blank message may use (the "fee" set). */
    public const PLACEHOLDERS = ['name', 'group', 'total', 'month', 'amount', 'due_date', 'balance'];

    public function create(MshastraGateway $sms, MemberArrears $arrears, MemberSmsValues $values): View
    {
        $owing = $arrears->all();
        $vals = $values->all();

        $members = Member::query()->orderBy('name')->get(['id', 'name', 'phone', 'phone2', 'sms_to'])
            ->map(fn (Member $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'phone' => $m->smsNumbers()[0] ?? null,
                'numbers' => count($m->smsNumbers()),
                'owed' => $owing[$m->id] ?? 0.0,
                'has_loan' => ($vals[$m->id]['loan'] ?? null) !== null,
                'values' => $vals[$m->id] ?? ['fee' => [], 'loan' => null],
            ]);

        $reachable = $members->whereNotNull('phone');
        $counts = [
            'all' => $reachable->count(),
            'arrears' => $reachable->filter(fn ($m) => $m['owed'] > 0)->count(),
            'loans' => $reachable->filter(fn ($m) => $m['has_loan'])->count(),
            'no_phone' => $members->whereNull('phone')->count(),
        ];

        $templates = collect(array_keys(SmsTemplate::DEFAULTS))->map(fn ($key) => SmsTemplate::for($key))
            ->map(fn (SmsTemplate $t) => [
                'key' => $t->key,
                'name' => $t->name(),
                'body' => $t->body,
                'family' => MemberSmsValues::familyFor($t->key),
                'tags' => $t->placeholders(),
            ])->values();

        $live = $sms->isLive();

        return view('sms.send', compact('members', 'counts', 'live', 'templates'));
    }

    public function store(Request $request, SmsSender $sender, MemberArrears $arrears, MemberSmsValues $values): RedirectResponse
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(['all', 'arrears', 'loans', 'chosen'])],
            'member_ids' => ['required_if:audience,chosen', 'array'],
            'member_ids.*' => ['integer'],
            'message' => ['required', 'string', 'max:459'],
            'template' => ['nullable', Rule::in(array_keys(SmsTemplate::DEFAULTS))],
        ], [
            'member_ids.required_if' => __('Choose at least one member.'),
        ]);

        $owing = $arrears->all();
        $vals = $values->all();
        $family = MemberSmsValues::familyFor($data['template'] ?? null);

        $members = Member::query()->orderBy('name')
            ->when($data['audience'] === 'chosen', fn ($q) => $q->whereIn('id', $data['member_ids']))
            ->when($data['audience'] === 'arrears', fn ($q) => $q->whereIn('id', array_keys($owing)))
            ->when($data['audience'] === 'loans', fn ($q) => $q->whereIn('id', array_keys(array_filter($vals, fn ($v) => $v['loan'] !== null))))
            ->get();

        if ($members->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => __('Nobody to send to.')]);
        }

        @set_time_limit(0);

        $counts = ['sent' => 0, 'test' => 0, 'failed' => 0, 'no_phone' => 0, 'no_loan' => 0];
        foreach ($members as $member) {
            if ($member->smsNumbers() === []) {
                $counts['no_phone']++;

                continue;
            }

            $set = $vals[$member->id][$family] ?? null;
            if ($set === null) {
                // A loan template for someone without a running loan.
                $counts['no_loan']++;

                continue;
            }

            $text = MemberSmsValues::render($data['message'], $set);
            $type = $data['template'] ?? 'custom';

            foreach ($sender->sendToMember($member, $text, $type) as $sms) {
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
        if ($counts['no_loan']) {
            $parts[] = __(':count skipped (no running loan)', ['count' => $counts['no_loan']]);
        }

        session()->flash($counts['failed'] && ! $counts['sent'] && ! $counts['test'] ? 'alert-danger' : 'alert-success', __('Message: :result.', ['result' => implode(', ', $parts) ?: __('nothing sent')]));

        return redirect()->route('sms.index', $counts['failed'] ? ['status' => 'failed'] : []);
    }
}
