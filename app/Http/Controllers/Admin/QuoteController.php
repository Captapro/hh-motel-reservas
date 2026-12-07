<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\InvalidCouponException;
use App\Exceptions\PricingException;
use App\Exceptions\RoomNotAvailableException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteDraft;
use App\Models\RateRulePrice;
use App\Models\Room;
use App\Services\Pricing\CouponValidator;
use App\Services\Pricing\PriceCalculator;
use App\Services\Pricing\PromotionResolver;
use App\Support\CouponCode;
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

    private const CONTACT_RULES = [
        'first_name' => ['required', 'string', 'max:60'],
        'last_name' => ['nullable', 'string', 'max:60'],
        'phone' => ['required', 'string', 'max:30', 'regex:/(\D*\d){9,}/'],
        'email' => ['nullable', 'email', 'max:120'],
    ];

    /** Líneas libres: evento, espacio o servicio con su valor. */
    private const ITEM_RULES = [
        'items' => ['nullable', 'array', 'max:12'],
        'items.*.description' => ['nullable', 'string', 'max:150'],
        'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
        'items.*.unit_price' => ['nullable', 'integer', 'min:0', 'max:50000000'],
    ];

    private const CONTACT_LABELS = ['first_name' => 'nombre', 'last_name' => 'apellido', 'phone' => 'teléfono', 'email' => 'correo'];

    public function index(Request $request, QuoteService $quotes, PriceCalculator $prices): View
    {
        Booking::releaseExpired();
        $draft = $request->filled('draft') ? QuoteDraft::find($request->integer('draft')) : null;
        $search = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'duration' => ['nullable', 'integer', 'min:30'],
        ]);
        // Al abrir un borrador, la búsqueda sale de lo guardado.
        $search += array_filter(array_intersect_key($draft?->data ?? [], array_flip(['date', 'time', 'duration'])));

        $options = collect();
        $unavailable = collect();
        $searched = filled($search['date'] ?? null) && filled($search['time'] ?? null) && filled($search['duration'] ?? null);
        $problem = null;
        if ($searched) {
            $startsAt = Carbon::parse($search['date'].' '.$search['time']);
            $minutes = (int) $search['duration'];
            if ($startsAt->isPast()) {
                $problem = 'Esa fecha y hora ya pasaron.';
            } else {
                $label = $minutes % 60 === 0 ? ($minutes / 60).' h' : $minutes.' min';
                foreach (Room::with('category')->orderBy('name')->get() as $room) {
                    if ($reason = $quotes->unavailableReason($room, $startsAt, $minutes)) {
                        $unavailable->push(['room' => $room->name, 'reason' => $reason]);

                        continue;
                    }
                    try {
                        $price = $prices->calculate($room, $startsAt, $startsAt->copy()->addMinutes($minutes), $minutes, 1);
                    } catch (PricingException $e) {
                        $problem = $e->getMessage();
                        $unavailable->push(['room' => $room->name, 'reason' => 'no tiene tarifa de '.$label.' en ese horario']);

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
            'unavailable' => $unavailable->groupBy('reason'),
            'draft' => $draft,
            'drafts' => QuoteDraft::latest('updated_at')->limit(20)->get(),
            'problem' => $options->isEmpty() ? $problem : null,
            'canBuild' => $searched && Carbon::parse($search['date'].' '.$search['time'])->isFuture(),
            'durations' => RateRulePrice::query()->distinct()->orderBy('duration_minutes')->pluck('duration_minutes'),
            'holdHours' => self::HOLD_HOURS,
            'showAnnulled' => $request->boolean('anuladas'),
            'annulledCount' => Quote::whereNotNull('annulled_at')->count(),
            'quotes' => Quote::with('customer', 'bookings.room', 'bookings.addons', 'bookings.payments', 'counterSale')
                ->when(! $request->boolean('anuladas'), fn ($q) => $q->whereNull('annulled_at'))
                ->latest('id')->limit(40)->get(),
        ]);
    }

    public function store(Request $request, QuoteService $quotes): RedirectResponse
    {
        if ($request->input('action') === 'draft') {
            return $this->saveDraft($request);
        }
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'min:30'],
            ...self::CONTACT_RULES,
            'hold_hours' => ['required', 'in:'.implode(',', self::HOLD_HOURS)],
            'notes' => ['nullable', 'string', 'max:500'],
            'internal_notes' => ['nullable', 'string', 'max:1000'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'instructions' => ['nullable', 'string', 'max:1500'],
            'draft_id' => ['nullable', 'integer'],
            ...self::ITEM_RULES,
            'rooms' => ['nullable', 'array', 'max:15'],
            'rooms.*' => ['integer', 'exists:rooms,id'],
            'guests' => ['nullable', 'array'],
        ], ['phone.regex' => 'Escribe el teléfono completo.'], self::CONTACT_LABELS);
        $items = $this->items($data['items'] ?? []);
        if (empty($data['rooms']) && ! $items) {
            return back()->withInput()->withErrors(['rooms' => 'Marca al menos un Playroom o agrega un evento o servicio con su valor.']);
        }

        $startsAt = Carbon::parse($data['date'].' '.$data['time']);
        if ($startsAt->isPast()) {
            return back()->withInput()->withErrors(['date' => 'Esa fecha y hora ya pasaron.']);
        }
        $guests = collect($data['rooms'] ?? [])->mapWithKeys(fn ($id) => [(int) $id => max(1, (int) ($data['guests'][$id] ?? 2))])->all();

        $customer = Customer::firstOrCreate(['phone_e164' => Phone::toE164($data['phone'])], ['name' => $this->fullName($data)]);
        // Lo escrito en la cotización actualiza la ficha del cliente; un correo vacío no borra el que ya tiene.
        $this->updateContact($customer, ['name' => $this->fullName($data)] + (filled($data['email'] ?? null) ? ['email' => $data['email']] : []));
        if ($customer->blacklist_status === 'blocked') {
            return back()->withInput()->withErrors(['phone' => 'Ese cliente está bloqueado.']);
        }

        // Si viene de «Modificar», se reutiliza la cotización original (mismo código y mismo link).
        $replaces = ($id = QuoteDraft::find($data['draft_id'] ?? 0)?->data['replaces'] ?? null) ? Quote::find($id) : null;
        if ($replaces && (! $replaces->annulled_at || $replaces->counter_sale_id)) {
            $replaces = null;
        }

        try {
            $quote = $quotes->create($customer, $startsAt, (int) $data['duration'], $guests, (int) $data['hold_hours'], $data['notes'] ?? null, auth()->id(), $data['instructions'] ?? null, $items, filled($data['coupon_code'] ?? null) ? trim($data['coupon_code']) : null, $data['internal_notes'] ?? null, $replaces);
        } catch (RoomNotAvailableException|PricingException $e) {
            return back()->withInput()->withErrors(['rooms' => $e->getMessage()]);
        }

        QuoteDraft::whereKey($data['draft_id'] ?? 0)->delete();

        return redirect()->route('admin.quotes.index')
            ->with('status', 'Cotización '.$quote->code.' creada por $'.number_format($quote->total(), 0, ',', '.').'. Copia el link y mándaselo al cliente.');
    }

    /**
     * Vista previa: cómo verá el cliente la cotización, con precios, descuento y total reales,
     * sin crearla ni retener nada. No revisa disponibilidad (eso lo hace «Crear cotización»).
     */
    public function preview(Request $request, PriceCalculator $prices, PromotionResolver $promotions, CouponValidator $validator): View
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'min:30'],
            'first_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'max:120'],
            'hold_hours' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'instructions' => ['nullable', 'string', 'max:1500'],
            ...self::ITEM_RULES,
            'rooms' => ['nullable', 'array', 'max:30'],
            'rooms.*' => ['integer'],
            'guests' => ['nullable', 'array'],
        ]);
        $startsAt = Carbon::parse($data['date'].' '.$data['time']);
        $minutes = (int) $data['duration'];
        $customer = filled($data['phone'] ?? null) ? Customer::where('phone_e164', Phone::toE164($data['phone']))->first() : null;
        $code = filled($data['coupon_code'] ?? null) ? trim($data['coupon_code']) : null;

        $rows = [];
        $problems = [];
        foreach (Room::with('category')->whereIn('id', $data['rooms'] ?? [])->orderBy('name')->get() as $room) {
            $guests = max(1, (int) ($data['guests'][$room->id] ?? 2));
            try {
                $price = $prices->calculate($room, $startsAt, $startsAt->copy()->addMinutes($minutes), $minutes, $guests);
            } catch (PricingException $e) {
                $problems[] = $room->name.': '.$e->getMessage();

                continue;
            }
            $original = (int) $price['price_original'] + (int) $price['extra_guests_fee'];
            $discount = 0;
            $label = null;
            $offer = $promotions->bestFor($room, $startsAt, $minutes, $customer, $original, $guests, (int) $price['rate_rule']->extra_person_price);
            if ($offer) {
                $discount = (int) $offer['discount'];
                $original = (int) $offer['price_original'];
                $label = $offer['coupon']->label();
            } elseif ($code) {
                $coupon = CouponCode::find(Coupon::where('auto_apply', false), $code);
                if (! $coupon) {
                    $problems[] = 'El cupón «'.$code.'» no existe.';
                    $code = null;
                } else {
                    try {
                        $discount = $validator->validate($coupon, $room, $startsAt, $minutes, $customer, $original);
                        $label = $coupon->label();
                    } catch (InvalidCouponException $e) {
                        $problems[] = $room->name.': '.$e->getMessage();
                    }
                }
            }
            $rows[] = ['room' => $room, 'guests' => $guests, 'original' => $original, 'discount' => $discount, 'label' => $label, 'final' => max(0, $original - $discount), 'extra_fee' => (int) $price['extra_guests_fee']];
        }
        $items = $this->items($data['items'] ?? []);

        return view('admin.quotes.preview', [
            'data' => $data, 'startsAt' => $startsAt, 'minutes' => $minutes, 'rows' => $rows, 'items' => $items, 'problems' => array_values(array_unique($problems)),
            'total' => (int) collect($rows)->sum('final') + (int) collect($items)->sum(fn ($i) => $i['quantity'] * $i['unit_price']),
        ]);
    }

    /** Guarda el formulario tal como está, sin crear reservas ni retener Playrooms. */
    private function saveDraft(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'min:30'],
            'first_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'max:120'],
            'hold_hours' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'internal_notes' => ['nullable', 'string', 'max:1000'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'instructions' => ['nullable', 'string', 'max:1500'],
            ...self::ITEM_RULES,
            'rooms' => ['nullable', 'array', 'max:30'],
            'rooms.*' => ['integer'],
            'guests' => ['nullable', 'array'],
        ]);
        $draft = QuoteDraft::find($request->integer('draft_id')) ?? new QuoteDraft(['created_by' => auth()->id()]);
        $draft->data = $data + array_filter(['replaces' => $draft->data['replaces'] ?? null]);
        $draft->save();

        return redirect()->route('admin.quotes.index', ['draft' => $draft->id])
            ->with('status', 'Borrador guardado. Los Playrooms no quedan retenidos hasta que crees la cotización.');
    }

    public function destroyDraft(QuoteDraft $draft): RedirectResponse
    {
        $draft->delete();

        return redirect()->route('admin.quotes.index')->with('status', 'Borrador eliminado.');
    }

    /** Modificar una cotización sin pagos: se anula (libera los Playrooms) y vuelve como borrador. */
    public function reopen(Quote $quote, QuoteService $quotes): RedirectResponse
    {
        $quote->load('bookings', 'customer');
        $first = $quote->bookings->first();
        $startsAt = $quote->startsAt();
        $minutes = $first ? (int) $first->starts_at->diffInMinutes($first->ends_at) : (int) $quote->event_minutes;
        if (! $startsAt || ! $quotes->annul($quote, auth()->id())) {
            return back()->withErrors(['quote' => 'No se puede modificar: ya tiene un pago o un check-in.']);
        }
        $starts = $startsAt->copy()->setTimezone(config('app.timezone'));
        $draft = QuoteDraft::create(['created_by' => auth()->id(), 'data' => [
            'date' => $starts->format('Y-m-d'), 'time' => $starts->format('H:i'),
            'duration' => $minutes,
            'items' => $quote->items ?? [],
            ...$this->nameParts($quote->customer->name), 'phone' => $quote->customer->phone_e164, 'email' => $quote->customer->email,
            'notes' => $quote->notes, 'internal_notes' => $quote->internal_notes, 'instructions' => $quote->instructions,
            'coupon_code' => ($c = $first?->coupon) && ! $c->auto_apply ? $c->code : null,
            'rooms' => $quote->bookings->pluck('room_id')->all(),
            'guests' => $quote->bookings->pluck('guests_count', 'room_id')->all(),
            'replaces' => $quote->id,
        ]]);

        return redirect()->route('admin.quotes.index', ['draft' => $draft->id])
            ->with('status', 'Cotización '.$quote->code.' abierta para modificar. Al crearla de nuevo mantiene el mismo link.');
    }

    /** Editar las notas de una cotización ya creada; el link no cambia. */
    public function notes(Request $request, Quote $quote): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
            'internal_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $old = $quote->only(['notes', 'internal_notes']);
        $quote->update(['notes' => $data['notes'] ?? null, 'internal_notes' => $data['internal_notes'] ?? null]);
        AuditLog::record(auth()->id(), 'cotizacion.notas', 'Quote', $quote->id, $old, $quote->only(['notes', 'internal_notes']));

        return back()->with('status', 'Notas de '.$quote->code.' actualizadas.');
    }

    /** Corregir los datos del cliente sin rehacer la cotización: el link no cambia. */
    public function contact(Request $request, Quote $quote): RedirectResponse
    {
        $data = $request->validate(self::CONTACT_RULES, ['phone.regex' => 'Escribe el teléfono completo.'], self::CONTACT_LABELS);
        $phone = Phone::toE164($data['phone']);
        $customer = $quote->customer;
        if (Customer::where('phone_e164', $phone)->whereKeyNot($customer->id)->exists()) {
            return back()->withErrors(['quote' => 'Ese teléfono ya es de otro cliente. Anula la cotización y créala con ese número.']);
        }
        $this->updateContact($customer, ['name' => $this->fullName($data), 'phone_e164' => $phone, 'email' => $data['email'] ?? null]);

        return back()->with('status', 'Datos de '.$quote->code.' actualizados.');
    }

    /** Solo las filas con descripción y valor; las vacías se ignoran. */
    private function items(array $rows): array
    {
        return collect($rows)
            ->filter(fn ($r) => filled($r['description'] ?? null) && (int) ($r['unit_price'] ?? 0) > 0)
            ->map(fn ($r) => ['description' => trim($r['description']), 'quantity' => max(1, (int) ($r['quantity'] ?? 1)), 'unit_price' => (int) $r['unit_price']])
            ->values()->all();
    }

    private function fullName(array $data): string
    {
        return trim($data['first_name'].' '.($data['last_name'] ?? ''));
    }

    private function nameParts(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2);

        return ['first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? ''];
    }

    private function updateContact(Customer $customer, array $changes): void
    {
        $customer->fill($changes);
        if (! $customer->isDirty()) {
            return;
        }
        $old = array_intersect_key($customer->getOriginal(), $customer->getDirty());
        $customer->save();
        AuditLog::record(auth()->id(), 'cliente.editar', 'Customer', $customer->id, $old, $customer->only(array_keys($old)));
    }

    public function destroy(Quote $quote, QuoteService $quotes): RedirectResponse
    {
        return $quotes->annul($quote, auth()->id())
            ? back()->with('status', 'Cotización '.$quote->code.' anulada: los Playrooms quedaron libres.')
            : back()->withErrors(['quote' => 'No se puede anular: ya tiene un pago o un check-in. Hazlo reserva por reserva.']);
    }

    /** Quitar de la lista una cotización anulada o vencida sin pagos. Las reservas (canceladas) se conservan. */
    public function forget(Quote $quote): RedirectResponse
    {
        $quote->load('bookings.payments');
        $paid = $quote->bookings->contains(fn (Booking $b) => $b->paidAmount() > 0) || $quote->counter_sale_id;
        if ($paid || ! in_array($quote->state(), ['anulada', 'vencida'], true)) {
            return back()->withErrors(['quote' => 'Solo se pueden eliminar cotizaciones anuladas o vencidas sin pagos. Si está por pagar, primero anúlala.']);
        }
        AuditLog::record(auth()->id(), 'cotizacion.eliminar', 'Quote', $quote->id, ['code' => $quote->code], null);
        $quote->delete();

        return back()->with('status', 'Cotización '.$quote->code.' eliminada de la lista.');
    }
}
