<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\MemberDue;
use App\Models\MemberFine;
use App\Models\MemberPenalty;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentType;
use App\Services\ContributionLedger;
use App\Services\LoanLedger;
use App\Services\PenaltyPaymentSplitter;
use App\Services\ShareService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * "Collect": the treasurer's quick-entry screen (built for phones, works on desktop).
 * One month's fee checklist, loans that are overdue or due this month, and "Other" for every
 * other payment type (fines/penalties, shares, ...), each with a prefilled record sheet. Saving goes through PaymentController::store, so the same rules
 * apply as everywhere else (fines first, ledger rebuild, loan amount checks).
 */
class CollectController extends Controller
{
    private const TIMEZONE = 'Africa/Dar_es_Salaam';

    private const UNDO_MINUTES = 15;

    public function index(Request $request, ContributionLedger $ledger): View
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $month = $this->month($request->query('month'), $today);

        // Early in a month the nightly refresh may not have created this month's dues yet:
        // create them now so the checklist is never empty by mistake.
        if ($month->lessThanOrEqualTo($today->startOfMonth())
            && ! MemberDue::query()->whereDate('period', $month->toDateString())->exists()
            && \App\Models\ContributionSetting::query()->whereDate('start_date', '<=', $month->toDateString())->whereDate('end_date', '>=', $month->toDateString())->exists()) {
            $ledger->rebuildAll();
        }
        $monthEnd = $month->endOfMonth();
        $tab = in_array($request->query('tab'), ['loans', 'shares', 'other'], true) ? $request->query('tab') : 'fees';

        $members = Member::query()->orderBy('name')->get();
        $memberIds = $members->pluck('id');

        // Unpaid fees up to the end of the chosen month, oldest first, per member.
        $dues = MemberDue::query()->whereIn('member_id', $memberIds)
            ->where('period', '<=', $month->toDateString())
            ->orderBy('period')->get()->groupBy('member_id');
        $penalties = MemberPenalty::query()->whereIn('member_id', $memberIds)
            ->whereColumn('amount_paid', '<', 'amount')->orderBy('charged_on')->get()->groupBy('member_id');
        $fines = MemberFine::query()->with('fineType')->whereIn('member_id', $memberIds)
            ->whereColumn('amount_paid', '<', 'amount')->orderBy('fined_on')->get()->groupBy('member_id');

        $rows = $members->map(function (Member $member) use ($dues, $penalties, $fines, $month) {
            $memberDues = $dues->get($member->id, collect());
            $monthDue = $memberDues->first(fn (MemberDue $d) => $d->period->toDateString() === $month->toDateString());

            // Order the money is applied in when a monthly fee is recorded: fines/penalties
            // first (oldest first), then unpaid fees oldest first.
            $items = [];
            $fineTotal = (float) $penalties->get($member->id, collect())->sum(fn ($p) => $p->balance())
                + (float) $fines->get($member->id, collect())->sum(fn ($f) => $f->balance());

            // Each unpaid fine / penalty, oldest first, for the "Other" tab's Fines payments.
            $fineItems = $penalties->get($member->id, collect())
                ->map(fn ($p) => ['date' => $p->charged_on->toDateString(), 'label' => __('Penalty (:date)', ['date' => $p->charged_on->format('j/n/Y')]), 'amount' => $p->balance()])
                ->concat($fines->get($member->id, collect())
                    ->map(fn ($f) => ['date' => $f->fined_on->toDateString(), 'label' => ($f->fineType->name ?? __('Fine')).' ('.$f->fined_on->format('j/n/Y').')', 'amount' => $f->balance()]))
                ->sortBy('date')->values()->all();
            if ($fineTotal > 0) {
                $items[] = ['label' => __('Unpaid fines & penalties'), 'amount' => $fineTotal];
            }
            foreach ($memberDues as $d) {
                if ($d->balance() > 0) {
                    $items[] = ['label' => __(':month fee', ['month' => __($d->period->format('F')).' '.$d->period->format('Y')]), 'amount' => $d->balance()];
                }
            }

            return [
                'member' => $member,
                'month_amount' => (float) ($monthDue->amount ?? 0),
                'month_paid' => (float) ($monthDue->amount_paid ?? 0),
                'month_balance' => $monthDue ? $monthDue->balance() : 0.0,
                'has_month_due' => $monthDue !== null,
                'owed' => (float) collect($items)->sum('amount'),
                'items' => $items,
                'fines' => $fineTotal,
                'fine_items' => $fineItems,
            ];
        });

        $withDue = $rows->where('has_month_due', true);
        $unpaid = $withDue->filter(fn ($r) => $r['month_balance'] > 0)->sortByDesc('owed')->values();
        $paid = $withDue->filter(fn ($r) => $r['month_balance'] <= 0)->values();

