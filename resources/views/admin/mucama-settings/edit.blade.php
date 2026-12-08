@extends('admin.layout')
@section('title', 'Ajustes de mucamas')
@section('content')
    <h1>Ajustes de mucamas</h1>
    <p class="sub">Solo soporte ve y cambia esto.</p>

    @if (session('status'))<div class="card" style="border-left:4px solid #16a34a;">{{ session('status') }}</div>@endif

    <div class="card">
        <form method="POST" action="{{ route('admin.mucama_settings.update') }}">
            @csrf @method('PUT')
            <label style="display:flex; gap:10px; align-items:flex-start; cursor:pointer;">
                <input type="checkbox" name="aseo_needs_reception_confirm" value="1" style="width:auto; margin-top:3px;" @checked($setting->aseo_needs_reception_confirm)>
                <span>
                    <strong>Recepción confirma el aseo</strong><br>
                    <span style="color:#6b7280; font-size:13px; line-height:1.45;">
                        Encendido: cuando la mucama termina un aseo, el Playroom espera a que recepción lo confirme antes de quedar disponible.<br>
                        Apagado: el Playroom queda disponible apenas la mucama termina el aseo, sin esperar a recepción.
                    </span>
                </span>
            </label>
            <p style="margin:14px 0 0;"><button class="btn" type="submit">Guardar</button></p>
        </form>
        <p style="color:#6b7280; font-size:12.5px; margin:14px 0 0;">Ahora está <strong>{{ $setting->aseo_needs_reception_confirm ? 'ENCENDIDO' : 'APAGADO' }}</strong>. Cada cambio queda anotado en el registro de actividad.</p>
    </div>
@endsection
