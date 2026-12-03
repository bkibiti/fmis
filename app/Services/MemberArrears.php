<?php

namespace App\Services;

use App\Models\MemberDue;
use App\Models\MemberFine;
use App\Models\MemberPenalty;
use Carbon\CarbonImmutable;

/**
 * What each member owes today: past-due contributions + unpaid contribution penalties +
 * unpaid fines (the same rule as the dashboard's arrears).
 */
class MemberArrears
{
    /**
     * @return array<int, float> member_id => amount owed (only members who owe something)
     */
    public function all(): array
    {
        $today = CarbonImmutable::now('Africa/Dar_es_Salaam')->toDateString();

        $fees = MemberDue::query()->where('due_date', '<', $today)
            ->selectRaw('member_id, SUM(amount - amount_paid) as total')->groupBy('member_id')->pluck('total', 'member_id');
        $penalties = MemberPenalty::query()
            ->selectRaw('member_id, SUM(amount - amount_paid) as total')->groupBy('member_id')->pluck('total', 'member_id');
        $fines = MemberFine::query()
            ->selectRaw('member_id, SUM(amount - amount_paid) as total')->groupBy('member_id')->pluck('total', 'member_id');

        $owing = [];
        foreach ($fees->keys()->merge($penalties->keys())->merge($fines->keys())->unique() as $id) {
            $owed = (float) ($fees[$id] ?? 0) + (float) ($penalties[$id] ?? 0) + (float) ($fines[$id] ?? 0);
            if ($owed > 0.5) {
                $owing[(int) $id] = $owed;
            }
        }

        return $owing;
    }
}
