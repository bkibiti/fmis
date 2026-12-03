<?php

namespace App\Http\Controllers;

use App\Services\ShareService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Shares (hisa): who holds how many, and how this year's loan profit splits between them.
 */
class ShareController extends Controller
{
    public function index(Request $request, ShareService $shares): View
    {
        $year = (int) $request->query('year', now('Africa/Dar_es_Salaam')->year);
        $years = range(now('Africa/Dar_es_Salaam')->year, 2024);

        return view('shares.index', [
            'summary' => $shares->summary($year),
            'year' => $year,
            'years' => $years,
        ]);
    }
}
