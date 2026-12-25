<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('admin.products.index', ['products' => Product::orderBy('category')->orderBy('display_order')->get()]);
    }

    public function create(): View
    {
        return view('admin.products.form', ['product' => new Product]);
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', ['product' => $product]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Product);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        return $this->save($request, $product);
    }

    private function save(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:50'],
            'price' => ['required', 'integer', 'min:0'],
            'track_inventory' => ['sometimes', 'boolean'],
            'stock' => ['required_if:track_inventory,1', 'nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['required_if:track_inventory,1', 'nullable', 'integer', 'min:0'],
            'display_order' => ['required', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'image', 'max:8192'],
        ]);
        unset($validated['photo']);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['track_inventory'] = $request->boolean('track_inventory');
        $validated['stock'] = $validated['track_inventory'] ? (int) ($validated['stock'] ?? 0) : 0;
        $validated['low_stock_threshold'] = $validated['low_stock_threshold'] ?? 5;

        $old = $product->exists ? $product->toArray() : null;
        $product->fill($validated)->save();
        $this->savePhoto($request, $product);
        AuditLog::record(auth()->id(), $old ? 'producto.editar' : 'producto.crear', 'Product', $product->id, $old, $product->toArray());

        return redirect()->route('admin.products.index')->with('status', 'Producto guardado.');
    }

    /** Guarda la foto reducida (máx. 900 px, JPEG) o la quita si se pidió. */
    private function savePhoto(Request $request, Product $product): void
    {
        if ($request->boolean('remove_photo')) {
            ProductPhoto::where('product_id', $product->id)->delete();
        }
        $file = $request->file('photo');
        if (! $file) {
            return;
        }
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            return;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 900 / max($w, $h));
        $dst = imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
        ob_start();
        imagejpeg($dst, null, 82);
        $jpeg = (string) ob_get_clean();
        ProductPhoto::updateOrCreate(['product_id' => $product->id], ['mime' => 'image/jpeg', 'data' => base64_encode($jpeg)])->touch();
    }

    public function restock(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($product, $validated) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $old = $product->only(['stock']);
            $product->update(['stock' => max(0, $product->stock + $validated['delta'])]);

            AuditLog::record(
                auth()->id(),
                'producto.stock_ajustar',
                'Product',
                $product->id,
                $old + ['reason' => null],
                $product->only(['stock']) + ['reason' => $validated['reason'] ?? null, 'delta' => $validated['delta']]
            );

            return redirect()->route('admin.products.index')->with('status', "Stock de {$product->name} actualizado a {$product->stock}.");
        }, 3);
    }
}
