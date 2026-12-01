<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TvScreenPhoto;
use App\Models\TvScreenSetting;
use App\Services\Tv\TvScreenSlides;
use App\Support\TvScreenPhotoFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Programación de la pantalla del TV: qué diapositivas salen, en qué orden, cuánto duran y mensajes propios. */
class TvScreenSettingController extends Controller
{
    public function edit(TvScreenSlides $slides): View
    {
        $setting = TvScreenSetting::current();

        return view('admin.tv-screen.edit', [
            'setting' => $setting,
            'playlist' => $slides->playlist($setting),
            'photos' => TvScreenPhoto::listed()->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'combo_cta' => ['nullable', 'string', 'max:120'],
            'combo_seconds' => ['required', 'integer', 'min:4', 'max:120'],
            'qr_seconds' => ['required', 'integer', 'min:4', 'max:120'],
            'messages' => ['nullable', 'array', 'max:'.TvScreenSetting::MAX_MESSAGES],
            'messages.*.title' => ['nullable', 'string', 'max:60'],
            'messages.*.text' => ['nullable', 'string', 'max:200'],
            'playlist' => ['nullable', 'array'],
            'playlist.*.key' => ['required', 'string', 'max:40'],
            'playlist.*.on' => ['nullable', 'boolean'],
        ], [
            'combo_seconds.min' => 'Cada combo tiene que durar al menos 4 segundos.',
            'qr_seconds.min' => 'Cada QR tiene que durar al menos 4 segundos.',
        ]);

        $setting = TvScreenSetting::current();
        $old = $setting->toArray();
        $setting->update([
            'show_combo_contents' => $request->boolean('show_combo_contents'),
            'use_room_photos' => $request->boolean('use_room_photos'),
            'combo_cta' => trim((string) ($validated['combo_cta'] ?? '')),
            'combo_seconds' => $validated['combo_seconds'],
            'qr_seconds' => $validated['qr_seconds'],
            // Se guardan las 5 filas en su lugar (aunque estén vacías) para que
            // 'message:{n}' de la lista siga apuntando al mismo mensaje.
            'messages' => collect(range(0, TvScreenSetting::MAX_MESSAGES - 1))
                ->map(fn ($i) => ['title' => trim((string) ($validated['messages'][$i]['title'] ?? '')), 'text' => trim((string) ($validated['messages'][$i]['text'] ?? ''))])
                ->all(),
            // Orden y encendido de cada diapositiva, tal como viene la lista.
            'playlist' => collect($validated['playlist'] ?? [])
                ->map(fn ($row) => ['key' => $row['key'], 'on' => ! empty($row['on'])])
                ->unique('key')
                ->values()
                ->all(),
        ]);
        AuditLog::record(auth()->id(), 'pantalla_tv.programacion', 'TvScreenSetting', $setting->id, $old, $setting->fresh()->toArray());

        return redirect()->route('admin.tv_screen.edit')->with('status', 'Pantalla guardada. El TV la toma en su próxima recarga (máximo 2 minutos).');
    }

    /** Sube una o varias fotos de fondo (se reducen y se guardan en la base de datos). */
    public function storePhotos(Request $request): RedirectResponse
    {
        $room = TvScreenPhoto::MAX_PHOTOS - TvScreenPhoto::count();
        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.max(1, $room)],
            'photos.*' => ['file', 'image', 'max:12288'],
        ], [
            'photos.required' => 'Elige al menos una foto.',
            'photos.max' => $room > 0
                ? 'Puedes subir '.$room.' foto(s) más (máximo '.TvScreenPhoto::MAX_PHOTOS.' en total).'
                : 'Ya hay '.TvScreenPhoto::MAX_PHOTOS.' fotos. Quita alguna antes de subir otra.',
            'photos.*.image' => 'Uno de los archivos no es una imagen (usa JPG o PNG).',
            'photos.*.max' => 'Una de las fotos pesa más de 12 MB.',
        ]);
        if ($room <= 0) {
            return back()->withErrors(['photos' => 'Ya hay '.TvScreenPhoto::MAX_PHOTOS.' fotos. Quita alguna antes de subir otra.']);
        }

        $position = (int) TvScreenPhoto::max('position');
        $added = 0;
        $failed = 0;
        foreach ($request->file('photos') as $file) {
            $prepared = TvScreenPhotoFile::prepare((string) file_get_contents($file->getRealPath()));
            if (! $prepared) {
                $failed++;

                continue;
            }
            $photo = TvScreenPhoto::create([
                'mime' => $prepared[1],
                'data' => base64_encode($prepared[0]),
                'position' => ++$position,
                'user_id' => auth()->id(),
            ]);
            AuditLog::record(auth()->id(), 'pantalla_tv.foto_subida', 'TvScreenPhoto', $photo->id, [], ['position' => $photo->position]);
            $added++;
        }

        $message = $added === 1 ? 'Foto agregada.' : $added.' fotos agregadas.';
        if ($failed > 0) {
            $message .= ' '.$failed.' no se pudo(eron) leer; prueba guardándola(s) como JPG.';
        }

        return redirect()->route('admin.tv_screen.edit')->with('status', $message.' El TV las toma al terminar la vuelta (máximo 2 minutos).');
    }

    public function destroyPhoto(TvScreenPhoto $photo): RedirectResponse
    {
        AuditLog::record(auth()->id(), 'pantalla_tv.foto_quitada', 'TvScreenPhoto', $photo->id, ['position' => $photo->position], []);
        $photo->delete();

        return redirect()->route('admin.tv_screen.edit')->with('status', 'Foto quitada. El TV deja de mostrarla al terminar la vuelta (máximo 2 minutos).');
    }
}
