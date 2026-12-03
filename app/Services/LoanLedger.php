<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPenalty;
use App\Models\LoanStatusHistory;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deterministic loan ledger: rebuilds one loan's installments-paid, penalties and status
 * entirely from its terms and its payments (ordered by paid_on). Running it twice gives the
 * same result (it deletes and recreates every penalty every time). Mirrors ContributionLedger,
 * but never touches member_dues/contributions (rule 6/k).
 *
 * Penalties, for every loan: the loan's penalty % of the remaining amount for each day a
 * payment is late, for at most PENALTY_DAYS days after the due date.
 *
 * Monthly loans (METHOD_MONTHLY_ROLLOVER) start as one payment of principal + interest due
 * after a month. Whatever principal is still unpaid after that day moves to a second month with
 * interest charged again; the first month is penalised only while its interest is unpaid.
 */
class LoanLedger
{
    public const PENALTY_DAYS = 5;

    private const TIMEZONE = 'Africa/Dar_es_Salaam';

    /** Order of events falling on the same day: a payment made that day is one day late. */
    private const EVENT_ORDER = ['extend' => 0, 'interest_penalty' => 1, 'penalty' => 1, 'payment' => 2];

    public function __construct(private readonly LoanCalculator $calculator) {}

    public function rebuildAll(): void
    {
        Loan::whereIn('status', [Loan::STATUS_DISBURSED, Loan::STATUS_COMPLETED])
            ->orderBy('id')
            ->each(fn (Loan $loan) => $this->rebuildForLoan($loan));
    }

    public function rebuildForLoan(Loan $loan): void
    {
        DB::transaction(function () use ($loan) {
            $loan = $loan->fresh();

            if (! in_array($loan->status, [Loan::STATUS_DISBURSED, Loan::STATUS_COMPLETED], true)) {
                return;
            }

            $this->wipe($loan);

            $installments = $loan->installments()->orderBy('number')->get();
            if ($installments->isEmpty()) {
                return;
            }

            $installmentsState = $installments->map(fn (LoanInstallment $i) => $this->installmentState($i))->all();
            $penaltiesState = [];
            $payments = $loan->payments()->orderBy('paid_on')->orderBy('id')->get();

            foreach ($this->events($loan, $installments->all(), $payments->all()) as $event) {
                match ($event['type']) {
                    'payment' => $this->allocatePayment($event['payment'], $penaltiesState, $installmentsState),
                    'extend' => $this->extendToSecondMonth($loan, $installmentsState),
                    'interest_penalty' => $this->chargePenalty($loan, $this->lateInterestBase($installmentsState), $penaltiesState, $event['date']),
                    'penalty' => $this->chargePenalty($loan, $this->installmentBalance($installmentsState), $penaltiesState, $event['date']),
                };
            }

            foreach ($installmentsState as $state) {
                $state['model']->amount_paid = $state['amount_paid'];
                $state['model']->save();
            }
            foreach ($penaltiesState as $state) {
                $state['model']->amount_paid = $state['amount_paid'];
                $state['model']->save();
            }

            $this->syncCompletionStatus($loan, $this->outstandingFromState($installmentsState, $penaltiesState), $payments->max('paid_on'));
        });
    }

    /**
     * Outstanding balance as currently persisted (used to validate a new/edited payment
     * before it is saved -- overpayment beyond the loan's balance is not allowed, rule 6).
     */
    public function remainingBalance(Loan $loan): float
    {
        return $loan->fresh(['installments', 'penalties'])->outstandingBalance();
    }

    public function validateNewPaymentAmount(Loan $loan, float $amount, ?Payment $excludingPayment = null): void
    {
        $available = $this->remainingBalance($loan);

        if ($excludingPayment && (int) $excludingPayment->loan_id === $loan->id) {
            $available += (float) $excludingPayment->amount;
        }

        if ($amount > $available + 0.0001) {
            throw ValidationException::withMessages([
                'amount' => 'This payment of TZS '.number_format($amount).' would exceed the loan\'s outstanding balance of TZS '.number_format($available).'.',
            ]);
        }
    }

    /**
     * Back to the loan as released: no penalties, and a monthly loan back to its first month.
     */
    private function wipe(Loan $loan): void
    {
        LoanPenalty::where('loan_id', $loan->id)->delete();

        if (! $loan->isMonthlyRollover()) {
            return;
        }

        LoanInstallment::where('loan_id', $loan->id)->where('number', '>', 1)->delete();

        $first = $loan->installments()->first();
        if ($first === null) {
            return;
        }

        $principal = $loan->effectiveAmount();
        $interest = $this->calculator->interest($principal, (float) $loan->interest_rate, (int) $loan->interest_rounding);

        $first->principal = $principal;
        $first->interest = $interest;
        $first->amount = $principal + $interest;
        $first->amount_paid = 0;
        $first->save();
    }

