<?php

namespace App\Services\Sms;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPenalty;
use App\Models\Member;
use App\Models\MemberDue;
use App\Models\MemberFine;
use App\Models\MemberPenalty;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Services\LoanLedger;
use App\Services\MemberArrears;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The automatic SMS, run once a day at the time set on SMS > Reminders (Tanzania time).
 *
 * Every message carries a reference (e.g. "due:123:soon"), and SmsSender never sends the
 * same reference twice, so running this more than once a day is harmless.
 */
class AutoReminders
{
    public const TZ = 'Africa/Dar_es_Salaam';

    /** Setting name => default value */
    public const SETTINGS = [
        'sms_auto' => '1',
        'sms_days_before' => '3',
        'sms_days_after' => '1',
        'sms_summary_day' => '1',
        'sms_unpaid_every' => '7',
        'sms_send_time' => '08:00',
    ];

    /** Cache key holding the Tanzania date of the last scheduled run. */
    public const LAST_RUN_KEY = 'sms_reminders_last_run';

    /**
     * For the scheduler (which checks every few minutes): true once today's send time has
     * passed in Tanzania and today's reminders haven't run yet.
     */
    public static function isDue(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $time = self::settings()['sms_send_time'];

        return $now->format('H:i') >= $time
            && Cache::get(self::LAST_RUN_KEY) !== $now->toDateString();
    }

    public static function markRun(?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now(self::TZ);
        Cache::put(self::LAST_RUN_KEY, $now->toDateString(), now()->addDays(2));
    }

    private const MONTHS = [1 => 'Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'];

    private array $templates = [];

    private string $group = 'Kikundi';

    /** @var array<int, float> */
    private array $owing = [];

    /** @var array<string, array{sent: int, test: int, failed: int, skipped: int}> */
    private array $counts = [];

    private bool $dryRun = false;

    /** @var array<int, string> lines describing what would be sent, for --dry-run */
    private array $preview = [];

    public function __construct(private SmsSender $sender, private MemberArrears $arrears) {}

