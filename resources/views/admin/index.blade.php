@extends('layouts.app')

@section('title', 'Administracion')

@section('content')
<h2>Area administrativa</h2>

<p>Usuario conectado: <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})</p>

<table class="msg msg-ok" width="100%" cellpadding="6" cellspacing="0" border="0">
    <tr>
        <td>Acceso autorizado. Desde aqui se administraran importaciones y margenes (proximas etapas).</td>
    </tr>
</table>

<form method="post" action="{{ url('/admin/logout') }}">
    @csrf
    <p><input type="submit" value="Cerrar sesion" class="btn"></p>
</form>
@endsection