    /**
     * Everything that happens to the loan up to today, in order.
     *
     * @param  array<int, LoanInstallment>  $installments
     * @param  array<int, Payment>  $payments
     * @return array<int, array{type: string, date: CarbonImmutable, payment?: Payment}>
     */
    private function events(Loan $loan, array $installments, array $payments): array
    {
        $events = [];
        $lastDue = $this->day(end($installments)->due_date->toDateString());

        if ($loan->isMonthlyRollover()) {
            // Only the first month exists at this point (see wipe()).
            $events[] = ['type' => 'extend', 'date' => $lastDue->addDay()];
            array_push($events, ...$this->penaltyDays('interest_penalty', $lastDue));
            array_push($events, ...$this->penaltyDays('penalty', $this->secondMonthDueDate($loan)));
        } else {
            array_push($events, ...$this->penaltyDays('penalty', $lastDue));
        }

        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $events = array_values(array_filter($events, fn ($event) => $event['date']->toDateString() <= $today));

        foreach ($payments as $payment) {
            $events[] = ['type' => 'payment', 'date' => $this->day($payment->paid_on->toDateString()), 'payment' => $payment];
        }

        // usort is stable, so payments on the same day keep their paid_on/id order.
        usort($events, fn ($a, $b) => [$a['date']->toDateString(), self::EVENT_ORDER[$a['type']]] <=> [$b['date']->toDateString(), self::EVENT_ORDER[$b['type']]]);

        return $events;
    }

