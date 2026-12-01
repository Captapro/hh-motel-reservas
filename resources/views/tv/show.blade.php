<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>HH — Pantalla</title>
    <style>
        :root { --accent:#ff7918; --accent-soft:#ffb078; --ink:#f4f4f2; --muted:#a7a9ae; --bg:#0e0f11; }
        * { box-sizing:border-box; }
        html, body { margin:0; height:100%; background:var(--bg); color:var(--ink); font-family:-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; overflow:hidden; cursor:none; }
        .slide { position:fixed; inset:0; display:flex; align-items:center; justify-content:center; padding:5vh 6vw; opacity:0; transition:opacity 1.2s ease; }
        .slide.on { opacity:1; }
        .bg { position:absolute; inset:0; background-size:cover; background-position:center; filter:brightness(.28) saturate(1.1); transform:scale(1.04); transition:transform 14s linear; }
        .slide.on .bg { transform:scale(1.12); }
        .content { position:relative; width:100%; display:flex; align-items:center; gap:6vw; }
        .logo { position:fixed; top:4vh; left:5vw; height:7vh; z-index:5; opacity:.95; }
        .tag { display:inline-block; font-size:1.7vw; font-weight:800; letter-spacing:.12em; text-transform:uppercase; color:var(--accent-soft); border:2px solid var(--accent); border-radius:999px; padding:.5vh 1.4vw; margin-bottom:3vh; }
        h1 { font-size:6.4vw; line-height:1; letter-spacing:-.03em; margin:0 0 2.5vh; }
        .desc { font-size:2.2vw; color:var(--muted); margin:0 0 3vh; max-width:55vw; }
        ul { list-style:none; padding:0; margin:0 0 4vh; font-size:2.4vw; }
        li { padding:.6vh 0; }
        li::before { content:"✓"; color:var(--accent); font-weight:900; margin-right:1.2vw; }
        .price { font-size:7vw; font-weight:900; color:var(--accent); letter-spacing:-.02em; }
        .cta { font-size:2.2vw; color:var(--ink); margin-top:2vh; }
        .cta strong { color:var(--accent-soft); }
        .text { flex:1; }
        .qr { flex:none; background:#fff; border-radius:2vw; padding:1.2vw; box-shadow:0 2vh 6vh rgba(0,0,0,.5); }
        .qr img { display:block; width:30vh; height:30vh; image-rendering:pixelated; }
        .qr-big img { width:44vh; height:44vh; }
        .dots { position:fixed; bottom:4vh; left:0; right:0; display:flex; justify-content:center; gap:1vw; z-index:5; }
        .dots i { width:1vw; height:1vw; max-width:14px; max-height:14px; border-radius:50%; background:#3a3c40; }
        .dots i.on { background:var(--accent); }
        .hint { position:fixed; bottom:2vh; right:2vw; font-size:13px; color:#55585e; z-index:5; }
    </style>
</head>
<body>
    <img class="logo" src="{{ asset('images/hh-logo-wide.png') }}?v=2" alt="HH">

    <main id="deck">
    @php $photo = fn ($i) => $photos->isNotEmpty() ? $photos[$i % $photos->count()] : null; $n = 0; @endphp

    @forelse ($slides as $slide)
        @if ($slide['type'] === 'combo')
            <section class="slide" data-seconds="{{ $setting->combo_seconds }}">
                @if ($photo($n)) <div class="bg" style="background-image:url('{{ $photo($n++) }}')"></div> @endif
                <div class="content">
                    <div class="text">
                        <span class="tag">Combo</span>
                        <h1>{{ $slide['name'] }}</h1>
                        @if ($slide['description'])<p class="desc">{{ $slide['description'] }}</p>@endif
                        @if ($slide['items']->isNotEmpty())
                            <ul>
                                @foreach ($slide['items'] as $item)<li>{{ $item }}</li>@endforeach
                            </ul>
                        @endif
                        <div class="price">${{ number_format($slide['price'], 0, ',', '.') }}</div>
                        @if ($setting->combo_cta)<div class="cta">{{ $setting->combo_cta }}</div>@endif
                    </div>
                </div>
            </section>
        @elseif ($slide['type'] === 'message')
            <section class="slide" data-seconds="{{ $setting->combo_seconds }}">
                @if ($photo($n)) <div class="bg" style="background-image:url('{{ $photo($n++) }}')"></div> @endif
                <div class="content">
                    <div class="text">
                        <span class="tag">HH</span>
                        <h1>{{ $slide['title'] }}</h1>
                        @if ($slide['text'])<p class="desc">{{ $slide['text'] }}</p>@endif
                    </div>
                </div>
            </section>
        @else
            @include('tv._qr', ['kind' => $slide['type']])
        @endif
    @empty
        <section class="slide" data-seconds="60">
            <div class="content" style="justify-content:center;"><img src="{{ asset('images/hh-logo-wide.png') }}?v=2" alt="HH" style="height:30vh;"></div>
        </section>
    @endforelse
    </main>

    <div class="dots" id="dots"></div>
    <div class="hint" id="hint">Toca la pantalla para verla completa</div>

    <script>
        // Los cambios (Administración → Pantalla TV, combos, precios, fotos) se traen
        // sin recargar la página: recargar saca al navegador de pantalla completa.
        const deck = document.getElementById('deck');
        const dots = document.getElementById('dots');
        const hint = document.getElementById('hint');
        let slides = [], i = -1, lastRefresh = Date.now(), timer = null;

        function build() {
            slides = Array.from(deck.querySelectorAll('.slide'));
            dots.innerHTML = '';
            slides.forEach(() => dots.appendChild(document.createElement('i')));
            i = -1;
        }

        async function refresh() {
            lastRefresh = Date.now();
            try {
                const res = await fetch(location.href, { cache: 'no-store', credentials: 'same-origin' });
                if (!res.ok) return false;
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                const fresh = doc.getElementById('deck');
                if (!fresh || !fresh.querySelector('.slide')) return false;
                deck.innerHTML = fresh.innerHTML;
                build();
                return true;
            } catch (e) { return false; }
        }

        async function next() {
            if (i >= 0 && slides[i]) { slides[i].classList.remove('on'); dots.children[i]?.classList.remove('on'); }
            i = (i + 1) % slides.length;
            // Al terminar cada vuelta, si pasaron 2 minutos se traen los cambios;
            // si una vuelta es muy larga, igual se revisa cada 15 minutos.
            if ((i === 0 && Date.now() - lastRefresh > 120000) || Date.now() - lastRefresh > 15 * 60 * 1000) {
                if (await refresh()) i = 0;
            }
            slides[i].classList.add('on'); dots.children[i]?.classList.add('on');
            timer = setTimeout(next, (Number(slides[i].dataset.seconds) || 10) * 1000);
        }

        build();
        next();

        // Pantalla completa con un toque (los TV y navegadores lo exigen).
        // Si algo la saca (por ejemplo, una tecla del control), vuelve el aviso y otro toque la recupera.
        function isFull() { return !!(document.fullscreenElement || document.webkitFullscreenElement); }
        document.addEventListener('click', () => {
            if (isFull()) return;
            const el = document.documentElement;
            const go = el.requestFullscreen || el.webkitRequestFullscreen;
            if (go) { try { const p = go.call(el); if (p && p.catch) p.catch(() => {}); } catch (e) {} }
        });
        function syncHint() { hint.style.display = isFull() ? 'none' : ''; }
        document.addEventListener('fullscreenchange', syncHint);
        document.addEventListener('webkitfullscreenchange', syncHint);
    </script>
</body>
</html>