        $progress = [
            'expected' => (float) $withDue->sum('month_amount'),
            'collected' => (float) $withDue->sum('month_paid'),
            'paid_count' => $paid->count(),
            'member_count' => $withDue->count(),
        ];
        $progress['percent'] = $progress['expected'] > 0 ? (int) min(100, round($progress['collected'] / $progress['expected'] * 100)) : 0;

        $loans = $this->loansToCollect($today, $monthEnd);

        $feeType = PaymentType::query()->where('ledger_role', PaymentType::ROLE_MONTHLY_FEE)->orderBy('id')->first();
        $loanType = PaymentType::query()->where('ledger_role', PaymentType::ROLE_LOAN)->orderBy('id')->first();
        $methods = PaymentMethod::query()->orderBy('name')->get();
        $defaultMethod = $methods->first(fn ($m) => stripos($m->name, 'koba') !== false) ?? $methods->first();

        // "Shares" has its own tab; "Other" is every other active type that isn't the monthly
        // fee or a loan repayment (fines / penalties and anything else).
        $sharesType = PaymentType::query()->where('is_active', true)->where('ledger_role', PaymentType::ROLE_SHARES)->first();
        $otherTypes = PaymentType::query()->where('is_active', true)
            ->whereNotIn('ledger_role', [PaymentType::ROLE_MONTHLY_FEE, PaymentType::ROLE_LOAN, PaymentType::ROLE_SHARES])
            ->orderBy('name')->get();
        $shareHoldings = $sharesType
            ? app(ShareService::class)->summary($today->year)['members']->pluck('shares', 'member_id')
            : collect();
        $everyone = $rows->sortBy(fn ($r) => mb_strtolower($r['member']->name))->values();

        $months = collect(range(0, 5))->map(fn ($i) => $today->startOfMonth()->subMonthsNoOverflow($i));

