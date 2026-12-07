<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cierre extendido por una vez: la tarifa sigue atendiendo desde su cierre
 * normal (from_at) hasta until_at. Se apaga sola al pasar la hora.
 */
#[Fillable(['rate_rule_id', 'from_at', 'until_at', 'reason', 'kind', 'created_by'])]
class ClosingExtension extends Model
{
    protected function casts(): array
    {
        return [
            'from_at' => 'datetime',
            'until_at' => 'datetime',
        ];
    }

    public function rateRule(): BelongsTo
    {
        return $this->belongsTo(RateRule::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
