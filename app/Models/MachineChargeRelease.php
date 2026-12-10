<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobro de la máquina que un administrador dejó de contar como "sin registrar"
 * (por ejemplo, una prueba o un cobro que se devolvió), con el motivo.
 */
#[Fillable(['mp_payment_id', 'amount', 'charged_at', 'reason', 'released_by'])]
class MachineChargeRelease extends Model
{
    protected function casts(): array
    {
        return ['charged_at' => 'datetime', 'amount' => 'integer'];
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
