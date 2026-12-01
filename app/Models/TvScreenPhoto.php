<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Foto propia de fondo de la pantalla del TV (JPEG reducido, en base64). */
#[Fillable(['mime', 'data', 'position', 'user_id'])]
class TvScreenPhoto extends Model
{
    public const MAX_PHOTOS = 30;

    /** Lista sin cargar las imágenes, en el orden en que se muestran. */
    public static function listed(): Builder
    {
        return static::query()->select(['id', 'position', 'created_at', 'updated_at'])->orderBy('position')->orderBy('id');
    }

    /** Dirección pública; el ?v= permite guardarla en caché sin miedo. */
    public function url(): string
    {
        return route('tv.photo', ['photo' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }
}
