<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['store_credit_id', 'booking_id', 'amount', 'channel', 'used_by'])]
class StoreCreditUse extends Model
{
    public function storeCredit(): BelongsTo
    {
        return $this->belongsTo(StoreCredit::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
