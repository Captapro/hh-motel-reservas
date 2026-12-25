{{-- Miniatura de referencia del producto, si le subieron foto. --}}
@if ($thumb = $product->thumbUrl())
    <img src="{{ $thumb }}" alt="" loading="lazy" style="width:{{ $size ?? 56 }}px; height:{{ $size ?? 56 }}px; object-fit:contain; background:#fff; border-radius:6px; align-self:center; flex:none;">
@endif
