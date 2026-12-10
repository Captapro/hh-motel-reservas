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
        .report { background:#1a1a1a; border:1px solid #333; border-radius:12px; padding:14px; margin-bottom:16px; }
        .report label { display:block; font-size:13px; font-weight:700; color:#ddd; margin-bottom:6px; }
        .report textarea { width:100%; min-height:80px; background:#111; color:#eee; border:1px solid #444; border-radius:8px; padding:10px; font:inherit; font-size:14px; }
        .report .pick { display:inline-block; margin-top:10px; background:#2a2a2a; border:1px solid #444; color:#eee; padding:10px 14px; border-radius:8px; font-size:14px; font-weight:600; cursor:pointer; }
        .report .hint { color:#888; font-size:12px; margin-top:8px; }
        .report .thumbs { display:flex; flex-wrap:wrap; gap:8px; margin-top:10px; }
        .report .thumbs img { width:64px; height:64px; object-fit:cover; border-radius:8px; border:1px solid #444; }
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

    @if (! empty($withReport))
        <div class="report">
            <label for="rep-notes">Nota para recepción (opcional)</label>
            <textarea id="rep-notes" maxlength="1000" placeholder="Ej.: falta una toalla, mancha en la alfombra, ampolleta quemada…"></textarea>
            <label class="pick" for="rep-photos">📷 Agregar fotos (opcional)</label>
            <input id="rep-photos" type="file" accept="image/*" multiple style="display:none;">
            <div class="thumbs" id="rep-thumbs"></div>
            <div class="hint">Hasta 5 fotos. Cuando estés lista, toca el botón de abajo y escanea el QR.</div>
        </div>
        <button type="button" id="start-scan" style="width:100%;background:#ff7918;color:#fff;border:0;border-radius:12px;padding:15px;font-size:16px;font-weight:800;cursor:pointer;margin-bottom:12px;">📷 Listo, escanear QR para terminar</button>
    @endif
    <div class="scan-box" id="scan-box" @if (! empty($withReport)) style="display:none;" @endif>
        <video id="qr-video" autoplay muted playsinline></video>
        <div class="scan-frame"></div>
    </div>
    <div class="status-line" id="status-line">Pidiendo acceso a la cámara…</div>

    <form id="action-form" method="POST" action="{{ $formAction }}" enctype="multipart/form-data" style="display:none;">@csrf</form>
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

        // Nota y fotos (solo al terminar): las fotos se achican en el celular antes de enviarlas.
        const picked = [];
        const photoInput = document.getElementById('rep-photos');
        function shrink(file) {
            return new Promise(function (resolve) {
                const img = new Image();
                const url = URL.createObjectURL(file);
                img.onload = function () {
                    const scale = Math.min(1, 1600 / Math.max(img.width, img.height));
                    const c = document.createElement('canvas');
                    c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
                    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                    c.toBlob(function (b) { URL.revokeObjectURL(url); resolve(b ? new File([b], 'foto.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.75);
                };
                img.onerror = function () { resolve(file); };
                img.src = url;
            });
        }
        if (photoInput) {
            photoInput.addEventListener('change', async function () {
                for (const f of Array.from(photoInput.files)) {
                    if (picked.length >= 5) break;
                    const small = await shrink(f);
                    picked.push(small);
                    const t = document.createElement('img');
                    t.src = URL.createObjectURL(small);
                    document.getElementById('rep-thumbs').appendChild(t);
                }
                photoInput.value = '';
            });
        }
        function submitForm() {
            const form = document.getElementById('action-form');
            const notes = document.getElementById('rep-notes');
            if (notes && notes.value.trim()) {
                const n = document.createElement('input');
                n.type = 'hidden'; n.name = 'notes'; n.value = notes.value.trim();
                form.appendChild(n);
            }
            if (picked.length) {
                const fi = document.createElement('input');
                fi.type = 'file'; fi.name = 'photos[]'; fi.multiple = true; fi.style.display = 'none';
                const dt = new DataTransfer();
                picked.forEach(function (f) { dt.items.add(f); });
                fi.files = dt.files;
                form.appendChild(fi);
            }
            form.submit();
        }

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
                submitForm();
            }).catch(function () { retry('No se pudo confirmar el escaneo -- prueba de nuevo.'); });
        }

        // Al terminar, la cámara se abre recién cuando ella toca el botón: si no, lee el QR
        // de la puerta en 2 segundos y no alcanza a escribir la nota ni sacar fotos.
        const startBtn = document.getElementById('start-scan');
        if (startBtn) {
            statusLine.textContent = 'Escribe la nota o agrega fotos si hace falta.';
            startBtn.addEventListener('click', function () {
                startBtn.style.display = 'none';
                document.getElementById('scan-box').style.display = '';
                statusLine.textContent = 'Pidiendo acceso a la cámara…';
                startCamera();
            });
        } else {
            startCamera();
        }

        function startCamera() {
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
        }

        window.addEventListener('pagehide', function () {
            scanning = false;
            if (rafId) cancelAnimationFrame(rafId);
            if (video.srcObject) video.srcObject.getTracks().forEach(function (t) { t.stop(); });
        });
    })();
</script>
</body>
</html>
