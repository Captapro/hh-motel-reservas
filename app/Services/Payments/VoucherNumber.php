<?php

namespace App\Services\Payments;

/** El N° de voucher como lo escribe recepción: "33", "v33", "V 33" o "N° 33" son el mismo. */
class VoucherNumber
{
    private const PATTERN = '/^\s*(?:voucher|v|n)?\s*[°º.#-]*\s*(\d+)\s*$/iu';

    public static function number(?string $typed): ?int
    {
        return preg_match(self::PATTERN, (string) $typed, $m) && (int) $m[1] > 0 ? (int) $m[1] : null;
    }

    /** Lo que se guarda: solo los dígitos. Lo que no es un correlativo queda tal cual. */
    public static function clean(?string $typed): ?string
    {
        $typed = trim((string) $typed);

        return preg_match(self::PATTERN, $typed, $m) ? $m[1] : ($typed === '' ? null : $typed);
    }
}
