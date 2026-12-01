<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TvScreenPhoto;
use App\Models\TvScreenSetting;
use App\Support\TvScreenPhotoFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Presentación del TV: imágenes y videos que pasan en loop, en el orden y con
 * la duración que se elija aquí. Solo administración.
 */
class TvScreenSettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.tv-screen.edit', [
            'setting' => TvScreenSetting::current(),
            'items' => TvScreenPhoto::listed()->get(),
        ]);
    }

    /** Guarda el orden y la duración de cada imagen o video, y la duración por defecto. */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'combo_seconds' => ['required', 'integer', 'min:2', 'max:600'],
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.seconds' => ['nullable', 'integer', 'min:2', 'max:600'],
        ], [
            'combo_seconds.min' => 'Cada imagen tiene que durar al menos 2 segundos.',
            'items.*.seconds.min' => 'Cada imagen o video tiene que durar al menos 2 segundos.',
            'items.*.seconds.max' => 'Una imagen o video puede durar hasta 600 segundos (10 minutos).',
        ]);

        $setting = TvScreenSetting::current();
        $old = ['seconds' => $setting->combo_seconds, 'items' => TvScreenPhoto::listed()->get(['id', 'position', 'seconds'])->toArray()];
        $setting->update(['combo_seconds' => $validated['combo_seconds']]);

        $known = TvScreenPhoto::listed()->get()->keyBy('id');
        foreach (array_values($validated['items'] ?? []) as $i => $row) {
            $item = $known->get((int) $row['id']);
            if (! $item) {
                continue;
            }
            // En una imagen, vacío = la duración por defecto; en un video, hasta que termine.
            $item->forceFill(['position' => $i + 1, 'seconds' => $row['seconds'] ?? null])->save();
        }

        AuditLog::record(auth()->id(), 'pantalla_tv.programacion', 'TvScreenSetting', $setting->id, $old, [
            'seconds' => $setting->combo_seconds,
            'items' => TvScreenPhoto::listed()->get(['id', 'position', 'seconds'])->toArray(),
        ]);

        return redirect()->route('admin.tv_screen.edit')->with('status', 'Presentación guardada. El TV la toma al terminar la vuelta (máximo 2 minutos).');
    }

    /** Sube imágenes (se reducen) y videos (tal cual, hasta 12 MB). */
    public function storePhotos(Request $request): RedirectResponse
    {
        $room = TvScreenPhoto::MAX_ITEMS - TvScreenPhoto::count();
        if ($room <= 0) {
            return back()->withErrors(['photos' => 'Ya hay '.TvScreenPhoto::MAX_ITEMS.' archivos. Quita alguno antes de subir otro.']);
        }
        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.$room],
            'photos.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime', 'max:'.TvScreenPhoto::MAX_VIDEO_KB],
        ], [
            'photos.required' => 'Elige al menos una imagen o video.',
            'photos.max' => 'Puedes subir '.$room.' archivo(s) más (máximo '.TvScreenPhoto::MAX_ITEMS.' en total).',
            'photos.*.mimetypes' => 'Uno de los archivos no es una imagen (JPG, PNG) ni un video (MP4).',
            'photos.*.max' => 'Uno de los archivos pesa más de 12 MB. Acorta o comprime el video.',
        ]);

        $videos = TvScreenPhoto::where('mime', 'like', 'video/%')->count();
        $position = (int) TvScreenPhoto::max('position');
        $added = 0;
        $skipped = [];
        foreach ($request->file('photos') as $file) {
            $contents = (string) file_get_contents($file->getRealPath());
            if (str_starts_with((string) $file->getMimeType(), 'video/')) {
                if ($videos >= TvScreenPhoto::MAX_VIDEOS) {
                    $skipped[] = $file->getClientOriginalName().' (máximo '.TvScreenPhoto::MAX_VIDEOS.' videos)';

                    continue;
                }
                $prepared = [$contents, $file->getMimeType()];
                $videos++;
            } else {
                $prepared = TvScreenPhotoFile::prepare($contents);
                if (! $prepared) {
                    $skipped[] = $file->getClientOriginalName().' (no se pudo leer; guárdala como JPG)';

                    continue;
                }
            }
            $item = TvScreenPhoto::create([
                'mime' => $prepared[1],
                'data' => base64_encode($prepared[0]),
                'position' => ++$position,
                'user_id' => auth()->id(),
            ]);
            AuditLog::record(auth()->id(), 'pantalla_tv.foto_subida', 'TvScreenPhoto', $item->id, [], ['position' => $item->position, 'mime' => $item->mime]);
            $added++;
        }

        $message = $added === 1 ? '1 archivo agregado al final.' : $added.' archivos agregados al final.';
        if ($skipped) {
            $message .= ' No se subió: '.implode('; ', $skipped).'.';
        }

        return redirect()->route('admin.tv_screen.edit')->with('status', $message.' El TV lo toma al terminar la vuelta (máximo 2 minutos).');
    }

    public function destroyPhoto(TvScreenPhoto $photo): RedirectResponse
    {
        AuditLog::record(auth()->id(), 'pantalla_tv.foto_quitada', 'TvScreenPhoto', $photo->id, ['position' => $photo->position, 'mime' => $photo->mime], []);
        $photo->delete();

        return redirect()->route('admin.tv_screen.edit')->with('status', 'Quitado de la presentación. El TV deja de mostrarlo al terminar la vuelta (máximo 2 minutos).');
    }
}
