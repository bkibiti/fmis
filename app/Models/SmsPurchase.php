<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One batch of SMS credit bought from the provider: how many and what was paid. Recorded on
 * the Usage and set-up page so SMS credit there reflects real purchases, not a guess.
 */
class SmsPurchase extends Model
{
    protected $table = 'sms_purchases';

    protected $fillable = ['sms_count', 'price', 'purchased_on', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'sms_count' => 'integer',
            'price' => 'decimal:2',
            'purchased_on' => 'date',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
