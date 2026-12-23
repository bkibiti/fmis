<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanStatusHistory;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Loans are entered by an administrator once the money has been given out: there is no
 * application or approval step. All calculation is delegated to LoanCalculator (schedule) and
 * LoanLedger (repayments and penalties); this class validates, persists and records the audit
 * trail.
 */
class LoanService
{
    public function __construct(
        private readonly LoanEligibility $eligibility,
        private readonly LoanCalculator $calculator,
        private readonly LoanLedger $ledger,
    ) {}

    /**
     * Records a loan as released on the given date (today or earlier) and creates its repayment
     * schedule.
     */
    public function record(Member $member, LoanType $loanType, float $amount, int $months, string $releasedOn, int $paymentMethodId, User $actingUser): Loan
    {
        $this->guardAgainstSelfDealing($member->id, $actingUser, 'record');

        $releaseDate = $this->releaseDate($releasedOn);

        if ($this->eligibility->hasActiveLoan($member)) {
            throw ValidationException::withMessages(['member_id' => 'This member already has a loan that is not fully repaid. Record its repayments first.']);
        }

        if (! $loanType->is_active) {
            throw ValidationException::withMessages(['loan_type_id' => 'This loan type is not active.']);
        }

        if (! $this->eligibility->withinLoanTypeLimits($loanType, $amount, $months)) {
            throw ValidationException::withMessages([
                'amount' => "Amount must be between TZS {$loanType->min_amount} and TZS {$loanType->max_amount}, and duration between {$loanType->min_duration_months} and {$loanType->max_duration_months} months.",
            ]);
        }

        return DB::transaction(function () use ($member, $loanType, $amount, $months, $releaseDate, $paymentMethodId, $actingUser) {
            $loan = new Loan;
            $loan->member_id = $member->id;
            $loan->loan_type_id = $loanType->id;
            $loan->requested_amount = $amount;
            $loan->requested_duration_months = $months;
            $loan->interest_method = $loanType->interest_method;
            $loan->interest_rate = $loanType->interest_rate;
            $loan->penalty_percent = $loanType->penalty_percent;
            $loan->installment_rounding = $loanType->installment_rounding ?? 1;
            $loan->interest_rounding = $loanType->interest_rounding ?? 1;
            $loan->status = Loan::STATUS_DISBURSED;
            $loan->disbursed_by = $actingUser->id;
            $loan->disbursed_at = now();
            $loan->disbursed_on = $releaseDate->toDateString();
            $loan->disbursement_payment_method_id = $paymentMethodId;
            $loan->save();

            $this->createSchedule($loan, $releaseDate);

            $this->recordHistory($loan, null, Loan::STATUS_DISBURSED, $actingUser, 'Loan recorded.', $releaseDate->setTime(12, 0));

            // A back-dated loan may already be past installments or its end date: work out its
            // standing (and any penalties) straight away instead of waiting for the daily refresh.
            $this->ledger->rebuildForLoan($loan);

            return $loan->refresh();
        });
    }

    /**
     * Correct the release date of a loan (e.g. a backlog loan entered with the wrong date).
     * Installment amounts stay the same; due dates move to run monthly from the new release
     * date, and penalties/status are recalculated.
     */
    public function changeDisbursementDate(Loan $loan, User $user, string $releasedOn): Loan
    {
        $date = $this->releaseDate($releasedOn);

        return DB::transaction(function () use ($loan, $user, $date) {
            $old = $loan->disbursed_on?->format('j M Y');

            foreach ($loan->installments()->orderBy('number')->get() as $installment) {
                $months = $loan->interest_method === LoanType::METHOD_END_OF_TERM
                    ? $loan->effectiveDurationMonths()
                    : (int) $installment->number;

                $installment->due_date = $date->addMonthsNoOverflow($months)->toDateString();
                $installment->save();
            }

            $loan->disbursed_on = $date->toDateString();
            $loan->save();

            LoanStatusHistory::where('loan_id', $loan->id)->whereNull('from_status')
                ->get()->each(fn ($h) => $h->forceFill(['created_at' => $date->setTime(12, 0), 'updated_at' => $date->setTime(12, 0)])->saveQuietly());

            if ($old !== $date->format('j M Y')) {
                $this->recordHistory($loan, $loan->status, $loan->status, $user, 'Release date corrected from '.$old.' to '.$date->format('j M Y').'.');
            }

            $this->ledger->rebuildForLoan($loan);

            return $loan->refresh();
        });
    }

    /**
     * Removes a loan entered by mistake, with its schedule, penalties and history. Only possible
     * while it has no repayments.
     */
    public function delete(Loan $loan, User $actingUser): void
    {
        $this->guardAgainstSelfDealing($loan->member_id, $actingUser, 'delete');

        DB::transaction(function () use ($loan) {
            if ($loan->payments()->exists()) {
                throw ValidationException::withMessages(['loan' => 'This loan has repayments recorded, so it cannot be deleted.']);
            }

            // Repayments that were deleted earlier still point at the loan; let go of them.
            Payment::onlyTrashed()->where('loan_id', $loan->id)->get()->each(function (Payment $payment) {
                $payment->loan_id = null;
                $payment->save();
            });

            // Removed here rather than left to ON DELETE CASCADE: the live database was not built from migrations.
            foreach (['loan_penalties', 'loan_installments', 'loan_status_histories', 'loan_guarantors'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('loan_id', $loan->id)->delete();
                }
            }

            $loan->delete();
        });
    }

    private function createSchedule(Loan $loan, CarbonImmutable $releaseDate): void
    {
        $rows = $this->calculator->installments(
            $loan->effectiveAmount(),
            (float) $loan->interest_rate,
            $loan->effectiveDurationMonths(),
            $loan->interest_method,
            $releaseDate,
            (int) $loan->installment_rounding,
            (int) $loan->interest_rounding,
        );

        foreach ($rows as $row) {
            $loan->installments()->create([
                'number' => $row['number'],
                'due_date' => $row['due_date']->toDateString(),
                'principal' => $row['principal'],
                'interest' => $row['interest'],
                'amount' => $row['amount'],
                'amount_paid' => 0,
            ]);
        }
    }

    private function releaseDate(string $releasedOn): CarbonImmutable
    {
        $date = CarbonImmutable::parse($releasedOn)->startOfDay();

        if ($date->toDateString() > now()->toDateString()) {
            throw ValidationException::withMessages(['disbursed_on' => 'The release date cannot be in the future.']);
        }

        return $date;
    }

    /**
     * Staff who are also members cannot record or delete their own loan. Superusers are exempt
     * and can act on any loan.
     */
    private function guardAgainstSelfDealing(int $memberId, User $actingUser, string $action): void
    {
        if ($actingUser->hasRole('Superuser')) {
            return;
        }

        if ($actingUser->member !== null && (int) $actingUser->member->id === $memberId) {
            throw ValidationException::withMessages(['member_id' => "You cannot {$action} your own loan."]);
        }
    }

    private function recordHistory(Loan $loan, ?string $fromStatus, string $toStatus, ?User $actingUser, ?string $note, ?CarbonImmutable $at = null): void
    {
        $history = new LoanStatusHistory;
        $history->loan_id = $loan->id;
        $history->from_status = $fromStatus;
        $history->to_status = $toStatus;
        $history->changed_by = $actingUser?->id;
        $history->note = $note;
        $history->save();

        if ($at !== null && ! $at->isSameDay(now())) {
            $history->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
        }
    }
}
