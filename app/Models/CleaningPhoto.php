<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Foto que una mucama adjunta al terminar un aseo; se guarda comprimida en la base y se borra a los 30 días. */
#[Fillable(['room_cleaning_id', 'mime', 'data', 'size', 'created_at'])]
class CleaningPhoto extends Model
{
    public const RETENTION_DAYS = 30;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function contents(): string
    {
        return (string) base64_decode($this->data, true);
    }
}
