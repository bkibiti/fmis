<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\SmsTemplate;
use App\Services\LoanCalculator;
use App\Services\LoanEligibility;
use App\Services\LoanOverviewService;
use App\Services\LoanService;
use App\Services\MemberArrears;
use App\Services\Sms\SmsSender;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoanController extends Controller
{
    /** @var array<string, string> */
    private const TABS = [
        'active' => 'Active',
        'overdue' => 'Overdue',
        'completed' => 'Completed',
    ];

    public function index(Request $request): View
    {
        $tab = $request->query('tab', 'active');
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'active';

        $memberId = $request->query('member_id');
        $loanTypeId = $request->query('loan_type_id');

        $loans = Loan::query()
            ->with(['member', 'loanType', 'installments', 'penalties'])
            ->withCount('payments')
            ->when($memberId, fn ($q) => $q->where('member_id', $memberId))
            ->when($loanTypeId, fn ($q) => $q->where('loan_type_id', $loanTypeId))
            ->orderByDesc('id')
            ->get();

        $today = now()->toDateString();
        // One separate collection per tab. (array_fill_keys(..., collect()) would put the SAME
        // collection object under every key, so each loan showed up, and was counted, in every tab.)
        $grouped = array_map(fn () => collect(), self::TABS);

        foreach ($loans as $loan) {
            $grouped[$this->tabFor($loan, $today)]->push($loan);
        }

        $rows = $grouped[$tab];

        // Overview at the top of the page (respects the member / loan type filters and the year).
        $overviewYear = $request->query('year', 'all');
        $overviewYear = $overviewYear === 'all' ? null : (int) $overviewYear;
        $overviewService = app(LoanOverviewService::class);
        $overview = $overviewService->build($loans, $overviewYear);
        $overviewYears = $loans->pluck('disbursed_on')->filter()->map(fn ($d) => $d->year)->unique()->sortDesc()->values();

        $counts = array_map(fn ($c) => $c->count(), $grouped);

        $members = Member::orderBy('name')->get();
        $loanTypes = LoanType::orderBy('name')->get();

        return view('loans.index', [
            'tabs' => self::TABS,
            'tab' => $tab,
            'rows' => $rows,
            'counts' => $counts,
            'overview' => $overview,
            'overviewService' => $overviewService,
            'overviewYear' => $overviewYear,
            'overviewYears' => $overviewYears,
            'members' => $members,
            'loanTypes' => $loanTypes,
            'memberId' => $memberId,
            'loanTypeId' => $loanTypeId,
            // Loans still being repaid (late ones first) and fully repaid loans, for the list.
            'activeLoans' => $grouped['overdue']->concat($grouped['active'])->values(),
            'completedLoans' => $grouped['completed']->values(),
        ]);
    }

    /**
     * Every loan with its status and money figures: interest charged and paid, penalties, what was paid and what is still owed.
     */
    public function details(Request $request): View
    {
        $status = $request->query('status', 'all');
        $status = $status === 'all' || array_key_exists($status, self::TABS) ? $status : 'all';
        $year = $request->query('year', 'all');
        $year = $year === 'all' ? null : (int) $year;
        $today = now()->toDateString();

        $loans = Loan::query()
            ->with(['member', 'loanType', 'installments', 'penalties'])
            ->withSum('payments', 'amount')
            ->orderByDesc('disbursed_on')
            ->orderByDesc('id')
            ->get();

        $years = $loans->pluck('disbursed_on')->filter()->map(fn ($date) => $date->year)->unique()->sortDesc()->values();

        $rows = $loans
            ->filter(fn (Loan $loan) => $year === null || $loan->disbursed_on?->year === $year)
            ->map(fn (Loan $loan) => $this->detailsRow($loan, $today))
            ->values();

        $counts = ['all' => $rows->count()] + array_map(fn ($label) => 0, self::TABS);
        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }

        if ($status !== 'all') {
            $rows = $rows->where('status', $status)->values();
        }

        $totals = [];
        foreach (['amount', 'interest', 'interest_paid', 'principal_paid', 'penalties', 'penalties_paid', 'penalties_unpaid', 'paid', 'outstanding'] as $key) {
            $totals[$key] = (float) $rows->sum($key);
        }

        return view('loans.details', [
            'tabs' => self::TABS,
            'status' => $status,
            'year' => $year,
            'years' => $years,
            'rows' => $rows,
            'counts' => $counts,
            'totals' => $totals,
        ]);
    }

    /**
     * Inside an installment, money received counts as interest first, then principal (same rule as the loans overview).
     *
     * @return array{loan: Loan, status: string, due_date: ?Carbon, late_since: ?Carbon, days_late: int, amount: float, interest: float, interest_paid: float, principal_paid: float, penalties: float, penalties_paid: float, penalties_unpaid: float, penalty_days: int, paid: float, outstanding: float, repaid_percent: int}
     */
    private function detailsRow(Loan $loan, string $today): array
    {
        $interest = 0.0;
        $interestPaid = 0.0;
        $principalPaid = 0.0;

        foreach ($loan->installments as $installment) {
            $paid = (float) $installment->amount_paid;
            $interestPart = min($paid, (float) $installment->interest);
            $interest += (float) $installment->interest;
            $interestPaid += $interestPart;
            $principalPaid += min((float) $installment->principal, $paid - $interestPart);
        }

        $lateSince = $loan->status === Loan::STATUS_DISBURSED
            ? $loan->installments->sortBy('number')->first(fn ($i) => $i->balance() > 0 && $i->due_date->toDateString() < $today)?->due_date
            : null;
        $totalPayable = (float) $loan->installments->sum('amount');

        return [
            'loan' => $loan,
            'status' => $this->tabFor($loan, $today),
            'due_date' => $loan->installments->sortBy('number')->last()?->due_date,
            'late_since' => $lateSince,
            'days_late' => $lateSince ? (int) $lateSince->diffInDays(now()->startOfDay()) : 0,
            'amount' => $loan->effectiveAmount(),
            'interest' => $interest,
            'interest_paid' => $interestPaid,
            'principal_paid' => $principalPaid,
            'penalties' => (float) $loan->penalties->sum('amount'),
            'penalties_paid' => (float) $loan->penalties->sum('amount_paid'),
            'penalties_unpaid' => (float) $loan->penalties->sum(fn ($p) => $p->balance()),
            'penalty_days' => $loan->penalties->count(),
            'paid' => (float) $loan->payments_sum_amount,
            'outstanding' => $loan->outstandingBalance(),
            'repaid_percent' => $totalPayable > 0 ? (int) min(100, round((float) $loan->installments->sum('amount_paid') / $totalPayable * 100)) : 0,
        ];
    }

    /**
     * New loan, phone-first: pick a member, tap an amount and a length, confirm.
     */
    public function create(MemberArrears $arrears): View
    {
        $owing = $arrears->all();

        // Each member's running loan (if any), so the picker can show who can borrow.
        $running = Loan::query()->whereIn('status', Loan::ACTIVE_STATUSES)
            ->with(['installments', 'penalties'])
            ->get()->keyBy('member_id');

        $members = Member::orderBy('name')->get(['id', 'name', 'phone'])->map(function (Member $m) use ($running, $owing) {
            $loan = $running->get($m->id);
            $next = $loan?->installments->sortBy('due_date')->first(fn ($i) => $i->balance() > 0);

            return [
                'id' => $m->id,
                'name' => $m->name,
                'phone' => $m->phone,
                'can_borrow' => $loan === null,
                'loan_owed' => $loan ? $loan->outstandingBalance() : 0,
                'loan_due' => $next?->due_date->format('j/n/Y'),
                'arrears' => $owing[$m->id] ?? 0,
            ];
        });

        $loanTypes = LoanType::where('is_active', true)->orderBy('name')->get();
        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('name')->get();
        $defaultMethodId = optional($paymentMethods->first(fn ($m) => stripos($m->name, 'koba') !== false) ?? $paymentMethods->first())->id;

        return view('loans.create', compact('members', 'loanTypes', 'paymentMethods', 'defaultMethodId'));
    }

    public function store(Request $request, LoanService $service): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => 'required|exists:members,id',
            'loan_type_id' => 'required|exists:loan_types,id',
            'amount' => 'required|numeric|min:1',
            'duration_months' => 'required|integer|min:1',
            'disbursed_on' => 'required|date|before_or_equal:today',
            'payment_method_id' => 'required|exists:payment_methods,id',
        ]);

        $loan = $service->record(
            Member::findOrFail($data['member_id']),
            LoanType::findOrFail($data['loan_type_id']),
            (float) $data['amount'],
            (int) $data['duration_months'],
            $data['disbursed_on'],
            (int) $data['payment_method_id'],
            $request->user(),
        );

        $loan->load(['member', 'installments', 'disbursementPaymentMethod']);
        $this->notifyLoanGiven($loan);

        // Back to the form with a "Loan given" summary, ready for the next one.
        return redirect()->route('loans.create')->with('loan_given', [
            'id' => $loan->id,
            'name' => $loan->member->name,
            'amount' => $loan->effectiveAmount(),
            'method' => $loan->disbursementPaymentMethod?->name,
            'interest' => (float) $loan->installments->sum('interest'),
            'total' => (float) $loan->installments->sum('amount'),
            'due' => optional($loan->installments->sortBy('due_date')->last())->due_date?->format('j/n/Y'),
        ]);
    }

    public function show(Loan $loan): View
    {
        $loan->load([
            'member', 'loanType',
            'installments', 'penalties',
            'statusHistory.changedBy',
            'payments.paymentMethod', 'payments.recorder',
            'disbursementPaymentMethod',
        ]);

        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('name')->get();

        return view('loans.show', compact('loan', 'paymentMethods'));
    }

    /**
     * Limit checks and repayment preview for the entry form, before the loan is saved.
     */
    public function preview(Request $request, LoanEligibility $eligibility, LoanCalculator $calculator): JsonResponse
    {
        $data = $request->validate([
            'member_id' => 'required|exists:members,id',
            'loan_type_id' => 'required|exists:loan_types,id',
            'amount' => 'required|numeric|min:1',
            'duration_months' => 'required|integer|min:1',
            'disbursed_on' => 'nullable|date',
        ]);

        $member = Member::findOrFail($data['member_id']);
        $loanType = LoanType::findOrFail($data['loan_type_id']);
        $amount = (float) $data['amount'];
        $months = (int) $data['duration_months'];
        $releasedOn = CarbonImmutable::parse($data['disbursed_on'] ?? now()->toDateString());

        $withinLimits = $eligibility->withinLoanTypeLimits($loanType, $amount, $months);
        $rows = $withinLimits
            ? $calculator->installments($amount, (float) $loanType->interest_rate, $months, $loanType->interest_method, $releasedOn, (int) $loanType->installment_rounding, (int) $loanType->interest_rounding)
            : [];

        return response()->json([
            'within_limits' => $withinLimits,
            'has_active_loan' => $eligibility->hasActiveLoan($member),
            'installments' => $this->serializeInstallments($rows),
            'note' => $loanType->interest_method === LoanType::METHOD_MONTHLY_ROLLOVER
                ? 'If the principal is not repaid by the due date, it moves to a second month with '.(float) $loanType->interest_rate.'% interest again.'
                : null,
            'total_interest' => array_sum(array_column($rows, 'interest')),
            'total_payable' => array_sum(array_column($rows, 'amount')),
        ]);
    }

    public function updateDisbursementDate(Request $request, Loan $loan, LoanService $service): RedirectResponse
    {
        $data = $request->validate([
            'disbursed_on' => 'required|date|before_or_equal:today',
        ]);

        $service->changeDisbursementDate($loan, $request->user(), $data['disbursed_on']);

        session()->flash('alert-success', 'Release date corrected. Due dates and penalties were recalculated.');

        return back();
    }

    public function destroy(Request $request, Loan $loan, LoanService $service): RedirectResponse
    {
        $service->delete($loan, $request->user());

        session()->flash('alert-danger', 'Loan deleted.');

        return redirect()->route('loans.index');
    }

    private function tabFor(Loan $loan, string $today): string
    {
        return match (true) {
            $loan->status === Loan::STATUS_COMPLETED => 'completed',
            $loan->isOverdue($today) => 'overdue',
            default => 'active',
        };
    }

    /**
     * @param  array<int, array{number: int, due_date: CarbonImmutable, principal: float, interest: float, amount: float}>  $rows
     * @return array<int, array<string, mixed>>
     */
    /**
     * SMS the member that the loan was given: amount, date, total to repay and due date.
     * Uses the "Loan given" template (SMS > Reminders), and never blocks recording the loan.
     */
    private function notifyLoanGiven(Loan $loan): void
    {
        try {
            $template = SmsTemplate::for('loan_given');
            if (! $template || ! $template->enabled || ! $loan->member) {
                return;
            }

            $interest = (float) $loan->installments->sum('interest');
            $repay = (float) $loan->installments->sum('amount');
            $due = $loan->installments->sortBy('due_date')->last()?->due_date;

            $text = $template->render([
                'name' => $loan->member->name,
                'group' => Setting::where('name', 'group_name')->value('value') ?: 'Kikundi',
                'amount' => formatAmount($loan->effectiveAmount()),
                'date' => optional($loan->disbursed_on)->format('d/m/Y') ?? now('Africa/Dar_es_Salaam')->format('d/m/Y'),
                'interest' => formatAmount($interest),
                'repay' => formatAmount($repay),
                'due_date' => $due?->format('d/m/Y') ?? '',
            ]);

            app(SmsSender::class)->sendToMember($loan->member, $text, 'loan_given', "loan:{$loan->id}:given");
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function serializeInstallments(array $rows): array
    {
        return array_map(fn ($row) => [
            'number' => $row['number'],
            'due_date' => $row['due_date']->toDateString(),
            'principal' => (float) $row['principal'],
            'interest' => (float) $row['interest'],
            'amount' => (float) $row['amount'],
        ], $rows);
    }
}
