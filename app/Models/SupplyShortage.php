<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insumos que faltaron y por los que una mucama no pudo dejar lista una falla de mantención. */
class SupplyShortage extends Model
{
    /** Lo que se ofrece marcar; lo que no esté aquí se escribe en «Otro». */
    public const SUPPLIES = [
        'Toallas', 'Sábanas', 'Fundas de almohada', 'Jabón', 'Shampoo', 'Papel higiénico',
        'Preservativos', 'Ampolletas', 'Pilas', 'Control remoto', 'Bolsas de basura', 'Productos de limpieza',
    ];

    protected $fillable = ['room_id', 'room_inspection_id', 'staff_id', 'reported_by', 'items', 'note', 'resolved_at', 'resolved_by'];

    protected function casts(): array
    {
        return ['items' => 'array', 'resolved_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function summary(): string
    {
        return implode(', ', $this->items ?? []);
    }
}