    /** @return array<string, string> */
    public static function settings(): array
    {
        $saved = Setting::whereIn('name', array_keys(self::SETTINGS))->pluck('value', 'name')->all();

        return array_merge(self::SETTINGS, array_filter($saved, fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * @return array{counts: array, preview: array<int, string>, skipped_reason: ?string}
     */
    public function run(?CarbonImmutable $today = null, bool $dryRun = false): array
    {
        $today = ($today ?? CarbonImmutable::now(self::TZ))->startOfDay();
        $settings = self::settings();
        $this->dryRun = $dryRun;

        if ($settings['sms_auto'] !== '1') {
            return ['counts' => [], 'preview' => [], 'skipped_reason' => 'Automatic SMS are switched off'];
        }

        $before = max(0, (int) $settings['sms_days_before']);
        $after = max(1, (int) $settings['sms_days_after']);
        $summaryDay = min(28, max(1, (int) $settings['sms_summary_day']));

        $this->group = Setting::where('name', 'group_name')->value('value') ?: 'Kikundi';
        $this->owing = $this->arrears->all();
        // for() creates any template added since the database was set up, so a new reminder runs without visiting its page first.
        $this->templates = collect(array_keys(SmsTemplate::DEFAULTS))->mapWithKeys(fn ($key) => [$key => SmsTemplate::for($key)])->all();

        // Contributions
        $this->contributionDues($today->addDays($before), 'contribution_due_soon', 'soon');
        $this->contributionDues($today, 'contribution_due_today', 'today');
        $this->contributionDues($today->subDays($after), 'contribution_overdue', 'late');

        // Arrears summary, once a month
        if ($today->day === $summaryDay) {
            $this->arrearsSummary($today);
        }

        // Loans
        $this->loanInstallments($today->addDays($before), 'loan_due_soon', 'soon');
        $this->loanInstallments($today->subDays($after), 'loan_overdue', 'late');
        $this->loansStillUnpaid($today, min(30, max(1, (int) $settings['sms_unpaid_every'])));

        // Penalties and fines charged yesterday (one message per member)
        $this->penalties($today->subDay());

        return ['counts' => $this->counts, 'preview' => $this->preview, 'skipped_reason' => null];
    }

    private function contributionDues(CarbonImmutable $dueDate, string $key, string $tag): void
    {
        if (! $this->enabled($key)) {
            return;
        }

        $dues = MemberDue::with('member')
            ->whereDate('due_date', $dueDate->toDateString())
            ->whereColumn('amount_paid', '<', 'amount')
            ->get();

        foreach ($dues as $due) {
            $this->deliver($key, $due->member, "due:{$due->id}:{$tag}", [
                'month' => $this->monthName($due->period),
                'amount' => formatAmount($due->amount),
                'balance' => formatAmount($due->balance()),
                'due_date' => $due->due_date->format('d/m/Y'),
            ]);
        }
    }

    private function arrearsSummary(CarbonImmutable $today): void
    {
        if (! $this->enabled('arrears_summary') || $this->owing === []) {
            return;
        }

        $members = Member::whereIn('id', array_keys($this->owing))->get();
        foreach ($members as $member) {
            $this->deliver('arrears_summary', $member, "arrears:{$member->id}:".$today->format('Y-m'), []);
        }
    }

    private function loanInstallments(CarbonImmutable $dueDate, string $key, string $tag): void
    {
        if (! $this->enabled($key)) {
            return;
        }

        $installments = LoanInstallment::with(['loan.member', 'loan.installments', 'loan.penalties'])
            ->whereDate('due_date', $dueDate->toDateString())
            ->whereColumn('amount_paid', '<', 'amount')
            ->whereHas('loan', fn ($q) => $q->where('status', Loan::STATUS_DISBURSED))
            ->get();

        foreach ($installments as $inst) {
            $this->deliver($key, $inst->loan->member, "inst:{$inst->id}:{$tag}", [
                'amount' => formatAmount($inst->balance()),
                'due_date' => $inst->due_date->format('d/m/Y'),
                'balance' => formatAmount($inst->loan->outstandingBalance()),
            ]);
        }
    }

    /**
     * Every $every days a repayment stays late (with 7: day 7, 14, 21...), counted from the oldest unpaid due date.
     * Never while the daily penalty SMS are still going out (up to the day after the last penalty day).
     */
    private function loansStillUnpaid(CarbonImmutable $today, int $every): void
    {
        if (! $this->enabled('loan_still_unpaid')) {
            return;
        }

        $todayStr = $today->toDateString();
        $loans = Loan::with(['member', 'installments', 'penalties'])->where('status', Loan::STATUS_DISBURSED)->get();

        foreach ($loans as $loan) {
            $late = $loan->installments->filter(fn (LoanInstallment $i) => $i->balance() > 0 && $i->due_date->toDateString() < $todayStr);
            $oldest = $late->sortBy(fn (LoanInstallment $i) => $i->due_date->toDateString())->first();

            if ($oldest === null) {
                continue;
            }

            $days = (int) CarbonImmutable::parse($oldest->due_date->toDateString(), self::TZ)->diffInDays($today);
            if ($days <= LoanLedger::PENALTY_DAYS + 1 || $days % $every !== 0) {
                continue;
            }

            $this->deliver('loan_still_unpaid', $loan->member, "loan:{$loan->id}:unpaid:{$todayStr}", [
                'amount' => formatAmount($late->sum(fn (LoanInstallment $i) => $i->balance()) + $loan->penalties->sum(fn (LoanPenalty $p) => $p->balance())),
                'due_date' => $oldest->due_date->format('d/m/Y'),
                'days' => $days,
                'balance' => formatAmount($loan->outstandingBalance()),
            ]);
        }
    }

    private function penalties(CarbonImmutable $day): void
    {
        if (! $this->enabled('penalty_added')) {
            return;
        }

        $date = $day->toDateString();
        $items = []; // member_id => [[amount, reason], ...]

        foreach (MemberPenalty::with('due')->whereDate('charged_on', $date)->get() as $p) {
            $items[$p->member_id][] = [(float) $p->amount, 'kuchelewa mchango wa '.($p->due ? $this->monthName($p->due->period) : '')];
        }
        foreach (LoanPenalty::with('loan')->whereDate('charged_on', $date)->get() as $p) {
            if ($p->loan) {
                $items[$p->loan->member_id][] = [(float) $p->amount, 'kuchelewa rejesho la mkopo'];
            }
        }
        foreach (MemberFine::with('fineType')->whereDate('fined_on', $date)->get() as $f) {
            $items[$f->member_id][] = [(float) $f->amount, $f->fineType->name ?? ($f->reason ?: 'faini')];
        }

        if ($items === []) {
            return;
        }

        $members = Member::whereIn('id', array_keys($items))->get()->keyBy('id');
        $loanPenaltyBalance = LoanPenalty::query()
            ->join('loans', 'loans.id', '=', 'loan_penalties.loan_id')
            ->whereIn('loans.member_id', array_keys($items))
            ->selectRaw('loans.member_id, SUM(loan_penalties.amount - loan_penalties.amount_paid) as total')
            ->groupBy('loans.member_id')
            ->pluck('total', 'member_id');

        foreach ($items as $memberId => $list) {
            $member = $members[$memberId] ?? null;
            if (! $member) {
                continue;
            }

            $this->deliver('penalty_added', $member, "pen:{$memberId}:{$date}", [
                'penalty' => formatAmount(array_sum(array_column($list, 0))),
                'reason' => count($list) === 1 ? $list[0][1] : 'adhabu kadhaa',
                'total' => formatAmount(($this->owing[$memberId] ?? 0) + (float) ($loanPenaltyBalance[$memberId] ?? 0)),
            ], withTotal: false);
        }
    }

    private function deliver(string $key, ?Member $member, string $reference, array $values, bool $withTotal = true): void
    {
        $this->counts[$key] ??= ['sent' => 0, 'test' => 0, 'failed' => 0, 'skipped' => 0];

        $numbers = $member ? $member->smsNumbers() : [];
        if ($numbers === []) {
            $this->counts[$key]['skipped']++;

            return;
        }

        $values = array_merge([
            'name' => $member->name,
            'group' => $this->group,
        ], $withTotal ? ['total' => formatAmount($this->owing[$member->id] ?? 0)] : [], $values);

        $text = $this->templates[$key]->render($values);

        if ($this->dryRun) {
            $main = Member::normalizePhone($member->phone);
            foreach ($numbers as $number) {
                $ref = $number === $main ? $reference : $reference.'#2';
                $already = SmsMessage::where('reference', $ref)->whereIn('status', [SmsMessage::STATUS_SENT, SmsMessage::STATUS_TEST])->exists();
                $this->preview[] = ($already ? '[already sent] ' : '').$member->name.' ('.$number.'): '.$text;
                $this->counts[$key][$already ? 'skipped' : 'test']++;
            }

            return;
        }

        foreach ($this->sender->sendToMember($member, $text, $key, $reference) as $sms) {
            $status = $sms->wasRecentlyCreated ? $sms->status : 'skipped';
            $this->counts[$key][$status === SmsMessage::STATUS_FAILED ? 'failed' : $status]++;
        }
    }

    private function enabled(string $key): bool
    {
        return isset($this->templates[$key]) && $this->templates[$key]->enabled;
    }

    private function monthName($date): string
    {
        $d = CarbonImmutable::parse($date);

        return self::MONTHS[$d->month].' '.$d->year;
    }
}
