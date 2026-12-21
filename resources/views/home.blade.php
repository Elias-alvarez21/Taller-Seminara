@extends('layouts.app')

@section('title', 'Catalogo de Repuestos - Consulta')

@section('content')
<h2>Consulta de repuestos</h2>
<p class="note">Ingrese un codigo, descripcion, proveedor o rubro y presione Buscar.</p>

<form method="get" action="{{ url('/') }}" class="search-form">
    <table class="form-table" cellpadding="4" cellspacing="0" border="0">
        <tr>
            <td class="label-cell"><label for="q">Buscar</label></td>
            <td>
                <input type="text" id="q" name="q" value="{{ $q }}" size="50" maxlength="100" class="input-text">
                <input type="submit" value="Buscar" class="btn">
                @if($q !== '')
                    <a class="btn-link" href="{{ url('/') }}">Limpiar</a>
                @endif
            </td>
        </tr>
    </table>
</form>

@if($q === '')
    <p class="empty">Ingrese un termino de busqueda para ver resultados.</p>
@elseif(count($repuestos) === 0)
    <p class="empty">No se encontraron repuestos para "{{ $q }}".</p>
@else
    <p class="result-count">Resultados: {{ count($repuestos) }} (maximo 100)</p>
    <table class="results" width="100%" cellpadding="4" cellspacing="0" border="1">
        <tr class="results-head">
            <th>Proveedor</th>
            <th>Codigo</th>
            <th>Descripcion</th>
            <th>Rubro</th>
            <th>Precio costo</th>
            <th>Ubicacion</th>
        </tr>
        @foreach($repuestos as $r)
        <tr class="{{ $loop->odd ? 'row-odd' : 'row-even' }}">
            <td>{{ $r->proveedor }}</td>
            <td>{{ $r->codigo_articulo }}</td>
            <td>{{ $r->descripcion }}</td>
            <td>{{ $r->rubro }}</td>
            <td class="num">{{ number_format((float) $r->precio_costo, 2, ',', '.') }}</td>
            <td>{{ $r->ubicacion }}</td>
        </tr>
        @endforeach
    </table>
@endif
@endsection
