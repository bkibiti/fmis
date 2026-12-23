<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One SMS sent (or logged in test mode) by the app.
 */
class SmsMessage extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_TEST = 'test';

    /** Why a message was sent => label shown in the log. */
    public const TYPES = [
        'test' => 'Test',
        'custom' => 'Custom message',
        'contribution_due_soon' => 'Contribution due soon',
        'contribution_due_today' => 'Contribution due today',
        'contribution_overdue' => 'Contribution unpaid',
        'arrears_summary' => 'Arrears summary',
        'loan_due_soon' => 'Loan installment due soon',
        'loan_overdue' => 'Loan overdue',
        'loan_still_unpaid' => 'Loan still unpaid',
        'penalty_added' => 'New penalty',
        'loan_given' => 'Loan given',
    ];

    protected $table = 'sms_messages';

    protected $fillable = [
        'member_id', 'phone', 'message', 'type', 'reference', 'status',
        'response_code', 'response', 'segments', 'sent_by',
    ];

    protected function casts(): array
    {
        return ['segments' => 'integer'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type)));
    }
}
