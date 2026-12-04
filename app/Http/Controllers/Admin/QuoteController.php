<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PricingException;
use App\Exceptions\RoomNotAvailableException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\RateRulePrice;
use App\Models\Room;
use App\Services\Pricing\PriceCalculator;
use App\Services\Quotes\QuoteService;
use App\Support\Phone;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Cotizaciones de grupo: elegir Playrooms y personas, retenerlos y compartir el link de pago. */
class QuoteController extends Controller
{
    private const HOLD_HOURS = [2, 6, 12, 24, 48, 72];

    public function index(Request $request, QuoteService $quotes, PriceCalculator $prices): View
    {
        Booking::releaseExpired();
        $search = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'duration' => ['nullable', 'integer', 'min:30'],
        ]);

        $options = collect();
        $searched = filled($search['date'] ?? null) && filled($search['time'] ?? null) && filled($search['duration'] ?? null);
        $problem = null;
        if ($searched) {
            $startsAt = Carbon::parse($search['date'].' '.$search['time']);
            $minutes = (int) $search['duration'];
            if ($startsAt->isPast()) {
                $problem = 'Esa fecha y hora ya pasaron.';
            } else {
                foreach (Room::with('category')->orderBy('name')->get() as $room) {
                    if (! $room->category->is_active || ! $quotes->isFree($room, $startsAt, $minutes)) {
                        continue;
                    }
                    try {
                        $price = $prices->calculate($room, $startsAt, $startsAt->copy()->addMinutes($minutes), $minutes, 1);
                    } catch (PricingException $e) {
                        $problem = $e->getMessage();

                        continue;
                    }
                    $options->push([
                        'room' => $room,
                        'price' => $price['price_original'],
                        'extra_price' => (int) $price['rate_rule']->extra_person_price,
                        'base' => (int) $room->category->base_capacity,
                        'max' => (int) $room->category->max_capacity ?: 20,
                    ]);
                }
            }
        }

        return view('admin.quotes.index', [
            'search' => $search,
            'searched' => $searched,
            'options' => $options,
            'problem' => $options->isEmpty() ? $problem : null,
            'durations' => RateRulePrice::query()->distinct()->orderBy('duration_minutes')->pluck('duration_minutes'),
            'holdHours' => self::HOLD_HOURS,
            'quotes' => Quote::with('customer', 'bookings.room', 'bookings.addons', 'bookings.payments')->latest('id')->limit(40)->get(),
        ]);
    }

    public function store(Request $request, QuoteService $quotes): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'min:30'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/(\D*\d){9,}/'],
            'email' => ['nullable', 'email', 'max:120'],
            'hold_hours' => ['required', 'in:'.implode(',', self::HOLD_HOURS)],
            'notes' => ['nullable', 'string', 'max:500'],
            'rooms' => ['required', 'array', 'min:1', 'max:15'],
            'rooms.*' => ['integer', 'exists:rooms,id'],
            'guests' => ['required', 'array'],
        ], ['rooms.required' => 'Marca al menos un Playroom.', 'phone.regex' => 'Escribe el teléfono completo.'],
            ['name' => 'nombre', 'phone' => 'teléfono', 'email' => 'correo']);

        $startsAt = Carbon::parse($data['date'].' '.$data['time']);
        if ($startsAt->isPast()) {
            return back()->withInput()->withErrors(['date' => 'Esa fecha y hora ya pasaron.']);
        }
        $guests = collect($data['rooms'])->mapWithKeys(fn ($id) => [(int) $id => max(1, (int) ($data['guests'][$id] ?? 2))])->all();

        $customer = Customer::firstOrCreate(['phone_e164' => Phone::toE164($data['phone'])],
            ['name' => trim($data['name']), 'email' => $data['email'] ?? null]);
        if (! $customer->email && filled($data['email'] ?? null)) {
            $customer->update(['email' => $data['email']]);
        }
        if ($customer->blacklist_status === 'blocked') {
            return back()->withInput()->withErrors(['phone' => 'Ese cliente está bloqueado.']);
        }

        try {
            $quote = $quotes->create($customer, $startsAt, (int) $data['duration'], $guests, (int) $data['hold_hours'], $data['notes'] ?? null, auth()->id());
        } catch (RoomNotAvailableException|PricingException $e) {
            return back()->withInput()->withErrors(['rooms' => $e->getMessage()]);
        }

        return redirect()->route('admin.quotes.index')
            ->with('status', 'Cotización '.$quote->code.' creada por $'.number_format($quote->total(), 0, ',', '.').'. Copia el link y mándaselo al cliente.');
    }

    public function destroy(Quote $quote, QuoteService $quotes): RedirectResponse
    {
        return $quotes->annul($quote, auth()->id())
            ? back()->with('status', 'Cotización '.$quote->code.' anulada: los Playrooms quedaron libres.')
            : back()->withErrors(['quote' => 'No se puede anular: ya tiene un pago o un check-in. Hazlo reserva por reserva.']);
    }
}
