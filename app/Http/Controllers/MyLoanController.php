<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "My Loans" (spec section 3): view the member's own loans. Loans are entered by an
 * administrator, so this is read-only. Always scoped to auth()->user()->member, never a route
 * parameter.
 */
class MyLoanController extends Controller
{
    public function index(Request $request): View
    {
        $loans = $request->user()->member->loans()->with(['loanType', 'installments', 'penalties'])->get();

        return view('account.loans.index', compact('loans'));
    }

    public function show(Request $request, Loan $loan): View
    {
        abort_unless((int) $loan->member_id === (int) $request->user()->member->id, 403);

        $loan->load(['loanType', 'installments', 'penalties', 'statusHistory', 'payments.paymentMethod']);

        return view('account.loans.show', compact('loan'));
    }
}
