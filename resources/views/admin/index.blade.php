@extends('layouts.app')

@section('title', 'Administracion')

@section('content')
<h2>Area administrativa</h2>

<p>Usuario conectado: <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})</p>

@if (session('status'))<p class="msg msg-ok">{{ session('status') }}</p>@endif
@if ($errors->any())<div class="msg msg-error"><p>No se pudo ejecutar la operación:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<h3>Catálogo de La Casa del Palier</h3>
<p>Las credenciales se leen desde la configuración del servidor y nunca se muestran en esta pantalla.</p>
<form method="post" action="{{ route('admin.lcp.download') }}">
    @csrf
    <input type="hidden" name="mode" value="validate">
    <p><input type="submit" value="Validar descarga remota" class="btn"></p>
</form>
<form method="post" action="{{ route('admin.lcp.download') }}">
    @csrf
    <input type="hidden" name="mode" value="download">
    <p><input type="submit" value="Descargar catálogo" class="btn"></p>
</form>
<form method="post" action="{{ route('admin.lcp.import') }}" enctype="multipart/form-data">
    @csrf
    <p><label for="catalog">Archivo XLSX a importar (máximo 50 MiB):</label><br>
        <input type="file" id="catalog" name="catalog" accept=".xlsx" required>
        <input type="submit" value="Importar XLSX" class="btn"></p>
</form>

<h3>Ejecuciones recientes</h3>
@if ($runs->isEmpty())
    <p>Todavía no hay ejecuciones registradas.</p>
@else
<table width="100%" cellpadding="5" cellspacing="0" border="1">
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

<form method="post" action="{{ url('/admin/logout') }}">
    @csrf
    <p><input type="submit" value="Cerrar sesion" class="btn"></p>
</form>
@endsection
