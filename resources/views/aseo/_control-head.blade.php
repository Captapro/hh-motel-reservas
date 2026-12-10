{{-- Encabezado común de Control de aseo: estilos, navbar y pestañas. Recibe $title. --}}
<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>{{ $title }} — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin:0; }
        .page-inner { padding:24px 24px 60px; }
        h1 { font-size:19px; margin:0 0 2px; }
        h1 a { color:#999; text-decoration:none; font-weight:400; }
        .sub { color:#999; font-size:13px; margin:0 0 16px; }
        .bar-row { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:18px; }
        .period-tabs { display:flex; gap:6px; flex-wrap:wrap; }
        .period-tabs a { color:#aaa; text-decoration:none; font-size:12.5px; padding:7px 13px; border-radius:7px; background:#1c1c1c; border:1px solid #333; }
        .period-tabs a.active { background:#2a1420; border-color:#ff7918; color:#ff7918; }
        form.filters { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
        form.filters select, form.filters input { background:#1c1c1c; color:#eee; border:1px solid #333; border-radius:7px; padding:6px 8px; font-size:12.5px; }
        form.filters button, a.btn { background:#ff7918; color:#111; border:0; border-radius:7px; padding:7px 13px; font-size:12.5px; font-weight:600; text-decoration:none; cursor:pointer; }
        a.btn.ghost { background:transparent; color:#ffb27a; border:1px solid #6b3a14; }
        .cards { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; margin-bottom:20px; }
        .card { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:12px 14px; }
        .card .label { font-size:10.5px; color:#999; text-transform:uppercase; letter-spacing:.04em; margin-bottom:5px; }
        .card .value { font-size:21px; font-family:ui-monospace, monospace; font-weight:600; }
        .card .hint { font-size:11px; color:#777; margin-top:3px; }
        .panel { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:14px 16px; margin-bottom:16px; overflow-x:auto; }
        .panel h3 { font-size:12px; text-transform:uppercase; letter-spacing:.04em; color:#999; margin:0 0 10px; }
        .grid2 { display:grid; grid-template-columns:repeat(auto-fit, minmax(380px, 1fr)); gap:16px; }
        table { width:100%; border-collapse:collapse; font-size:13px; }
        th { text-align:left; color:#888; font-size:10.5px; font-weight:500; text-transform:uppercase; padding:6px 8px; border-bottom:1px solid #333; white-space:nowrap; }
        td { padding:7px 8px; border-bottom:1px solid #262626; vertical-align:top; }
        th.n, td.n { text-align:right; font-family:ui-monospace, monospace; }
        td a { color:#ffb27a; text-decoration:none; }
        .muted { color:#777; }
        .tag { display:inline-block; font-size:10.5px; padding:2px 7px; border-radius:9px; white-space:nowrap; }
        .t-ok { background:#13281a; color:#8fd6a4; }
        .t-warn { background:#3a2a12; color:#ffd699; }
        .t-bad { background:#3a1c1c; color:#f3b8b8; }
        .t-info { background:#12202b; color:#9edaff; }
        .fast { color:#8fd6a4; } .slow { color:#f3b8b8; }
        .empty { color:#666; font-size:13px; padding:8px 0; }
        .barline { height:7px; background:#ff7918; border-radius:4px; min-width:2px; }
        /* Tema claro del sistema: textos y filas legibles sobre blanco. */
        tr.insp-row td { background:#f9fafb !important; color:#374151 !important; }
        td a { color:#c2410c !important; }
        .fast { color:#15803d !important; } .slow { color:#dc2626 !important; }
        a.btn.ghost { background:#fff !important; color:#c2410c !important; border:1px solid #fdba74 !important; }
        .period-tabs a { background:#fff !important; color:#374151 !important; border-color:#d1d5db !important; }
        .period-tabs a.active { background:#ff7918 !important; border-color:#ff7918 !important; color:#fff !important; }
        .card .value { color:#111827; }
        .t-ok { background:#ecfdf5 !important; color:#047857 !important; }
        .t-warn { background:#fffbeb !important; color:#b45309 !important; }
        .t-bad { background:#fef2f2 !important; color:#b91c1c !important; }
        .t-info { background:#eff6ff !important; color:#1d4ed8 !important; }
    </style>
</head>
<body>
@include('partials.navbar')
<div class="page-inner">
    @include('partials.aseo-tabs')
