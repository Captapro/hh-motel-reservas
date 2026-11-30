<?php

namespace App\Models;

use App\Services\Historical\CategoryNames;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded([])]
class HistoricalSale extends Model
{
    protected function casts(): array
    {
        return ['sold_on' => 'date'];
    }

    public function guests(): HasMany
    {
        return $this->hasMany(HistoricalGuest::class);
    }

    /**
     * En qué grupo cuenta la línea: la planilla mezcla en "extra core" la hora
     * extra, la persona adicional ("Goloso") y otros servicios (lavandería…),
     * y aparte van los extras (productos) y los pagos fraccionados.
     */
    public function concept(): string
    {
        return match (true) {
            $this->sale_type === 'ALOJAMIENTO' => 'alojamiento',
            // Cobros por daños (p. ej. «Reparación por daños», 31-oct, $300.000 anotado como persona
            // adicional): no son venta de extras, van aparte para no inflar los extras core.
            $this->isDamageCharge() => 'danos',
            $this->sale_type === 'EXTRAS' => 'extras',
            $this->sale_type === 'PAGO FRACCIONADO' => 'fraccionado',
            $this->sale_type === 'EXTRA CORE' && str_contains(mb_strtoupper((string) $this->detail), 'HORA EXTRA') => 'hora_extra',
            // En las planillas antiguas "extra core" es el Goloso (persona adicional): una línea
            // sin detalle cuenta como tal, salvo que diga otra cosa (lavandería, toalla…).
            $this->sale_type === 'EXTRA CORE' && ($this->isBlankDetail() || str_contains(mb_strtoupper((string) $this->detail), 'GOLOSO') || str_contains(mb_strtoupper((string) $this->detail), 'PERSONA')) => 'persona_adicional',
            $this->sale_type === 'EXTRA CORE' => 'servicios',
            default => 'otros',
        };
    }

    public function isDamageCharge(): bool
    {
        return preg_match('/da[ñn]os?\b|reparaci[oó]n|indemniz/iu', $this->detail.' '.$this->notes) === 1;
    }

    private function isBlankDetail(): bool
    {
        return trim((string) $this->detail) === '';
    }

    /** Tipo de playroom con el nombre de hoy (la planilla antigua dice STANDARD, XL, S…). */
    public function categoryName(): ?string
    {
        return CategoryNames::canonical($this->category, $this->room_label);
    }

    /** Venta total de la línea (alojamiento/extras principales + extras). */
    public function total(): int
    {
        return (int) $this->amount_main + (int) $this->amount_extras;
    }
}
