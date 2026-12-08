<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Escanear QR — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .wrap { max-width: 480px; margin: 0 auto; padding: 22px 20px 50px; }
        a.back { display:inline-block; background:#1c1c1c; border:1px solid #333; color:#ccc; text-decoration:none; padding:9px 14px; border-radius:8px; font-size:13px; font-weight:600; margin-bottom:16px; }
        h1 { font-size:19px; margin:0 0 4px; }
        .sub { color:#aaa; font-size:14px; margin:0 0 16px; }
        .scan-box { position:relative; width:100%; aspect-ratio:1/1; background:#000; border-radius:14px; overflow:hidden; border:1px solid #333; }
        .scan-box video { width:100%; height:100%; object-fit:cover; display:block; }
        .scan-frame { position:absolute; inset:12%; border:3px solid #ff7918; border-radius:16px; box-shadow:0 0 0 2000px rgba(0,0,0,.35); pointer-events:none; }
        .status-line { text-align:center; font-size:14px; color:#bbb; margin-top:14px; min-height:20px; }
        .errors { background:#3a1c1c; border:1px solid #7a2d2d; color:#f3b8b8; padding:14px 16px; border-radius:10px; font-size:14px; margin-bottom:16px; }
    </style>
</head>
<body>
<div class="wrap">
    <a class="back" href="{{ route('rooms.qr.mucama_panel') }}">← Volver a mi panel</a>
    <h1>{{ $title }}</h1>
    <p class="sub">{!! $subtitle !!}</p>

    @if ($errors->any())
        @foreach ($errors->all() as $error)<div class="errors">{{ $error }}</div>@endforeach
    @endif
    <div id="errors-box"></div>

    <div class="scan-box">
        <video id="qr-video" autoplay muted playsinline></video>
        <div class="scan-frame"></div>
    </div>
    <div class="status-line" id="status-line">Pidiendo acceso a la cámara…</div>

    <form id="action-form" method="POST" action="{{ $formAction }}" style="display:none;">@csrf</form>
</div>

<canvas id="qr-canvas" style="display:none;"></canvas>
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
<script>
    (function () {
        const video = document.getElementById('qr-video');
        const canvas = document.getElementById('qr-canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const statusLine = document.getElementById('status-line');
        const errorsBox = document.getElementById('errors-box');
        const origin = window.location.origin;
        const expectedId = @json($expectId);
        const expectedPattern = new RegExp(@json($expectPattern));
        const wrongText = @json($wrongText);
        let scanning = false;
        let rafId = null;

        function retry(message) {
            statusLine.textContent = message;
            setTimeout(function () { scanning = true; rafId = requestAnimationFrame(tick); }, 1500);
        }

        function tick() {
            if (!scanning) return;
            if (video.readyState === video.HAVE_ENOUGH_DATA) {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
                if (code && code.data) { handleDecoded(code.data); return; }
            }
            rafId = requestAnimationFrame(tick);
        }

        function handleDecoded(text) {
            scanning = false;
            let url;
            try { url = new URL(text, origin); } catch (e) { return retry('Ese código no se pudo leer -- prueba de nuevo.'); }

            const m = url.origin === origin ? url.pathname.match(expectedPattern) : null;
            if (!m) return retry('Ese QR no es el que se pide aquí.');
            if (expectedId !== null && m[1] !== expectedId) return retry(wrongText);

            statusLine.textContent = 'QR correcto. Confirmando…';
            fetch(@json($confirmUrl), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
            }).then(function (r) {
                if (!r.ok) throw new Error('scan failed');
                statusLine.textContent = '¡Listo!';
                document.getElementById('action-form').submit();
            }).catch(function () { retry('No se pudo confirmar el escaneo -- prueba de nuevo.'); });
        }

        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
            .then(function (stream) {
                video.srcObject = stream;
                scanning = true;
                statusLine.textContent = 'Buscando el código QR…';
                rafId = requestAnimationFrame(tick);
            })
            .catch(function (err) {
                statusLine.textContent = '';
                errorsBox.innerHTML = '<div class="errors">No se pudo abrir la cámara (' + (err.message || err.name || 'permiso denegado') + '). Revisa el permiso de cámara del navegador. </div>';
            });

        window.addEventListener('pagehide', function () {
            scanning = false;
            if (rafId) cancelAnimationFrame(rafId);
            if (video.srcObject) video.srcObject.getTracks().forEach(function (t) { t.stop(); });
        });
    })();
</script>
</body>
</html>