    /**
     * @return array<int, array{type: string, date: CarbonImmutable}>
     */
    private function penaltyDays(string $type, CarbonImmutable $dueDate): array
    {
        return array_map(fn (int $day) => ['type' => $type, 'date' => $dueDate->addDays($day)], range(1, self::PENALTY_DAYS));
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::TIMEZONE);
    }

    private function secondMonthDueDate(Loan $loan): CarbonImmutable
    {
        return $this->day($loan->disbursed_on->toDateString())->addMonthsNoOverflow(2);
    }

    /**
     * @return array{model: LoanInstallment, principal: float, interest: float, amount: float, amount_paid: float}
     */
    private function installmentState(LoanInstallment $installment): array
    {
        return [
            'model' => $installment,
            'principal' => (float) $installment->principal,
            'interest' => (float) $installment->interest,
            'amount' => (float) $installment->amount,
            'amount_paid' => 0.0,
        ];
    }

    /**
     * The first month of a monthly loan has passed: principal not yet repaid moves to a second
     * installment with interest charged on it again. The first installment keeps its interest
     * plus whatever principal was repaid in time.
     *
     * @param  array<int, array>  $installmentsState
     */
    private function extendToSecondMonth(Loan $loan, array &$installmentsState): void
    {
        $first = $installmentsState[0];
        $principalPaid = max(0.0, $first['amount_paid'] - $first['interest']);
        $remaining = $first['principal'] - $principalPaid;

        if ($remaining <= 0) {
            return;
        }

        $installmentsState[0]['principal'] = $principalPaid;
        $installmentsState[0]['amount'] = $first['interest'] + $principalPaid;
        $first['model']->principal = $principalPaid;
        $first['model']->amount = $first['interest'] + $principalPaid;

        $interest = $this->calculator->interest($remaining, (float) $loan->interest_rate, (int) $loan->interest_rounding);

        $second = new LoanInstallment;
        $second->loan_id = $loan->id;
        $second->number = 2;
        $second->due_date = $this->secondMonthDueDate($loan)->toDateString();
        $second->principal = $remaining;
        $second->interest = $interest;
        $second->amount = $remaining + $interest;
        $second->amount_paid = 0;
        $second->save();

        $installmentsState[] = $this->installmentState($second);
    }

    /**
     * What a late first-month interest is penalised on: everything still owed from the first
     * month, including the principal that moved to the second month (but not that month's new
     * interest). Nothing once the first month's interest is paid.
     *
     * @param  array<int, array>  $installmentsState
     */
    private function lateInterestBase(array $installmentsState): float
    {
        $first = $installmentsState[0];

        if ($first['amount_paid'] >= $first['interest']) {
            return 0.0;
        }

        return $first['amount'] - $first['amount_paid'] + ($installmentsState[1]['principal'] ?? 0.0);
    }

    /**
     * Pay off a payment: unpaid penalties oldest-first, then installments oldest-first.
     * ("Interest before principal" within an installment has no separate effect here, since
     * each installment tracks a single amount_paid rather than split interest/principal-paid
     * columns -- the schedule's own interest/principal split is what the UI shows.)
     *
     * @param  array<int, array>  $penaltiesState
     * @param  array<int, array>  $installmentsState
     */
    private function allocatePayment(Payment $payment, array &$penaltiesState, array &$installmentsState): void
    {
        $remaining = (float) $payment->amount;

        foreach ($penaltiesState as &$state) {
            if ($remaining <= 0) {
                break;
            }

            $balance = $state['amount'] - $state['amount_paid'];
            if ($balance <= 0) {
                continue;
            }

            $pay = min($remaining, $balance);
            $state['amount_paid'] += $pay;
            $remaining -= $pay;
        }
        unset($state);

        foreach ($installmentsState as &$state) {
            if ($remaining <= 0) {
                break;
            }

            $balance = $state['amount'] - $state['amount_paid'];
            if ($balance <= 0) {
                continue;
            }

            $pay = min($remaining, $balance);
            $state['amount_paid'] += $pay;
            $remaining -= $pay;
        }
        unset($state);

        // Any leftover (should not happen -- validated before save) stays unapplied credit.
    }

    /**
     * One day's penalty. The base is unpaid principal + interest only -- unpaid penalties are
     * excluded, so penalties never compound on top of each other.
     *
     * @param  array<int, array>  $penaltiesState
     */
    private function chargePenalty(Loan $loan, float $base, array &$penaltiesState, CarbonImmutable $chargeDate): void
    {
        $penaltyAmount = (float) round($base * (float) $loan->penalty_percent / 100);

        if ($penaltyAmount <= 0) {
            return;
        }

        $penalty = new LoanPenalty;
        $penalty->loan_id = $loan->id;
        $penalty->charged_on = $chargeDate->toDateString();
        $penalty->amount = $penaltyAmount;
        $penalty->amount_paid = 0;
        $penalty->save();

        $penaltiesState[] = ['model' => $penalty, 'amount' => $penaltyAmount, 'amount_paid' => 0.0];
    }

    /**
     * @param  array<int, array>  $installmentsState
     * @param  array<int, array>  $penaltiesState
     */
    private function outstandingFromState(array $installmentsState, array $penaltiesState): float
    {
        return $this->installmentBalance($installmentsState) + $this->penaltyBalance($penaltiesState);
    }

    /**
     * @param  array<int, array>  $installmentsState
     */
    private function installmentBalance(array $installmentsState): float
    {
        return array_sum(array_map(fn ($s) => max(0.0, $s['amount'] - $s['amount_paid']), $installmentsState));
    }

    /**
     * @param  array<int, array>  $penaltiesState
     */
    private function penaltyBalance(array $penaltiesState): float
    {
        return array_sum(array_map(fn ($s) => max(0.0, $s['amount'] - $s['amount_paid']), $penaltiesState));
    }

    private function syncCompletionStatus(Loan $loan, float $outstanding, $lastPaidOn = null): void
    {
        $fullyPaid = $outstanding <= 0.0;

        // A loan is completed on the date of the payment that cleared it (not the day it was typed in).
        $completedAt = $lastPaidOn ? CarbonImmutable::parse($lastPaidOn)->setTime(12, 0) : CarbonImmutable::now();

        if ($fullyPaid && $loan->status === Loan::STATUS_DISBURSED) {
            $loan->update(['status' => Loan::STATUS_COMPLETED, 'completed_at' => $completedAt]);
            $history = LoanStatusHistory::create([
                'loan_id' => $loan->id,
                'from_status' => Loan::STATUS_DISBURSED,
                'to_status' => Loan::STATUS_COMPLETED,
                'changed_by' => null,
                'note' => 'Fully paid.',
            ]);
            $history->forceFill(['created_at' => $completedAt, 'updated_at' => $completedAt])->saveQuietly();
        } elseif ($fullyPaid && $loan->status === Loan::STATUS_COMPLETED) {
            // Keep the completion date in step with the payments (e.g. a back-dated payment).
            if ($loan->completed_at?->toDateString() !== $completedAt->toDateString()) {
                $loan->update(['completed_at' => $completedAt]);
            }
            LoanStatusHistory::where('loan_id', $loan->id)->where('from_status', Loan::STATUS_DISBURSED)->where('to_status', Loan::STATUS_COMPLETED)
                ->latest('id')->first()?->forceFill(['created_at' => $completedAt, 'updated_at' => $completedAt])->saveQuietly();
        } elseif (! $fullyPaid && $loan->status === Loan::STATUS_COMPLETED) {
            $loan->update(['status' => Loan::STATUS_DISBURSED, 'completed_at' => null]);
            LoanStatusHistory::create([
                'loan_id' => $loan->id,
                'from_status' => Loan::STATUS_COMPLETED,
                'to_status' => Loan::STATUS_DISBURSED,
                'changed_by' => null,
                'note' => 'A payment was edited or removed; the loan has a balance again.',
            ]);
        }
    }
}
