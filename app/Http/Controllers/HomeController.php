<?php

namespace App\Http\Controllers;

use App\Models\MemberDue;
use App\Services\DashboardService;
use App\Services\GroupStatusService;
use App\Services\MemberSummaryService;
use App\Services\ShareService;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    // login form
    public function login()
    {
        return view('auth.login');
    }

    /**
     * The post-login landing page: the group status dashboard, read-only, for every logged-in
     * user. On phones, a member-only login sees their own summary first.
     */
    public function index(Request $request, DashboardService $dashboard, GroupStatusService $groupStatus, MemberSummaryService $summaries, ShareService $shareService): Renderable
    {
        $year = (int) $request->query('year', now('Africa/Dar_es_Salaam')->year);

        // Shares for the current year (profit split is by shares and months held).
        $shares = $shareService->summary((int) now('Africa/Dar_es_Salaam')->year);

        $me = null;
        if (isMemberOnlyUser()) {
            $member = $request->user()->member;
            $payments = $member->payments()->with('paymentType')->reorder()->orderByDesc('paid_on')->orderByDesc('id')->get();
            // How many members have fully paid this month's fee, for the "Group fund" card.
            $thisMonth = MemberDue::query()
                ->where('period', now('Africa/Dar_es_Salaam')->startOfMonth()->toDateString())
                ->get(['amount', 'amount_paid']);

            $me = [
                'member' => $member,
                'summary' => $summaries->build($member, $payments, []),
                'recent' => $payments->take(2),
                'month_paid' => $thisMonth->filter(fn ($d) => (float) $d->amount_paid >= (float) $d->amount - 0.5)->count(),
                'month_members' => $thisMonth->count(),
                'shares' => $shareService->forMember($shares, $member),
            ];
        }

        return view('dashboard', [
            'year' => $year,
            'years' => $dashboard->availableYears(),
            'status' => $groupStatus->build($year),
            'me' => $me,
            'shares' => $shares,
        ]);
    }

    /**
     * "More" tab on phones: every page that does not have its own tab.
     */
    public function more(): Renderable
    {
        return view('more');
    }
}
