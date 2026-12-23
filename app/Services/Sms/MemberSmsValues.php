<?php

namespace App\Services\Sms;

use App\Models\Loan;
use App\Models\LoanPenalty;
use App\Models\Member;
use App\Models\MemberDue;
use App\Models\MemberFine;
use App\Models\MemberPenalty;
use App\Models\Setting;
use App\Services\MemberArrears;
use Carbon\CarbonImmutable;

/**
 * Placeholder values for every member, for sending a template by hand (SMS > Send message).
 *
 * Two sets per member:
 *  - "fee": this month's contribution ({month}, {amount}, {due_date}, {balance}), what they
 *    owe ({total}) and unpaid penalties / fines ({penalty}, {reason});
 *  - "loan": their running loan ({amount} next installment, {due_date}, {balance} left,
 *    {date} given, {interest}, {repay}); null when they have no running loan.
 */
class MemberSmsValues
{
    /** Templates that are about a loan: they use the "loan" set. */
    public const LOAN_TEMPLATES = ['loan_due_soon', 'loan_overdue', 'loan_still_unpaid', 'loan_given'];

    private const MONTHS = [1 => 'Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'];

    public function __construct(private MemberArrears $arrears) {}

    public static function familyFor(?string $templateKey): string
    {
        return in_array($templateKey, self::LOAN_TEMPLATES, true) ? 'loan' : 'fee';
    }

    /**
     * @return array<int, array{fee: array<string, string>, loan: ?array<string, string>}>
     */
    public function all(): array
    {
        $today = CarbonImmutable::now('Africa/Dar_es_Salaam');
        $month = $today->startOfMonth();
        $group = Setting::where('name', 'group_name')->value('value') ?: 'Kikundi';
        $owing = $this->arrears->all();

        $dues = MemberDue::query()->whereDate('period', $month->toDateString())->get()->keyBy('member_id');
        $penalties = MemberPenalty::query()->get()->groupBy('member_id');
        $fines = MemberFine::query()->get()->groupBy('member_id');
        $loans = Loan::query()->whereIn('status', Loan::ACTIVE_STATUSES)->with(['installments', 'penalties'])->get()->keyBy('member_id');
        $loanPenalty = LoanPenalty::query()
            ->join('loans', 'loans.id', '=', 'loan_penalties.loan_id')
            ->whereIn('loans.status', Loan::ACTIVE_STATUSES)
            ->selectRaw('loans.member_id, SUM(loan_penalties.amount - loan_penalties.amount_paid) as total')
            ->groupBy('loans.member_id')->pluck('total', 'member_id');

        $values = [];
        foreach (Member::query()->get(['id', 'name']) as $member) {
            $due = $dues->get($member->id);
            $penaltyTotal = (float) $penalties->get($member->id, collect())->sum(fn ($p) => $p->balance())
                + (float) $fines->get($member->id, collect())->sum(fn ($f) => $f->balance())
                + (float) ($loanPenalty[$member->id] ?? 0);

            $fee = [
                'name' => $member->name,
                'group' => $group,
                'total' => formatAmount($owing[$member->id] ?? 0),
                'month' => self::MONTHS[$month->month].' '.$month->year,
                'amount' => formatAmount($due?->amount ?? 0),
                'due_date' => ($due?->due_date ?? $month->endOfMonth())->format('d/m/Y'),
                'balance' => formatAmount($due ? $due->balance() : 0),
                'penalty' => formatAmount($penaltyTotal),
                'reason' => 'adhabu ambazo hazijalipwa',
            ];

            $loan = null;
            if ($l = $loans->get($member->id)) {
                $next = $l->installments->sortBy('due_date')->first(fn ($i) => $i->balance() > 0);
                $last = $l->installments->sortBy('due_date')->last();
                $lateSince = $next && $next->due_date->toDateString() < $today->toDateString() ? $next->due_date : null;
                $loan = [
                    'name' => $member->name,
                    'group' => $group,
                    'total' => $fee['total'],
                    'amount' => formatAmount($next ? $next->balance() : $l->outstandingBalance()),
                    'due_date' => ($next ?? $last)?->due_date->format('d/m/Y') ?? '',
                    'days' => $lateSince ? (string) (int) CarbonImmutable::parse($lateSince->toDateString(), 'Africa/Dar_es_Salaam')->diffInDays($today->startOfDay()) : '0',
                    'balance' => formatAmount($l->outstandingBalance()),
                    'date' => optional($l->disbursed_on)->format('d/m/Y') ?? '',
                    'interest' => formatAmount((float) $l->installments->sum('interest')),
                    'repay' => formatAmount((float) $l->installments->sum('amount')),
                ];
            }

            $values[$member->id] = ['fee' => $fee, 'loan' => $loan];
        }

        return $values;
    }

    /**
     * Fill a text's {placeholders}; unknown ones are left as they are.
     *
     * @param  array<string, string>  $values
     */
    public static function render(string $text, array $values): string
    {
        $pairs = [];
        foreach ($values as $key => $value) {
            $pairs['{'.$key.'}'] = (string) $value;
        }

        return trim(preg_replace('/[ \t]+/', ' ', strtr($text, $pairs)));
    }
}
