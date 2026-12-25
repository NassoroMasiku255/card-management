<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventPaymentMethod extends Model
{
    public const MAX_PER_EVENT = 5;

    protected $fillable = ['event_id', 'payment_name', 'payment_number', 'account_holder'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}