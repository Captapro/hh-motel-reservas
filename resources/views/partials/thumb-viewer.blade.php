{{--
    Visor de fotos sobre la misma página. Cualquier <a data-foto> se abre aquí
    en vez de en otra pestaña (en el celular y en la app instalada costaba
    volver). Se cierra con ✕, tocando fuera de la foto, con Esc o con «atrás».
--}}
@once
<style>
    .hh-thumbs { display:flex; flex-wrap:wrap; gap:6px; }
    .hh-thumbs a { display:block; line-height:0; }
    :where(.hh-thumbs) img { width:72px; height:72px; object-fit:cover; border-radius:8px; border:1px solid #8886; cursor:zoom-in; }
    .hh-viewer { position:fixed; inset:0; z-index:100000; background:#000e; display:none; align-items:center; justify-content:center; }
    .hh-viewer.open { display:flex; }
    .hh-viewer img { max-width:calc(100vw - 24px); max-height:calc(100vh - 150px); max-height:calc(100dvh - 150px); object-fit:contain; border-radius:8px; }
    .hh-viewer button { position:absolute; border:0; border-radius:30px; background:#fff; color:#111; font-weight:800; cursor:pointer; font-family:inherit; }
    .hh-viewer .hh-v-close { bottom:calc(20px + env(safe-area-inset-bottom)); left:50%; transform:translateX(-50%); padding:13px 34px; font-size:16px; }
    .hh-viewer .hh-v-prev, .hh-viewer .hh-v-next { top:50%; transform:translateY(-50%); width:44px; height:44px; font-size:24px; line-height:1; opacity:.85; }
    .hh-viewer .hh-v-prev { left:10px; }
    .hh-viewer .hh-v-next { right:10px; }
    .hh-viewer .hh-v-count { position:absolute; top:calc(14px + env(safe-area-inset-top)); left:0; right:0; text-align:center; color:#fff; font-size:13px; }
</style>
<script>
(function () {
    let box, img, count, photos = [], index = 0, open = false;

    function build() {
        box = document.createElement('div');
        box.className = 'hh-viewer';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.innerHTML = '<div class="hh-v-count"></div><img alt="Foto">'
            + '<button type="button" class="hh-v-prev" aria-label="Anterior">‹</button>'
            + '<button type="button" class="hh-v-next" aria-label="Siguiente">›</button>'
            + '<button type="button" class="hh-v-close">✕ Cerrar</button>';
        document.body.appendChild(box);
        img = box.querySelector('img');
        count = box.querySelector('.hh-v-count');
        box.addEventListener('click', (e) => {
            if (e.target === box || e.target.closest('.hh-v-close')) close();
            else if (e.target.closest('.hh-v-prev')) show(index - 1);
            else if (e.target.closest('.hh-v-next')) show(index + 1);
        });
    }

    function show(i) {
        index = (i + photos.length) % photos.length;
        img.src = photos[index];
        const many = photos.length > 1;
        count.textContent = many ? (index + 1) + ' de ' + photos.length : '';
        box.querySelector('.hh-v-prev').style.display = many ? '' : 'none';
        box.querySelector('.hh-v-next').style.display = many ? '' : 'none';
    }

    function hide() {
        open = false;
        box.classList.remove('open');
    }

    function close() {
        if (!open) return;
        hide();
        if (history.state && history.state.hhViewer) history.back();
    }

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-foto]');
        if (!link || e.metaKey || e.ctrlKey || e.shiftKey) return;
        e.preventDefault();
        if (!box) build();
        // Las flechas recorren solo las fotos del mismo aseo o levantamiento.
        const group = Array.from(link.closest('.hh-thumbs').querySelectorAll('a[data-foto]'));
        photos = group.map((a) => a.href);
        open = true;
        box.classList.add('open');
        history.pushState({ hhViewer: true }, '');
        show(group.indexOf(link));
    });

    window.addEventListener('popstate', () => { if (open) hide(); });
    document.addEventListener('keydown', (e) => {
        if (!open) return;
        if (e.key === 'Escape') close();
        else if (e.key === 'ArrowLeft') show(index - 1);
        else if (e.key === 'ArrowRight') show(index + 1);
    });

    window.hhViewerOpen = () => open;
})();
</script>
@endonce
