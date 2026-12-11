<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Checklist de inspección de una habitación en un momento dado -- lo llena
 * recepción para saber si una pieza necesita mantención antes de volver a
 * ofrecerla. Cada fila es una inspección puntual, no un estado editable: el
 * historial completo queda a la vista por habitación.
 */
#[Fillable(['room_id', 'inspected_by', 'shift', 'checklist', 'needs_maintenance', 'notes', 'defects', 'photos', 'resolved_at', 'resolved_by', 'resolved_note', 'resolved_user_id', 'resolved_staff_id'])]
class RoomInspection extends Model
{
    /**
     * Ítems fijos del checklist -- clave usada en el JSON guardado y label
     * mostrado en el formulario. Si un ítem queda marcado "falla", la
     * inspección completa se marca needs_maintenance.
     *
     * @var array<string, string>
     */
    public const ITEMS = [
        'superficies' => 'Limpieza de superficies (ropa de cama y mobiliario especializado)',
        'utiles_aseo' => 'Útiles de aseo (papel higiénico, jabón/shampoo, toallas)',
        'electrico' => 'Sistema eléctrico (luces, ventilador y extractor)',
        'estufa' => 'Estufa',
    ];

    /**
     * Ítems de la pauta anterior (hasta el 11-dic-2026): ya no se piden, pero las rondas viejas
     * los guardaron y su historial tiene que seguir mostrando qué falló.
     *
     * @var array<string, string>
     */
    public const LEGACY_ITEMS = [
        'toallas' => 'Toallas',
        'espejos' => 'Espejos',
        'flogger' => 'Flogger',
        'confort_ropa_cama' => 'Confort / ropa de cama',
        'jabon_shampoo' => 'Jabón / shampoo',
        'luces' => 'Luces',
        'olor' => 'Olor',
        'ceniceros' => 'Ceniceros',
        'pilas_chapa' => 'Pilas de chapa',
        'reponer_aseo' => 'Reponer artículos de aseo',
    ];


    /** Ítems de temporada: solo se piden en la pauta si su interruptor está encendido. */
    public const SEASONAL = ['estufa' => 'inspect_heaters'];

    /**
     * Ítems que se piden hoy en la pauta (sin los de temporada apagados, como la estufa
     * fuera del invierno). El apagado queda guardado como «no_aplica».
     *
     * @return array<string, string>
     */
    public static function activeItems(): array
    {
        try {
            $settings = OperationalSetting::query()->first();
        } catch (\Illuminate\Database\QueryException) {
            $settings = null;
        }

        return array_filter(self::ITEMS, function ($label, $key) use ($settings) {
            $flag = self::SEASONAL[$key] ?? null;

            return ! $flag || (bool) ($settings?->{$flag} ?? false);
        }, ARRAY_FILTER_USE_BOTH);
    }

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'photos' => 'array',
            'needs_maintenance' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    /** La falla sigue abierta: marcó mantención y nadie la dio por corregida. */
    public function hasPendingFailure(): bool
    {
        return $this->needs_maintenance && ! $this->resolved_at;
    }

    /**
     * Ítems y muebles marcados «falla», por nombre (para mostrar qué hay que corregir).
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function failedItems(): \Illuminate\Support\Collection
    {
        $ck = (array) $this->checklist;
        $furniture = $this->room?->furniture ?? collect();

        return collect(self::ITEMS + self::LEGACY_ITEMS)->filter(fn ($label, $key) => ($ck[$key] ?? 'ok') === 'falla')->values()
            ->merge($furniture->filter(fn ($f) => (($ck['furniture'] ?? [])[$f->id] ?? 'ok') === 'falla')->map(fn ($f) => $f->name))
            ->values();
    }

    /**
     * Da la falla por corregida. Solo la última inspección del Playroom con falla abierta:
     * una más vieja ya quedó reemplazada por la ronda siguiente.
     */
    public function resolve(string $by, ?string $note, ?int $userId = null, ?int $staffId = null): bool
    {
        if (! $this->hasPendingFailure() || $this->room->latestInspection?->id !== $this->id) {
            return false;
        }
        $this->update(['resolved_at' => now(), 'resolved_by' => mb_substr($by, 0, 100), 'resolved_note' => filled($note) ? trim($note) : null,
            'resolved_user_id' => $userId, 'resolved_staff_id' => $staffId]);
        AuditLog::record($userId, 'habitacion.mantencion_corregida', 'Room', $this->room_id, ['inspection_id' => $this->id],
            ['resolved_by' => $this->resolved_by, 'resolved_note' => $this->resolved_note, 'staff_id' => $staffId]);

        return true;
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
