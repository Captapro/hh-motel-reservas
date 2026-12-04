<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cotización a medio armar: guarda el formulario para seguir después. No retiene Playrooms. */
class QuoteDraft extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
