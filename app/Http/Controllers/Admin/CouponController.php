<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\RoomCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons.index', ['coupons' => Coupon::where('auto_apply', false)->whereNull('customer_id')->orderBy('code')->get()]);
    }

    public function create(): View
    {
        return view('admin.coupons.form', ['coupon' => new Coupon, 'categories' => $this->categories()]);
    }

    public function edit(Coupon $coupon): View
    {
        abort_if($coupon->auto_apply, 404);

        return view('admin.coupons.form', ['coupon' => $coupon->load('roomCategories:id'), 'categories' => $this->categories()]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Coupon);
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        return $this->save($request, $coupon);
    }

    private function save(Request $request, Coupon $coupon): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coupons', 'code')->ignore($coupon->id)],
            'internal_name' => ['required', 'string', 'max:100'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'discount_type' => ['required', 'in:percentage,fixed'],
            'discount_value' => ['required', 'integer', 'min:0'],
            'min_amount' => ['nullable', 'integer', 'min:0'],
            'max_discount_amount' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'allowed_weekdays' => ['nullable', 'array'],
            'allowed_weekdays.*' => ['integer', 'min:0', 'max:6'],
            'allowed_time_start' => ['nullable'],
            'allowed_time_end' => ['nullable'],
            'min_lead_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:room_categories,id'],
            'max_uses_total' => ['nullable', 'integer', 'min:0'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:0'],
            'is_stackable' => ['sometimes', 'boolean'],
            'requires_verification' => ['sometimes', 'boolean'],
            'verification_note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $validated['code'] = mb_strtoupper(trim($validated['code']));
        $validated['is_stackable'] = $request->boolean('is_stackable');
        $validated['requires_verification'] = $request->boolean('requires_verification');
        $validated['is_active'] = $request->boolean('is_active');
        $validated['is_public'] = ! $request->boolean('internal_only');
        $validated['allowed_weekdays'] = $request->filled('allowed_weekdays') ? $validated['allowed_weekdays'] : null;

        $categoryIds = $validated['category_ids'] ?? [];
        unset($validated['category_ids']);
        $validated['allowed_time_start'] = $validated['allowed_time_start'] ?? null ?: null;
        $validated['allowed_time_end'] = $validated['allowed_time_end'] ?? null ?: null;

        $old = $coupon->exists ? $coupon->load('roomCategories:id')->toArray() : null;
        $coupon->fill($validated)->save();
        $coupon->roomCategories()->sync($categoryIds);
        $coupon->load('roomCategories:id');
        AuditLog::record(auth()->id(), $old ? 'cupon.editar' : 'cupon.crear', 'Coupon', $coupon->id, $old, $coupon->toArray());

        return redirect()->route('admin.coupons.index')->with('status', 'Cupón guardado.');
    }

    private function categories()
    {
        return RoomCategory::where('is_active', true)->orderBy('display_order')->get(['id', 'name']);
    }

    /** Un cupón ya usado no se borra (queda en el historial de esas reservas): se desactiva. */
    public function destroy(Coupon $coupon): RedirectResponse
    {
        abort_if($coupon->auto_apply, 404);
        $uses = $coupon->redemptions()->count();
        if ($uses > 0) {
            return back()->withErrors(['coupon' => "{$coupon->code} ya se usó en {$uses} reserva(s), así que no se puede borrar del historial. Déjalo Inactivo y deja de aparecer en todos lados."]);
        }
        AuditLog::record(auth()->id(), 'cupon.eliminar', 'Coupon', $coupon->id, $coupon->toArray(), null);
        $coupon->delete();

        return redirect()->route('admin.coupons.index')->with('status', "Cupón {$coupon->code} eliminado.");
    }
}
