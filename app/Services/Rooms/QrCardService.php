<?php

namespace App\Services\Rooms;

use App\Models\Room;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Collection;

/**
 * Tarjetas de QR listas para imprimir: solo el nombre y el código, con marco
 * de tarjeta y marco de corte. Tamaño de la tarjeta: 55 × 85 mm (vertical).
 */
class QrCardService
{
    public const CARD_W_MM = 55;

    public const CARD_H_MM = 85;

    /** Mismo QR que ya está impreso (misma URL y mismo nivel de corrección: el patrón no cambia), sin etiqueta y en alta resolución. */
    public function dataUri(string $url): string
    {
        $png = (new Builder(
            writer: new PngWriter,
            data: $url,
            size: 900,
            margin: 0,
        ))->build();

        return 'data:image/png;base64,'.base64_encode($png->getString());
    }

    /** «PLUS 210»: categoría + nombre del Playroom (sin repetir la categoría si el nombre ya la trae). */
    public function label(Room $room): string
    {
        $category = trim((string) $room->category?->name);

        return $category === '' || stripos($room->name, $category) === 0 ? $room->name : $category.' '.$room->name;
    }

    /** @return array{name: string, qr: string} */
    public function roomCard(Room $room): array
    {
        return ['name' => $this->label($room), 'qr' => $this->dataUri(route('rooms.qr.show', $room))];
    }

    /** Todas las tarjetas: cada Playroom, más el panel de mucamas y la ronda de turno. */
    public function allCards(Collection $rooms): array
    {
        $cards = $rooms->map(fn (Room $r) => $this->roomCard($r))->all();
        $cards[] = ['name' => 'Panel de mucamas', 'qr' => $this->dataUri(route('rooms.qr.mucama_panel'))];
        $cards[] = ['name' => 'Ronda de turno', 'qr' => $this->dataUri(route('shift_round.index'))];

        return $cards;
    }
}
