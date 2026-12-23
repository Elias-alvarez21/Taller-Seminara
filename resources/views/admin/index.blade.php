@extends('layouts.app')

@section('title', 'Administracion')

@section('content')
<div class="admin-page">
<h2>Area administrativa</h2>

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
<h3>Ejecuciones recientes</h3>
@if ($runs->isEmpty())
    <p class="admin-empty">Todavía no hay ejecuciones registradas.</p>
@else
<table class="admin-runs" width="100%" cellpadding="5" cellspacing="0" border="1">
    <tr><th>Operación</th><th>Estado</th><th>Inicio</th><th>Fin</th><th>Resultado / error</th></tr>
    @foreach ($runs as $run)
    <tr>
        <td>{{ ['validate' => 'Validar descarga', 'download' => 'Descargar catálogo', 'import' => 'Importar XLSX'][$run->operation] ?? 'Operación' }}</td>
        <td>{{ $run->status }}</td><td>{{ $run->started_at->format('Y-m-d H:i:s') }}</td>
        <td>{{ $run->finished_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
        <td>{{ $run->error ?? ($run->summary['message'] ?? 'En curso') }}</td>
    </tr>
    @endforeach
</table>
@endif
</div>

<form method="post" action="{{ url('/admin/logout') }}" class="admin-logout">
    @csrf
    <input type="submit" value="Cerrar sesion" class="btn">
</form>
</div>
@endsection