        return view('collect.index', [
            'tab' => $tab,
            'month' => $month,
            'months' => $months,
            'today' => $today,
            'unpaid' => $unpaid,
            'paid' => $paid,
            'progress' => $progress,
            'loans' => $loans,
            'everyone' => $everyone,
            'otherTypes' => $otherTypes,
            'sharesType' => $sharesType,
            'shareHoldings' => $shareHoldings,
            'sharePrice' => app(ShareService::class)->price(),
            'feeType' => $feeType,
            'loanType' => $loanType,
            'methods' => $methods,
            'defaultMethod' => $defaultMethod,
            'open' => (int) $request->query('open'),
            'undo' => session('collect_undo'),
        ]);
    }

    /**
     * Records one payment (or a loan repayment plus a monthly fee from the same transfer)
     * through PaymentController::store, then returns to Collect. "Save & next" reopens the
     * sheet on the next unpaid member.
     */
    public function store(Request $request, ContributionLedger $ledger, LoanLedger $loanLedger, PenaltyPaymentSplitter $splitter): RedirectResponse
    {
        $request->validate([
            'fee_amount' => 'nullable|numeric|min:0',
            'next_member_id' => 'nullable|integer',
            'month' => 'nullable|date_format:Y-m',
            'tab' => 'nullable|in:fees,loans,shares,other',
        ]);

        $before = (int) Payment::withTrashed()->max('id');
        $payments = app(PaymentController::class);

        $payments->store($request, $ledger, $loanLedger, $splitter);

        // A loan repayment can also carry this month's fee from the same M-Koba transfer.
        if ((float) $request->input('fee_amount') > 0 && $request->filled('loan_id')) {
            $feeType = PaymentType::query()->where('ledger_role', PaymentType::ROLE_MONTHLY_FEE)->orderBy('id')->firstOrFail();
            $feeRequest = Request::create('/', 'POST', [
                ...$request->only(['member_id', 'payment_method_id', 'paid_on', 'reference', 'notes']),
                'payment_type_id' => $feeType->id,
                'amount' => $request->input('fee_amount'),
            ]);
            $feeRequest->setUserResolver(fn () => $request->user());
            $payments->store($feeRequest, $ledger, $loanLedger, $splitter);
        }

        $created = Payment::query()->where('id', '>', $before)->where('recorded_by', auth()->id())->pluck('id')->all();
        $member = Member::find($request->input('member_id'));
        $total = (float) Payment::query()->whereIn('id', $created)->sum('amount');

        // Show one message (the toast) instead of the payments page's banner as well; keep the
        // fines-first explanation when a split happened.
        $storeMessage = (string) session()->pull('alert-success');
        $splitNote = str_contains($storeMessage, 'unpaid fines first') ? ' '.trim(str_replace('Payment recorded.', '', $storeMessage)) : '';

        session()->flash('collect_undo', [
            'ids' => $created,
            'text' => __('Saved :amount for :name.', ['amount' => formatAmount($total), 'name' => $member?->name ?? __('member')]).$splitNote,
            'expires' => now()->addMinutes(self::UNDO_MINUTES)->timestamp,
        ]);
        session()->put('collect_undo_ids', $created);

        return redirect()->route('collect.index', array_filter([
            'month' => $request->input('month'),
            'tab' => $request->input('tab'),
            'open' => $request->input('next_member_id'),
        ]));
    }

    /** Deletes the payments made by the last save, if it was this user's and recent. */
    public function undo(Request $request, ContributionLedger $ledger, LoanLedger $loanLedger): RedirectResponse
    {
        $ids = session()->pull('collect_undo_ids', []);
        $payments = Payment::query()->whereIn('id', $ids)
            ->where('recorded_by', auth()->id())
            ->where('created_at', '>=', now()->subMinutes(self::UNDO_MINUTES))
            ->get();

        if ($payments->isEmpty()) {
            session()->flash('alert-danger', __('Nothing to undo (it is only possible for :minutes minutes after saving).', ['minutes' => self::UNDO_MINUTES]));

            return back();
        }

        DB::transaction(function () use ($payments, $ledger, $loanLedger) {
            $members = $payments->pluck('member')->unique('id');
            $loanIds = $payments->pluck('loan_id')->filter()->unique();
            $payments->each->delete();
            $members->each(fn ($m) => $ledger->rebuildForMember($m));
            $loanIds->each(fn ($id) => $loanLedger->rebuildForLoan(Loan::find($id)));
        });

        session()->flash('alert-success', __('Undone: the payment was removed.'));

        return back();
    }

    private function month(?string $value, CarbonImmutable $today): CarbonImmutable
    {
        if ($value && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return CarbonImmutable::createFromFormat('Y-m-d', $value.'-01', self::TIMEZONE)->startOfDay();
        }

        return $today->startOfMonth();
    }

    /**
     * Every running loan with money still to pay: overdue now, due by the end of the month,
     * or due later.
     *
     * @return array{overdue: \Illuminate\Support\Collection, due: \Illuminate\Support\Collection, later: \Illuminate\Support\Collection}
     */
    private function loansToCollect(CarbonImmutable $today, CarbonImmutable $monthEnd): array
    {
        $todayStr = $today->toDateString();
        $loans = Loan::query()->where('status', Loan::STATUS_DISBURSED)
            ->with(['member', 'loanType', 'installments', 'penalties'])->get();

        $rows = $loans->map(function (Loan $loan) use ($todayStr, $monthEnd) {
            $installments = $loan->installments->sortBy('number')->values();
            $penaltyItems = $loan->penalties->filter(fn ($p) => $p->balance() > 0)->sortBy('charged_on')
                ->map(fn ($p) => ['label' => __('Loan penalty (:date)', ['date' => $p->charged_on->format('j/n')]), 'amount' => $p->balance()])->values()->all();
            $instItems = $installments->filter(fn (LoanInstallment $i) => $i->balance() > 0)
                ->map(fn (LoanInstallment $i) => ['label' => __('Installment :number', ['number' => $i->number]).' · '.$i->due_date->format('j/n'), 'amount' => $i->balance()])->values()->all();

            $overdue = (float) $installments->filter(fn ($i) => $i->due_date->toDateString() < $todayStr)->sum(fn ($i) => $i->balance())
                + (float) $loan->penalties->sum(fn ($p) => $p->balance());
            $next = $installments->first(fn ($i) => $i->balance() > 0 && $i->due_date->toDateString() >= $todayStr);
            $since = $installments->first(fn ($i) => $i->balance() > 0 && $i->due_date->toDateString() < $todayStr)?->due_date;

            return [
                'loan' => $loan,
                'member' => $loan->member,
                'overdue' => $overdue,
                'since' => $since,
                'next' => $next,
                'installment' => (float) ($installments->first()?->amount ?? 0),
                'outstanding' => $loan->outstandingBalance(),
                'items' => array_merge($penaltyItems, $instItems),
                'due_this_month' => $next && $next->due_date->toDateString() <= $monthEnd->toDateString(),
            ];
        });

        return [
            'overdue' => $rows->filter(fn ($r) => $r['overdue'] > 0)->sortByDesc('overdue')->values(),
            'due' => $rows->filter(fn ($r) => $r['overdue'] <= 0 && $r['due_this_month'])
                ->sortBy(fn ($r) => $r['next']->due_date->toDateString())->values(),
            // Every other running loan that still has money to pay, next due date first.
            'later' => $rows->filter(fn ($r) => $r['overdue'] <= 0 && ! $r['due_this_month'] && $r['outstanding'] > 0)
                ->sortBy(fn ($r) => $r['next']?->due_date->toDateString() ?? '9999')->values(),
        ];
    }
}
