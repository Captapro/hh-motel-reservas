<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductPhoto;
use Illuminate\Http\Response;

class ProductPhotoController extends Controller
{
    public function show(Product $product): Response
    {
        $photo = ProductPhoto::where('product_id', $product->id)->firstOrFail();

        return response(base64_decode($photo->data), 200, [
            'Content-Type' => $photo->mime,
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
