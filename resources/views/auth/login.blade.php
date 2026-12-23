@extends('layouts.app')

@section('title', 'Ingreso administrador')

@section('content')
<div class="admin-page admin-login">
<div class="login-panel">
<h2>Ingreso al area administrativa</h2>
<p class="admin-note">Ingrese sus credenciales para acceder a las herramientas de administración.</p>

@if($errors->any())
    <table class="msg msg-error" width="100%" cellpadding="6" cellspacing="0" border="0">
        <tr>
            <td>
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </td>
        </tr>
    </table>
@endif

<form method="post" action="{{ url('/admin/login') }}" class="login-form">
    @csrf
    <table class="form-table" cellpadding="4" cellspacing="0" border="0">
        <tr>
            <td class="label-cell"><label for="email">Usuario (correo)</label></td>
            <td><input type="text" id="email" name="email" value="{{ old('email') }}" size="40" maxlength="120" class="input-text"></td>
        </tr>
        <tr>
            <td class="label-cell"><label for="password">Clave</label></td>
            <td><input type="password" id="password" name="password" value="" size="40" maxlength="120" class="input-text"></td>
        </tr>
        <tr>
            <td></td>
            <td><input type="submit" value="Ingresar" class="btn"></td>
        </tr>
    </table>
</form>
</div>
</div>
@endsection
