<?php

namespace App\Http\Controllers;

use App\Models\TvScreenPhoto;
use App\Models\TvScreenSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Pantalla para el TV de recepción: una presentación solo con las imágenes y
 * videos subidos en Administración → Pantalla TV, en su orden y con su
 * duración. Pública y de solo lectura. Toma los cambios sola, sin recargar.
 */
class TvScreenController extends Controller
{
    public function show(): View
    {
        return view('tv.show', [
            'setting' => TvScreenSetting::current(),
            'items' => TvScreenPhoto::listed()->get(),
        ]);
    }

    /** Imagen o video (público: lo abre el TV sin sesión). Acepta pedidos por partes para los videos. */
    public function photo(Request $request, TvScreenPhoto $photo): Response
    {
        $body = base64_decode($photo->data);
        $size = strlen($body);
        $headers = [
            'Content-Type' => $photo->mime,
            'Cache-Control' => 'public, max-age=2592000, immutable',
            'Accept-Ranges' => 'bytes',
        ];

        if (preg_match('/bytes=(\d*)-(\d*)/', (string) $request->header('Range'), $m) && $size > 0) {
            $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            $end = ($m[1] !== '' && $m[2] !== '') ? min((int) $m[2], $size - 1) : $size - 1;
            if ($start > $end || $start >= $size) {
                return response('', 416, ['Content-Range' => 'bytes */'.$size]);
            }

            return response(substr($body, $start, $end - $start + 1), 206, $headers + [
                'Content-Range' => "bytes {$start}-{$end}/{$size}",
                'Content-Length' => (string) ($end - $start + 1),
            ]);
        }

        return response($body, 200, $headers + ['Content-Length' => (string) $size]);
    }
}
