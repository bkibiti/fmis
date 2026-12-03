<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentType;
use App\Models\ShareProfitRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Members' shares (hisa) and the year-end split of loan profit.
 *
 * Shares are bought with "Shares" payments; each payment stores how many shares it bought
 * (amount / share price at the time). Shares are kept from year to year.
 *
 * Profit split for a year, by shares AND months held:
 *  - share-months: every share counts once for each month of the year it was held. A share
 *    bought before the year counts 12; one bought in March counts 10 (March to December).
 *  - profit pool: loan profit earned in the year = interest paid on installments due that year
 *    + loan penalties paid that were charged that year.
 *  - only the year's set percentage of that profit is shared out (Settings, e.g. 50%); the
 *    rest stays with the group.
 *  - a member's share = profit to share x member's share-months / all share-months.
 * During the year the figures are estimates: the pool keeps growing until 31 December.
 */
class ShareService
{
    private const TIMEZONE = 'Africa/Dar_es_Salaam';

    public function price(): float
    {
        $price = (float) getSettings('share_price');

        return $price > 0 ? $price : 1000.0;
    }

    /**
     * Shares payments (not deleted), oldest first.
     */
    private function purchases(?Member $member = null): Collection
    {
        return Payment::query()
            ->whereHas('paymentType', fn ($q) => $q->where('ledger_role', PaymentType::ROLE_SHARES))
            ->when($member, fn ($q) => $q->where('member_id', $member->id))
            ->orderBy('paid_on')
            ->get(['id', 'member_id', 'amount', 'shares', 'paid_on']);
    }

    /**
     * Months of $year a share bought on $paidOn is held (0 if bought after the year).
     */
    private function monthsHeld(CarbonImmutable $paidOn, int $year): int
    {
        if ($paidOn->year < $year) {
            return 12;
        }
        if ($paidOn->year > $year) {
            return 0;
        }

        return 12 - $paidOn->month + 1;
    }

    /**
     * Loan profit earned in $year: interest paid on installments due that year + loan
     * penalties paid that were charged that year.
     */
    public function profitPool(int $year): float
    {
        $pool = 0.0;

        $loans = Loan::query()
            ->whereIn('status', [Loan::STATUS_DISBURSED, Loan::STATUS_COMPLETED])
            ->with(['installments', 'penalties'])
            ->get();

        foreach ($loans as $loan) {
            foreach ($loan->installments as $installment) {
                if ($installment->due_date->year === $year) {
                    $pool += min((float) $installment->amount_paid, (float) $installment->interest);
                }
            }
            foreach ($loan->penalties as $penalty) {
                if ($penalty->charged_on->year === $year) {
                    $pool += (float) $penalty->amount_paid;
                }
            }
        }

        return $pool;
    }

    /**
     * Everything the shares page and the dashboards need for one year.
     *
     * @return array{year: int, price: float, shares: int, value: float, profit: float, percent: float, pool: float, kept: float, share_months: int,
     *               per_share_full_year: float, is_final: bool, members: Collection}
     */
    public function summary(int $year): array
    {
        $purchases = $this->purchases()->filter(fn ($p) => $p->paid_on->year <= $year);
        $profit = $this->profitPool($year);
        $percent = ShareProfitRate::forYear($year);
        // The part of the year's loan profit shared out to members; the rest stays with the group.
        $pool = $profit * $percent / 100;

        $byMember = $purchases->groupBy('member_id')->map(function (Collection $rows) use ($year) {
            return [
                'shares' => (int) $rows->sum('shares'),
                'value' => (float) $rows->sum('amount'),
                'share_months' => (int) $rows->sum(fn ($p) => (int) $p->shares * $this->monthsHeld(CarbonImmutable::parse($p->paid_on), $year)),
            ];
        });

        $totalShareMonths = (int) $byMember->sum('share_months');
        $names = Member::query()->whereIn('id', $byMember->keys())->pluck('name', 'id');

        $members = $byMember->map(fn ($row, $memberId) => $row + [
            'member_id' => $memberId,
            'name' => $names[$memberId] ?? 'Member',
            'percent' => $totalShareMonths > 0 ? $row['share_months'] / $totalShareMonths * 100 : 0.0,
            'profit' => $totalShareMonths > 0 ? $pool * $row['share_months'] / $totalShareMonths : 0.0,
        ])->sortByDesc('shares')->values();

        return [
            'year' => $year,
            'price' => $this->price(),
            'shares' => (int) $byMember->sum('shares'),
            'value' => (float) $byMember->sum('value'),
            'profit' => $profit,
            'percent' => $percent,
            'pool' => $pool,
            'kept' => $profit - $pool,
            'share_months' => $totalShareMonths,
            // What one share held for the whole year earns.
            'per_share_full_year' => $totalShareMonths > 0 ? $pool * 12 / $totalShareMonths : 0.0,
            'is_final' => $year < CarbonImmutable::now(self::TIMEZONE)->year,
            'members' => $members,
            // For the shares page: shares bought during the year, and the latest purchases.
            'bought_in_year' => (int) $purchases->filter(fn ($p) => $p->paid_on->year === $year)->sum('shares'),
            'recent' => $purchases->sortByDesc(fn ($p) => $p->paid_on->format('Ymd').str_pad((string) $p->id, 10, '0', STR_PAD_LEFT))
                ->take(5)
                ->map(fn ($p) => [
                    'name' => $names[$p->member_id] ?? Member::query()->whereKey($p->member_id)->value('name') ?? 'Member',
                    'paid_on' => CarbonImmutable::parse($p->paid_on),
                    'shares' => (int) $p->shares,
                    'amount' => (float) $p->amount,
                ])->values(),
        ];
    }

    /**
     * One member's line from summary(), or zeros if they hold no shares.
     *
     * @return array{shares: int, value: float, share_months: int, percent: float, profit: float}
     */
    public function forMember(array $summary, Member $member): array
    {
        return $summary['members']->firstWhere('member_id', $member->id)
            ?? ['shares' => 0, 'value' => 0.0, 'share_months' => 0, 'percent' => 0.0, 'profit' => 0.0];
    }
}
