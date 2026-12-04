<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    /**
     * Roles que quien está logueado puede asignar. El Master (soporte) puede
     * todos; el administrador solo crea cuentas de Anfitrión (las mucamas no
     * tienen cuenta: van en Personal con su PIN).
     */
    private function assignableRoles(): array
    {
        return auth()->user()?->isSoporte() ? ['administrador', 'recepcion', 'marketing', 'contador', 'soporte'] : ['recepcion', 'contador'];
    }

    /** El administrador solo gestiona cuentas de Anfitrión (y su propia cuenta, sin cambiarle el rol). */
    private function guardManage(User $user): void
    {
        $me = auth()->user();
        abort_unless($me?->isSoporte() || in_array($user->role, ['recepcion', 'contador'], true) || $user->id === $me?->id, 403, 'Solo el Master puede gestionar esta cuenta.');
    }

    /** Las cuentas de soporte solo las administra otro soporte; para un administrador no existen. */
    private function guardSoporte(User $user): void
    {
        abort_if($user->role === 'soporte' && ! auth()->user()?->isSoporte(), 404);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in($this->assignableRoles())],
        ]);

        // Sin símbolos: en WhatsApp un "*" o un "_" puede cambiar lo que se ve.
        $password = Str::password(12, symbols: false);

        $user = User::create([
            ...$validated,
            'can_use_analyst' => $request->boolean('can_use_analyst'),
            'can_use_help' => $request->boolean('can_use_help'),
            'is_active' => true,
            'password' => $password,
        ]);

        AuditLog::record(auth()->id(), 'cuenta.crear', 'User', $user->id, null, $user->only(['name', 'email', 'role']));

        return redirect()->route('admin.staff.index')
            ->with('status', "Cuenta creada para {$user->email}. Copia el mensaje de acceso y envíaselo.")
            ->with('access', $this->accessMessage($user, $password));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardSoporte($user);
        $this->guardManage($user);
        // Sobre su propia cuenta, un administrador no puede cambiarse el rol.
        $roles = ($user->id === auth()->id() && ! auth()->user()->isSoporte()) ? [$user->role] : $this->assignableRoles();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in($roles)],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['can_use_analyst'] = $request->boolean('can_use_analyst');
        $validated['can_use_help'] = $request->boolean('can_use_help');

        $old = $user->only(['name', 'email', 'role', 'is_active', 'can_use_analyst', 'can_use_help']);
        $newPassword = $validated['password'] ?? null;
        unset($validated['password']);
        $user->update($validated);
        if ($newPassword) {
            $user->update(['password' => $newPassword]);
        }
        if ($request->boolean('clear_ronda_pin') && $user->ronda_pin) {
            $user->forceFill(['ronda_pin' => null])->save();
            AuditLog::record(auth()->id(), 'ronda.pin_borrado', 'User', $user->id, null, null);
        }

        AuditLog::record(auth()->id(), 'cuenta.editar', 'User', $user->id, $old, $user->only(['name', 'email', 'role', 'is_active', 'can_use_analyst', 'can_use_help']));

        $back = redirect()->route('admin.staff.index')->with('status', 'Cuenta actualizada.'.($newPassword ? ' Copia el mensaje con la nueva contraseña y envíaselo.' : ''));

        return $newPassword ? $back->with('access', $this->accessMessage($user, $newPassword)) : $back;
    }

    /** El mensaje listo para pegar en WhatsApp. La clave solo se ve esta vez: después queda cifrada. */
    private function accessMessage(User $user, string $password): string
    {
        return implode("\n", [
            'Hola '.Str::before(trim($user->name).' ', ' ').', esta es tu cuenta del sistema de HH Motel.',
            '',
            'Entra aquí: '.route('login'),
            'Correo: '.$user->email,
            'Contraseña temporal: '.$password,
            '',
            'Qué hacer:',
            '1. Entra con tu correo y la contraseña temporal.',
            '2. Cámbiala apenas entres: '.route('account.password'),
            '3. No compartas tu clave: lo que se registra queda a tu nombre.',
        ]);
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->guardSoporte($user);
        $this->guardManage($user);
        if ($user->id === auth()->id()) {
            return back()->withErrors(['account' => 'No puedes eliminar tu propia cuenta mientras estás dentro. Entra con otro administrador para hacerlo.']);
        }
        // Pagos, reservas y registros de auditoría que esta cuenta hizo se
        // conservan; solo pierden el nombre de quién los registró.
        $old = $user->only(['id', 'name', 'email', 'role', 'is_active']);
        $user->delete();
        AuditLog::record(auth()->id(), 'cuenta.eliminar', 'User', $old['id'], $old, null);

        return redirect()->route('admin.staff.index')->with('status', 'Cuenta de '.$old['name'].' eliminada.');
    }
}
