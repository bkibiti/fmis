<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;

/**
 * The rules a loan must meet before it is recorded. Used by both the entry-form preview and
 * LoanService's enforcement, so the warnings shown always match what gets validated on save.
 */
class LoanEligibility
{
    public function hasActiveLoan(Member $member): bool
    {
        return $member->loans()->whereIn('status', Loan::ACTIVE_STATUSES)->exists();
    }

    public function withinLoanTypeLimits(LoanType $loanType, float $amount, int $months): bool
    {
        return $amount >= (float) $loanType->min_amount
            && $amount <= (float) $loanType->max_amount
            && $months >= $loanType->min_duration_months
            && $months <= $loanType->max_duration_months;
    }
}
