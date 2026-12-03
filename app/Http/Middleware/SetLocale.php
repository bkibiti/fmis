<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Language for each request: the choice made with the language switcher (kept in the session
 * and on the user), else Swahili.
 */
class SetLocale
{
    public const LOCALES = ['sw' => 'Kiswahili', 'en' => 'English'];

    /** Everyone starts in Swahili until they pick English with the switcher. */
    public const DEFAULT = 'sw';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale');

        if (! isset(self::LOCALES[$locale ?? ''])) {
            $user = $request->user();
            $locale = $user?->locale;

            if (! isset(self::LOCALES[$locale ?? ''])) {
                $locale = self::DEFAULT;
            }
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
