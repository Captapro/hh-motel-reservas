<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Foto de un producto del catálogo (base64 en la base: el disco se borra al publicar). */
#[Fillable(['product_id', 'mime', 'data'])]
class ProductPhoto extends Model {}
