<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Quién puede corregir un error de registro: administración siempre; el anfitrión
 * solo dentro de las 48 horas (el mismo plazo de la venta suelta atrasada).
 * Siempre con motivo escrito, que queda en Actividad.
 */
class CorrectionWindow
{
    public const HOURS = 48;

    public static function allows(?User $user, ?CarbonInterface $when): bool
    {
        if ($user?->isAdministrador()) {
            return true;
        }

        return (bool) $user?->isRecepcion() && $when !== null && $when->gte(now()->subHours(self::HOURS));
    }
}
