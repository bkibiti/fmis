<?php

namespace App\Models;

use App\Services\LoanLedger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    public const STATUS_DISBURSED = 'disbursed';

    public const STATUS_COMPLETED = 'completed';

    /** @var array<int, string> A member can have only one loan in these statuses at a time. */
    public const ACTIVE_STATUSES = [
        self::STATUS_DISBURSED,
    ];

    protected $table = 'loans';

    protected $fillable = [
        'member_id', 'loan_type_id', 'requested_amount', 'requested_duration_months', 'purpose',
        'approved_amount', 'approved_duration_months',
        'interest_method', 'interest_rate', 'penalty_percent', 'installment_rounding', 'interest_rounding',
        'status',
        'disbursed_by', 'disbursed_at', 'disbursed_on',
        'disbursement_payment_method_id', 'disbursement_reference', 'disbursement_notes',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'requested_duration_months' => 'integer',
            'approved_amount' => 'decimal:2',
            'approved_duration_months' => 'integer',
            'interest_rate' => 'decimal:2',
            'penalty_percent' => 'decimal:2',
            'installment_rounding' => 'integer',
            'interest_rounding' => 'integer',
            'disbursed_at' => 'datetime',
            'disbursed_on' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function loanType(): BelongsTo
    {
        return $this->belongsTo(LoanType::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('number');
    }

    public function penalties(): HasMany
    {
        return $this->hasMany(LoanPenalty::class)->orderBy('charged_on');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(LoanStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function disbursedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    public function disbursementPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'disbursement_payment_method_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isMonthlyRollover(): bool
    {
        return $this->interest_method === LoanType::METHOD_MONTHLY_ROLLOVER;
    }

    /**
     * Plain-language reminder of how a running monthly loan is repaid; null for other loans.
     */
    public function repaymentNote(): ?string
    {
        $first = $this->installments->first();

        if (! $this->isMonthlyRollover() || $this->status !== self::STATUS_DISBURSED || $first === null) {
            return null;
        }

        $penalty = (float) $this->penalty_percent.'% a day, for up to '.LoanLedger::PENALTY_DAYS.' days';
        $second = $this->installments->get(1);

        if ($second === null) {
            return 'Interest of TZS '.formatAmount($first->interest).' is due on '.$first->due_date->format('j M Y')
                .'. Principal not repaid by then moves to a second month with interest charged again. Late interest is penalised at '.$penalty.'.';
        }

        return 'In its second month: everything still owed is due on '.$second->due_date->format('j M Y').'. It cannot be extended again; a late balance is penalised at '.$penalty.'.';
    }

    public function effectiveAmount(): float
    {
        return (float) ($this->approved_amount ?? $this->requested_amount);
    }

    public function effectiveDurationMonths(): int
    {
        return (int) ($this->approved_duration_months ?? $this->requested_duration_months);
    }

    /**
     * The loan period ends on the due date of the last installment. Null if there is no schedule.
     */
    public function periodEndDate(): ?CarbonImmutable
    {
        $lastDueDate = $this->installments()->max('due_date');

        return $lastDueDate ? CarbonImmutable::parse($lastDueDate) : null;
    }

    /** Everything the member pays on this loan: all installments (principal + interest) plus loan penalties. */
    public function totalPayable(): float
    {
        return (float) $this->installments->sum('amount') + (float) $this->penalties->sum('amount');
    }

    public function outstandingBalance(): float
    {
        $installmentBalance = (float) $this->installments->sum(fn (LoanInstallment $i) => $i->balance());
        $penaltyBalance = (float) $this->penalties->sum(fn (LoanPenalty $p) => $p->balance());

        return $installmentBalance + $penaltyBalance;
    }

    public function isOverdue(string $today): bool
    {
        $periodEnd = $this->periodEndDate();

        return $this->status === self::STATUS_DISBURSED
            && $periodEnd !== null
            && $periodEnd->toDateString() < $today
            && $this->outstandingBalance() > 0;
    }
}
