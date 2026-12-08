<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Una hora del día en que se cierran automáticamente los turnos abiertos (1 = lunes ... 7 = domingo). */
#[Fillable(['weekday', 'close_time'])]
class ShiftCloseTime extends Model
{
    public const DAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
}
