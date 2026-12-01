<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Imagen o video de la presentación del TV (base64 en la base de datos, porque
 * el disco del servidor se borra en cada publicación).
 */
#[Fillable(['mime', 'data', 'position', 'seconds', 'user_id'])]
class TvScreenPhoto extends Model
{
    public const MAX_ITEMS = 30;

    public const MAX_VIDEOS = 5;

    /** Peso máximo de un video, en KB (el servidor acepta hasta 12 MB por archivo). */
    public const MAX_VIDEO_KB = 12288;

    protected function casts(): array
    {
        return ['seconds' => 'integer', 'position' => 'integer'];
    }

    /** Lista sin cargar los archivos, en el orden en que se muestran. */
    public static function listed(): Builder
    {
        return static::query()->select(['id', 'mime', 'position', 'seconds', 'created_at', 'updated_at'])->orderBy('position')->orderBy('id');
    }

    public function isVideo(): bool
    {
        return str_starts_with((string) $this->mime, 'video/');
    }

    /** Dirección pública; el ?v= permite guardarla en caché sin miedo. */
    public function url(): string
    {
        return route('tv.photo', ['photo' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }
}
