@extends('layouts.app')

@section('title', 'Administracion')

@section('content')
<div class="admin-page">
<div class="admin-header">
<form method="post" action="{{ url('/admin/logout') }}" class="admin-logout">
    @csrf
    <input type="submit" value="Cerrar sesion" class="btn">
</form>
<h2>Area administrativa</h2>
</div>

<p class="admin-user">Usuario conectado: <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})</p>

@if (session('status'))<p class="msg msg-ok">{{ session('status') }}</p>@endif
@if ($errors->any())<div class="msg msg-error"><p>No se pudo ejecutar la operación:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<div class="admin-section">
<h3>Catálogo de La Casa del Palier</h3>
<p class="admin-note">Las credenciales se leen desde la configuración del servidor y nunca se muestran en esta pantalla.</p>
<div class="admin-actions">
<form method="post" action="{{ route('admin.lcp.download') }}" class="admin-card">
    @csrf
    <input type="hidden" name="mode" value="validate">
    <p class="admin-card-title">Validación</p>
    <p>Comprueba el acceso y la respuesta del catálogo remoto sin importar los datos.</p>
    <input type="submit" value="Validar descarga remota" class="btn">
</form>
<form method="post" action="{{ route('admin.lcp.download') }}" class="admin-card">
    @csrf
    <input type="hidden" name="mode" value="download">
    <p class="admin-card-title">Descarga</p>
    <p>Descarga y guarda el archivo de catálogo para su uso local.</p>
    <input type="submit" value="Descargar catálogo" class="btn">
</form>
<form method="post" action="{{ route('admin.lcp.import') }}" enctype="multipart/form-data" class="admin-card admin-import">
    @csrf
    <p class="admin-card-title">Importación local</p>
    <p><label for="catalog">Archivo XLSX a importar (máximo 50 MiB):</label></p>
    <p><input type="file" id="catalog" name="catalog" accept=".xlsx" required></p>
    <input type="submit" value="Importar XLSX" class="btn">
</form>
</div>
</div>

<div class="admin-section">
<h3>Actualización automática de precios</h3>
<form method="post" action="{{ route('admin.lcp.schedule') }}" class="admin-card admin-schedule">
    @csrf
    <p class="admin-card-title">Programar fecha de actualización</p>
    <p class="admin-note">Opcional. Al activarla, el catálogo se descarga e importa a la fecha (YYYY-MM-DD) y hora indicadas (hora del servidor: {{ config('app.timezone') }}). Una vez completada con éxito, la programación se desactiva automáticamente.</p>
    @if ($schedule['enabled'])
        <p class="admin-note">Fecha programada: <strong>{{ $schedule['date'] }} {{ $schedule['hour'] }}:{{ $schedule['minute'] }}</strong></p>
    @else
        <p class="admin-note">Actualización automática desactivada.</p>
    @endif
    @if ($schedule['last_run'])
        <p class="admin-note">Última ejecución automática: {{ $schedule['last_run'] }} ({{ $schedule['last_status'] }}).</p>
    @endif
    <table class="form-table" cellpadding="4" cellspacing="0" border="0">
        <tr>
            <td class="label-cell"><label for="auto_update_enabled">Estado</label></td>
            <td>
                <select id="auto_update_enabled" name="auto_update_enabled">
                    <option value="0" {{ (string) old('auto_update_enabled', $schedule['enabled'] ? '1' : '0') === '0' ? 'selected' : '' }}>Desactivada</option>
                    <option value="1" {{ (string) old('auto_update_enabled', $schedule['enabled'] ? '1' : '0') === '1' ? 'selected' : '' }}>Activada</option>
                </select>
            </td>
        </tr>
        <tr>
            <td class="label-cell"><label for="auto_update_date">Fecha</label></td>
            <td><input type="text" id="auto_update_date" name="auto_update_date" value="{{ old('auto_update_date', $schedule['date']) }}" size="12" maxlength="10" class="input-text"></td>
        </tr>
        <tr>
            <td class="label-cell"><label for="auto_update_hour">Hora y minuto</label></td>
            <td>
                <select id="auto_update_hour" name="auto_update_hour">
                    @for ($h = 0; $h < 24; $h++)
                        <option value="{{ $h }}" {{ (string) old('auto_update_hour', $schedule['hour']) === str_pad((string) $h, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>{{ str_pad((string) $h, 2, '0', STR_PAD_LEFT) }}</option>
                    @endfor
                </select>
                :
                <select id="auto_update_minute" name="auto_update_minute">
                    @for ($m = 0; $m < 60; $m++)
                        <option value="{{ $m }}" {{ (string) old('auto_update_minute', $schedule['minute']) === str_pad((string) $m, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>{{ str_pad((string) $m, 2, '0', STR_PAD_LEFT) }}</option>
                    @endfor
                </select>
            </td>
        </tr>
    </table>
    <p><input type="submit" value="Guardar programación" class="btn"></p>
</form>
</div>

<div class="admin-section">
<h3>Ejecuciones recientes</h3>
@if ($runs->isEmpty())
    <p class="admin-empty">Todavía no hay ejecuciones registradas.</p>
@else
<table class="admin-runs" width="100%" cellpadding="5" cellspacing="0" border="1">
    <tr><th>Operación</th><th>Estado</th><th>Inicio</th><th>Fin</th><th>Resultado / error</th></tr>
    @foreach ($runs as $run)
    <tr>
        <td>{{ ['validate' => 'Validar descarga', 'download' => 'Descargar catálogo', 'import' => 'Importar XLSX', 'schedule' => 'Programar actualización', 'auto_update' => 'Actualización automática'][$run->operation] ?? 'Operación' }}</td>
        <td>{{ $run->status }}</td><td>{{ $run->started_at->format('Y-m-d H:i:s') }}</td>
        <td>{{ $run->finished_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
        <td>{{ $run->error ?? ($run->summary['message'] ?? 'En curso') }}</td>
    </tr>
    @endforeach
</table>
@endif
</div>
</div>
@endsection
