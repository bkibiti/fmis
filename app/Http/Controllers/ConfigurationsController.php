<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\ShareProfitRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConfigurationsController extends Controller
{
    /**
     * The only settings Wadau uses.
     */
    public const KEYS = ['group_name', 'share_price'];

    public function index(): View
    {
        $settings = Setting::whereIn('name', self::KEYS)->pluck('value', 'name');

        // Share of loan profit given to members, per year: every year already set plus the
        // current and next year, so next year's rate can be set in advance.
        $currentYear = (int) now('Africa/Dar_es_Salaam')->year;
        $years = ShareProfitRate::query()->pluck('year')
            ->merge([$currentYear, $currentYear + 1])
            ->unique()->sortDesc()->values();
        $profitRates = $years->mapWithKeys(fn ($year) => [$year => ShareProfitRate::forYear($year)]);

        return view('configurations.index', compact('settings', 'profitRates'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'group_name' => 'required|string|max:150',
            'share_price' => 'required|integer|min:1',
            'share_profit' => 'nullable|array',
            'share_profit.*' => 'required|numeric|min:0|max:100',
        ]);

        foreach (['group_name', 'share_price'] as $key) {
            $this->save($key, $data[$key] ?? null);
        }

        foreach ($data['share_profit'] ?? [] as $year => $percent) {
            if ((int) $year >= 2000 && (int) $year <= 2100) {
                ShareProfitRate::updateOrCreate(
                    ['year' => (int) $year],
                    ['percent' => (float) $percent, 'updated_by' => auth()->id()],
                );
            }
        }

        session()->flash('alert-success', 'Settings saved successfully!');

        return back();
    }

    private function save(string $key, ?string $value): void
    {
        Setting::where('name', $key)->update([
            'value' => $value,
            'updated_by' => auth()->id(),
        ]);
    }
}
