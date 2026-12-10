<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Formatos de las pantallas de Control de aseo (minutos y horas de Chile). */
class AseoFormat
{
    public static function minutes(?int $m): string
    {
        return $m === null ? '—' : ($m >= 60 ? intdiv($m, 60).' h '.($m % 60).' min' : $m.' min');
    }

    public static function at(?CarbonInterface $d): string
    {
        return $d ? $d->copy()->timezone('America/Santiago')->format('d/m H:i') : '—';
    }

    public static function time(?CarbonInterface $d): string
    {
        return $d ? $d->copy()->timezone('America/Santiago')->format('H:i') : '—';
    }

    /** Diferencia contra el promedio: «+4» en rojo si tardó más, «−3» en verde si menos. */
    public static function delta(?int $delta): string
    {
        if ($delta === null) {
            return '';
        }
        $class = $delta > 0 ? 'slow' : 'fast';

        return '<span class="'.$class.'">'.($delta > 0 ? '+' : '−').abs($delta).'</span>';
    }
}
