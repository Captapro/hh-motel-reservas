@extends('admin.layout')
@section('title', 'Pantalla TV')
@section('content')
    <style>
        .hint { color:#6b7280; font-size:12px; margin-top:4px; line-height:1.4; }
        .tv-link { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .tv-link code { background:#f3f4f6; border:1px solid #d1d5db; color:#111827; border-radius:6px; padding:6px 10px; font-size:15px; font-weight:600; user-select:all; word-break:break-all; }
        .tv-list { list-style:none; padding:0; margin:10px 0 0; counter-reset:tv; }
        .tv-row { display:flex; align-items:center; gap:12px; padding:8px 10px; border:1px solid #e5e7eb; border-radius:8px; margin-bottom:8px; background:#fff; counter-increment:tv; flex-wrap:wrap; }
        .tv-row::before { content:counter(tv); color:#ff7918; font-weight:800; width:22px; text-align:right; }
        .tv-thumb { width:160px; aspect-ratio:16/9; background:#000; border-radius:6px; overflow:hidden; flex:none; }
        .tv-thumb img, .tv-thumb video { width:100%; height:100%; object-fit:contain; display:block; }
        .tv-kind { font-size:13px; font-weight:600; color:#374151; min-width:60px; }
        .tv-secs { display:flex; align-items:center; gap:6px; font-size:13px; color:#374151; flex:1; min-width:220px; }
        .tv-secs input { width:90px; margin:0; }
        .tv-btns { display:flex; gap:6px; }
        .tv-move, .tv-del { width:auto; margin:0; padding:6px 10px; border-radius:6px; cursor:pointer; font-size:13px; }
        .tv-move { background:#f3f4f6; border:1px solid #d1d5db; color:#374151; }
        .tv-del { background:#fff; border:1px solid #fca5a5; color:#b91c1c; }
        .tv-upload { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
        .tv-upload input[type=file] { width:auto; margin:0; flex:1; min-width:220px; }
        .tv-upload .btn { margin:0; }
        .tv-default { display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:14px; }
        .tv-default input { width:90px; margin:0; }
    </style>

    <h1>Pantalla TV</h1>
    <p class="sub">Presentación que pasa en loop en el TV de recepción: solo tus imágenes y videos, en el orden y con la duración que elijas. Los cambios llegan al TV al terminar la vuelta en curso (máximo 2 minutos).</p>

    <div class="card">
        <div class="tv-link">
            <span>Dirección para abrir en el TV:</span>
            <code>{{ route('tv.show') }}</code>
            <a class="btn" href="{{ route('tv.show') }}" target="_blank" rel="noopener">Ver pantalla ↗</a>
        </div>
        <div class="hint">En el TV, abre esa dirección en el navegador y toca la pantalla una vez para dejarla completa.</div>
    </div>

    <div class="card">
        <h2 style="font-size:15px; margin:0 0 6px;">Agregar imágenes o videos</h2>
        <form method="POST" action="{{ route('admin.tv_screen.photos.store') }}" enctype="multipart/form-data" class="tv-upload" id="tv-upload">
            @csrf
            <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" multiple required>
            <button class="btn" type="submit">Subir</button>
        </form>
        <div class="hint">
            Imágenes JPG o PNG (se achican solas; mejor horizontales, 16:9 como el TV). Videos MP4 de hasta 12 MB cada uno, máximo {{ \App\Models\TvScreenPhoto::MAX_VIDEOS }}; se ven sin sonido.
            Hasta {{ \App\Models\TvScreenPhoto::MAX_ITEMS }} archivos en total. Lo nuevo queda al final de la lista.
        </div>
    </div>

    <form method="POST" action="{{ route('admin.tv_screen.update') }}" id="tv-main">
        @csrf
        @method('PUT')

        <div class="card">
            <h2 style="font-size:15px; margin:0 0 6px;">Presentación</h2>
            <p class="hint" style="margin:0;">Se muestra de arriba a abajo y vuelve a empezar. Ordénala con las flechas y elige cuántos segundos dura cada una. Toca «Guardar» para aplicar.</p>

            @if ($items->isEmpty())
                <p class="hint" style="margin:14px 0 4px;">Todavía no hay nada: el TV muestra solo el logo de HH.</p>
            @else
                <ol class="tv-list" id="tv-list">
                    @foreach ($items as $i => $item)
                        <li class="tv-row">
                            <input type="hidden" name="items[{{ $i }}][id]" value="{{ $item->id }}" data-field="id">
                            <div class="tv-thumb">
                                @if ($item->isVideo())
                                    <video src="{{ $item->url() }}#t=0.5" muted preload="metadata"></video>
                                @else
                                    <img src="{{ $item->url() }}" alt="" loading="lazy">
                                @endif
                            </div>
                            <span class="tv-kind">{{ $item->isVideo() ? 'Video' : 'Imagen' }}</span>
                            <label class="tv-secs">
                                Dura
                                <input type="number" min="2" max="600" name="items[{{ $i }}][seconds]" data-field="seconds" value="{{ old('items.'.$i.'.seconds', $item->seconds) }}"
                                       placeholder="{{ $item->isVideo() ? 'completo' : $setting->combo_seconds }}">
                                segundos
                                <span class="hint" style="margin:0;">{{ $item->isVideo() ? '(vacío = hasta que termine)' : '(vacío = '.$setting->combo_seconds.' s)' }}</span>
                            </label>
                            <div class="tv-btns">
                                <button type="button" class="tv-move" data-dir="-1" aria-label="Subir">▲</button>
                                <button type="button" class="tv-move" data-dir="1" aria-label="Bajar">▼</button>
                                <button type="submit" class="tv-del" form="tv-del-{{ $item->id }}">Quitar</button>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        <div class="card">
            <div class="tv-default">
                <label for="combo_seconds" style="margin:0;">Duración de cada imagen si no le pones otra:</label>
                <input type="number" id="combo_seconds" name="combo_seconds" min="2" max="600" value="{{ old('combo_seconds', $setting->combo_seconds) }}" required>
                <span>segundos</span>
            </div>
        </div>

        <div class="actions" style="margin-top:16px;">
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>

    @foreach ($items as $item)
        <form method="POST" action="{{ route('admin.tv_screen.photos.destroy', $item) }}" id="tv-del-{{ $item->id }}" onsubmit="return confirm('¿Quitar {{ $item->isVideo() ? 'este video' : 'esta imagen' }} de la presentación?');">
            @csrf
            @method('DELETE')
        </form>
    @endforeach

    <script>
        // Las fotos del celular pesan mucho: se achican en el navegador antes de subir
        // (el servidor igual las vuelve a reducir). Los videos se suben tal cual.
        (function () {
            const form = document.getElementById('tv-upload');
            const input = form.querySelector('input[type=file]');
            const MAX = 1920;
            let ready = false;
            function shrink(file) {
                return new Promise((resolve) => {
                    if (!file.type.startsWith('image/') || file.type === 'image/gif') return resolve(file);
                    const url = URL.createObjectURL(file);
                    const img = new Image();
                    img.onload = () => {
                        const scale = Math.min(1, MAX / Math.max(img.naturalWidth, img.naturalHeight));
                        const c = document.createElement('canvas');
                        c.width = Math.round(img.naturalWidth * scale);
                        c.height = Math.round(img.naturalHeight * scale);
                        const ctx = c.getContext('2d');
                        ctx.fillStyle = '#000'; ctx.fillRect(0, 0, c.width, c.height);
                        ctx.drawImage(img, 0, 0, c.width, c.height);
                        URL.revokeObjectURL(url);
                        c.toBlob((b) => resolve(b ? new File([b], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file), 'image/jpeg', 0.88);
                    };
                    img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
                    img.src = url;
                });
            }
            form.addEventListener('submit', async (e) => {
                if (ready || !input.files.length) return;
                const big = Array.from(input.files).find((f) => f.type.startsWith('video/') && f.size > 12 * 1024 * 1024);
                if (big) { e.preventDefault(); alert('El video «' + big.name + '» pesa más de 12 MB. Acórtalo o comprímelo antes de subirlo.'); return; }
                if (typeof DataTransfer === 'undefined') return;
                e.preventDefault();
                const btn = form.querySelector('button');
                btn.disabled = true; btn.textContent = 'Preparando…';
                try {
                    const dt = new DataTransfer();
                    for (const f of input.files) dt.items.add(await shrink(f));
                    input.files = dt.files;
                } catch (err) { /* se suben tal cual */ }
                btn.textContent = 'Subiendo…';
                ready = true;
                form.submit();
            });
        })();

        (function () {
            const list = document.getElementById('tv-list');
            if (!list) return;
            // Al mover, se renumeran los name para que el orden llegue tal cual al guardar.
            function renumber() {
                Array.from(list.children).forEach((li, i) => {
                    li.querySelectorAll('[data-field]').forEach((el) => { el.name = 'items[' + i + '][' + el.dataset.field + ']'; });
                });
            }
            list.addEventListener('click', (e) => {
                const btn = e.target.closest('.tv-move');
                if (!btn) return;
                const li = btn.closest('li');
                if (btn.dataset.dir === '-1' && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
                if (btn.dataset.dir === '1' && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
                renumber();
            });
        })();
    </script>
@endsection
