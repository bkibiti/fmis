<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Percentage of a year's loan profit shared out to members by shares (the rest stays with
 * the group). A year without its own row uses the latest earlier year's rate, else 50%.
 */
class ShareProfitRate extends Model
{
    public const DEFAULT_PERCENT = 50.0;

    protected $table = 'share_profit_rates';

    protected $fillable = ['year', 'percent', 'updated_by'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'percent' => 'decimal:2',
        ];
    }

    public static function forYear(int $year): float
    {
        $rate = static::query()->where('year', '<=', $year)->orderByDesc('year')->value('percent');

        return $rate !== null ? (float) $rate : self::DEFAULT_PERCENT;
    }
}
