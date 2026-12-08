<?php

namespace App\Services\Booking;

use App\Models\AuditLog;
use App\Models\OperationalSetting;
use App\Models\Room;

/**
 * Cuando el interruptor «recepción confirma el aseo» está APAGADO, el Playroom
 * queda disponible apenas la mucama termina, sin esperar a recepción. Hace lo
 * mismo que el botón de recepción (RoomBoardController::markAseoReady).
 */
class AseoAutoConfirm
{
    public static function enabled(): bool
    {
        // Sin fila o sin valor se trata como ENCENDIDO (el comportamiento de siempre).
        $value = OperationalSetting::query()->value('aseo_needs_reception_confirm');

        return $value !== null && ! (bool) $value;
    }

    /** Libera la pieza si el interruptor está apagado y la mucama ya reportó el aseo. Devuelve si la liberó. */
    public static function releaseIfOff(Room $room, string $by, int $staffId): bool
    {
        $room->refresh();
        if (! self::enabled() || $room->operational_status !== 'aseo' || ! $room->aseo_reported_at) {
            return false;
        }

        $old = $room->only(['operational_status', 'aseo_reported_by', 'aseo_reported_at']);
        $room->update(['operational_status' => 'activa', 'aseo_override_at' => now(), 'aseo_reported_by' => null, 'aseo_reported_at' => null]);
        AuditLog::record(null, 'habitacion.aseo_listo', 'Room', $room->id, $old, [
            'operational_status' => 'activa', 'cleaned_by' => $by, 'staff_id' => $staffId, 'auto' => true,
        ]);

        return true;
    }
}
