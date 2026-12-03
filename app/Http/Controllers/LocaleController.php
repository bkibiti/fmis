<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    /**
     * Language switcher: remember the choice for this session and, when logged in, for next time.
     */
    public function switch(Request $request, string $locale): RedirectResponse
    {
        abort_unless(isset(SetLocale::LOCALES[$locale]), 404);

        $request->session()->put('locale', $locale);

        if ($user = $request->user()) {
            $user->forceFill(['locale' => $locale])->save();
        }

        return redirect()->back();
    }
}
