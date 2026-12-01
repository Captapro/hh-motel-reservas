<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>HH — Pantalla</title>
    <style>
        * { box-sizing:border-box; }
        html, body { margin:0; height:100%; background:#000; overflow:hidden; cursor:none; }
        .slide { position:fixed; inset:0; display:flex; align-items:center; justify-content:center; opacity:0; transition:opacity 1s ease; background:#000; }
        .slide.on { opacity:1; }
        .slide img, .slide video { width:100%; height:100%; object-fit:contain; display:block; }
        .empty img { width:auto; height:30vh; }
        .hint { position:fixed; bottom:2vh; right:2vw; font:13px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color:#55585e; z-index:5; }
    </style>
</head>
<body>
    {{-- Presentación: solo las imágenes y videos de Administración → Pantalla TV, en su orden y con su duración. --}}
    <main id="deck">
    @forelse ($items as $item)
        @if ($item->isVideo())
            <section class="slide" data-video="1" data-seconds="{{ $item->seconds ?? '' }}">
                <video src="{{ $item->url() }}" muted playsinline preload="auto"></video>
            </section>
        @else
            <section class="slide" data-seconds="{{ $item->seconds ?? $setting->combo_seconds }}">
                <img src="{{ $item->url() }}" alt="">
            </section>
        @endif
    @empty
        <section class="slide empty" data-seconds="60">
            <img src="{{ asset('images/hh-logo-wide.png') }}?v=2" alt="HH">
        </section>
    @endforelse
    </main>

    <div class="hint" id="hint">Toca la pantalla para verla completa</div>

    <script>
        // Los cambios se traen sin recargar la página: recargar saca al navegador de pantalla completa.
        const deck = document.getElementById('deck');
        const hint = document.getElementById('hint');
        let slides = [], i = -1, lastRefresh = Date.now(), timer = null, token = 0;

        function build() { slides = Array.from(deck.querySelectorAll('.slide')); i = -1; }
        // Qué se muestra y cuánto dura, para saber si algo cambió.
        function sig(root) {
            return Array.from(root.querySelectorAll('.slide')).map((s) => {
                const m = s.querySelector('img, video');
                return (m ? m.getAttribute('src') : '') + '|' + (s.dataset.seconds || '');
            }).join(',');
        }

        async function refresh() {
            lastRefresh = Date.now();
            try {
                const res = await fetch(location.href, { cache: 'no-store', credentials: 'same-origin' });
                if (!res.ok) return false;
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                const fresh = doc.getElementById('deck');
                if (!fresh || !fresh.querySelector('.slide')) return false;
                // Si no cambió nada, no se toca (así un video no se vuelve a descargar).
                if (sig(fresh) === sig(deck)) return false;
                deck.innerHTML = fresh.innerHTML;
                build();
                return true;
            } catch (e) { return false; }
        }

        function stop(s) {
            if (!s) return;
            s.classList.remove('on');
            const v = s.querySelector('video');
            if (v) { v.pause(); v.onended = null; v.onerror = null; }
        }

        async function next() {
            clearTimeout(timer);
            const my = ++token;
            // Con una sola imagen no se apaga y prende (se vería un parpadeo).
            if (slides.length > 1 || (slides[i] && slides[i].querySelector('video'))) stop(slides[i]);
            i = (i + 1) % slides.length;
            // Al terminar cada vuelta, si pasaron 2 minutos se traen los cambios;
            // si una vuelta es muy larga, igual se revisa cada 15 minutos.
            if ((i === 0 && Date.now() - lastRefresh > 120000) || Date.now() - lastRefresh > 15 * 60 * 1000) {
                if (await refresh()) i = 0;
            }
            if (my !== token) return;
            const s = slides[i];
            s.classList.add('on');
            const seconds = Number(s.dataset.seconds) || 0;
            const v = s.querySelector('video');
            if (v) {
                // Un video corre hasta que termina, o hasta los segundos elegidos.
                const go = () => { if (my === token) next(); };
                v.currentTime = 0;
                v.loop = slides.length === 1 && !seconds;
                v.onended = go;
                v.onerror = go;
                const p = v.play();
                if (p && p.catch) p.catch(go);
                timer = setTimeout(go, (seconds || 600) * 1000);
            } else {
                timer = setTimeout(next, (seconds || 10) * 1000);
            }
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
