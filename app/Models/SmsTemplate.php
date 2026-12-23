<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Wording of one automatic SMS, edited on the SMS > Message templates page.
 * Placeholders such as {name} are filled in when the message is sent.
 */
class SmsTemplate extends Model
{
    /**
     * key => [name, when it is sent, placeholders it may use, default Swahili text]
     */
    public const DEFAULTS = [
        'contribution_due_soon' => [
            'Contribution due soon',
            'A few days before the contribution due date',
            ['name', 'group', 'month', 'amount', 'due_date'],
            'Habari {name}, mchango wako wa {month} wa TZS {amount} unatakiwa kulipwa kabla ya {due_date}. Asante. {group}',
        ],
        'contribution_due_today' => [
            'Contribution due today',
            'On the contribution due date, if not yet fully paid',
            ['name', 'group', 'month', 'amount', 'balance', 'due_date'],
            'Habari {name}, leo ni siku ya mwisho kulipa mchango wa {month}, TZS {amount}. Lipa kupitia M-Koba ili kuepuka adhabu. {group}',
        ],
        'contribution_overdue' => [
            'Contribution unpaid',
            'The day after the due date, if still not fully paid',
            ['name', 'group', 'month', 'amount', 'balance', 'due_date'],
            'Habari {name}, mchango wako wa {month} wa TZS {balance} haujalipwa. Adhabu inaweza kutozwa. Tafadhali lipa mapema. {group}',
        ],
        'arrears_summary' => [
            'Arrears summary',
            'On the 1st of each month, to members who still owe',
            ['name', 'group', 'total'],
            'Habari {name}, hadi leo unadaiwa jumla ya TZS {total} (michango na adhabu). Tafadhali lipa mapema kupitia M-Koba. {group}',
        ],
        'loan_due_soon' => [
            'Loan installment due soon',
            'A few days before each loan installment',
            ['name', 'group', 'amount', 'due_date', 'balance'],
            'Habari {name}, rejesho la mkopo wako la TZS {amount} linatakiwa kulipwa tarehe {due_date}. Salio la mkopo: TZS {balance}. {group}',
        ],
        'loan_overdue' => [
            'Loan overdue',
            'The day after a missed loan installment, to the borrower',
            ['name', 'group', 'amount', 'due_date', 'balance'],
            'Habari {name}, rejesho la mkopo la TZS {amount} la tarehe {due_date} halijalipwa, hivyo adhabu imeanza kutozwa. Tafadhali lipa haraka ili kupunguza adhabu. Salio la mkopo: TZS {balance}. {group}',
        ],
        'loan_still_unpaid' => [
            'Loan still unpaid',
            'Again and again while a loan repayment stays unpaid, after the penalty days. How often is set under "When they go out" (7 = once a week)',
            ['name', 'group', 'amount', 'due_date', 'days', 'balance'],
            'Habari {name}, rejesho la mkopo la tarehe {due_date} bado halijalipwa (siku {days}). Kiasi kilichochelewa ni TZS {amount}, na salio lote la mkopo ni TZS {balance}. Tafadhali lipa haraka. {group}',
        ],
        'loan_given' => [
            'Loan given',
            'Straight away, when a loan is recorded for a member',
            ['name', 'group', 'amount', 'date', 'interest', 'repay', 'due_date'],
            'Habari {name}, umepokea mkopo wa TZS {amount} tarehe {date}. Utarejesha TZS {repay} kabla ya {due_date}. {group}',
        ],
        'penalty_added' => [
            'New penalty',
            'In the morning run after a penalty is charged (one message a day)',
            ['name', 'group', 'penalty', 'reason', 'total'],
            'Habari {name}, umetozwa adhabu ya TZS {penalty} kwa {reason}. Jumla unayodaiwa sasa ni TZS {total}. {group}',
        ],
    ];

    /** Placeholder => [what it is, sample value for the preview] */
    public const PLACEHOLDERS = [
        'name' => ['Member name', 'Amedeus Oiso'],
        'group' => ['Group name', 'Family Friends'],
        'month' => ['Contribution month', 'Desemba 2026'],
        'amount' => ['Amount due', '15,000'],
        'balance' => ['Amount still unpaid / loan balance', '10,000'],
        'total' => ['Everything the member owes now', '45,000'],
        'due_date' => ['Due date', '10/12/2026'],
        'days' => ['Days late', '14'],
        'penalty' => ['Penalty amount', '2,000'],
        'reason' => ['Why the penalty was charged', 'kuchelewa mchango wa Novemba 2026'],
        'date' => ['Date the loan was given', '05/12/2026'],
        'interest' => ['Loan interest', '20,000'],
        'repay' => ['Total to repay (loan + interest)', '220,000'],
    ];

    protected $table = 'sms_templates';

    protected $fillable = ['key', 'body', 'enabled', 'updated_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public function name(): string
    {
        return __(self::DEFAULTS[$this->key][0] ?? $this->key);
    }

    public function when(): string
    {
        return __(self::DEFAULTS[$this->key][1] ?? '');
    }

    /** @return array<int, string> */
    public function placeholders(): array
    {
        return self::DEFAULTS[$this->key][2] ?? [];
    }

    public function defaultBody(): string
    {
        return self::DEFAULTS[$this->key][3] ?? '';
    }

    /**
     * The text with its placeholders filled in. Unknown placeholders are left as they are.
     *
     * @param  array<string, string|int|float>  $values
     */
    public function render(array $values): string
    {
        $pairs = [];
        foreach ($values as $key => $value) {
            $pairs['{'.$key.'}'] = (string) $value;
        }

        return trim(preg_replace('/[ \t]+/', ' ', strtr($this->body, $pairs)));
    }

    /**
     * The template for a key, created with the default wording if it is missing.
     */
    public static function for(string $key): ?self
    {
        if (! isset(self::DEFAULTS[$key])) {
            return null;
        }

        return static::firstOrCreate(['key' => $key], ['body' => self::DEFAULTS[$key][3], 'enabled' => true]);
    }
}
