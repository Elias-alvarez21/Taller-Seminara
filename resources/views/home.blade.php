@extends('layouts.app')

@section('title', 'Catalogo de Repuestos - Consulta')

@section('content')
<table class="catalog-layout" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="sidebar">
<div class="product-menu">
    <h3>Producto</h3>
    <form method="get" action="{{ url('/') }}" class="search-form">
    @if($verTodo)
        <input type="hidden" name="ver_todo" value="1">
    @endif
    <table class="form-table" cellpadding="4" cellspacing="0" border="0">
        <tr>
            <td class="label-cell"><label for="q">Buscar</label></td>
            <td>
                <input type="text" id="q" name="q" value="{{ $q }}" size="50" maxlength="100" class="input-text">
                <input type="submit" value="Buscar" class="btn">
                @if($q !== '')
                    <a class="btn-link" href="{{ url('/') . ($verTodo ? '?ver_todo=1' : '') }}">Limpiar</a>
                @endif
            </td>
        </tr>
    </table>
</form>
    <p class="all-products">
        <a class="{{ $producto === '' ? 'active' : '' }}" href="{{ url('/') . ($verTodo ? '?ver_todo=1' : '') }}">Todos</a>
    </p>
    <p class="all-products">
        @if($verTodo)
            <a href="{{ url('/') . '?' . http_build_query(array_filter(array('q' => $q !== '' ? $q : null, 'producto' => ($q === '' && $producto !== '') ? $producto : null, 'linea' => ($q === '' && $lineaSeleccionada !== '') ? $lineaSeleccionada : null, 'linea_abierta' => ($q === '' && $lineaAbierta !== '') ? $lineaAbierta : null))) }}">Catalogo del dueno</a>
            <a class="active" href="{{ url('/') . '?' . http_build_query(array_filter(array('q' => $q !== '' ? $q : null, 'producto' => ($q === '' && $producto !== '') ? $producto : null, 'linea' => ($q === '' && $lineaSeleccionada !== '') ? $lineaSeleccionada : null, 'linea_abierta' => ($q === '' && $lineaAbierta !== '') ? $lineaAbierta : null, 'ver_todo' => '1'))) }}">Catalogo completo</a>
        @else
            <a class="active" href="{{ url('/') . '?' . http_build_query(array_filter(array('q' => $q !== '' ? $q : null, 'producto' => ($q === '' && $producto !== '') ? $producto : null, 'linea' => ($q === '' && $lineaSeleccionada !== '') ? $lineaSeleccionada : null, 'linea_abierta' => ($q === '' && $lineaAbierta !== '') ? $lineaAbierta : null))) }}">Catalogo del dueno</a>
            <a href="{{ url('/') . '?' . http_build_query(array_filter(array('q' => $q !== '' ? $q : null, 'producto' => ($q === '' && $producto !== '') ? $producto : null, 'linea' => ($q === '' && $lineaSeleccionada !== '') ? $lineaSeleccionada : null, 'linea_abierta' => ($q === '' && $lineaAbierta !== '') ? $lineaAbierta : null, 'ver_todo' => '1'))) }}">Catalogo completo</a>
        @endif
    </p>
    @foreach($productosPorLinea as $linea => $productos)
        <?php $lineaActiva = $producto === '-' && $lineaSeleccionada === $linea; ?>
        @foreach($productos as $item)
            @if($producto === $item->marca_producto)
                <?php $lineaActiva = true; ?>
            @endif
        @endforeach
        <?php $lineaExpandida = $lineaActiva || $lineaAbierta === $linea; ?>
        <?php $toggleParams = $q !== ''
            ? array_filter(array('linea_abierta' => $lineaExpandida ? null : $linea, 'ver_todo' => $verTodo ? '1' : null))
            : array_filter(array('q' => null, 'producto' => $producto !== '' ? $producto : null, 'linea' => $lineaSeleccionada !== '' ? $lineaSeleccionada : null, 'linea_abierta' => $lineaExpandida ? null : $linea, 'ver_todo' => $verTodo ? '1' : null)); ?>
        <div class="product-line {{ $lineaExpandida ? 'open' : 'closed' }}{{ $lineaActiva ? ' active-line' : '' }}">
            <a class="line-toggle{{ $lineaActiva ? ' active' : '' }}" href="{{ url('/') . '?' . http_build_query($toggleParams) }}"><span class="line-arrow">{{ $lineaExpandida ? 'v' : '>' }}</span>{{ $linea }}</a>
            @if($lineaExpandida)
            <ul>
                @foreach($productos as $item)
                    <?php $esMostrarTodos = $item->marca_producto === '-'; ?>
                    <?php $brandParams = $q !== ''
                        ? array_filter(array('producto' => $item->marca_producto, 'linea' => $esMostrarTodos ? $linea : null, 'linea_abierta' => $linea, 'ver_todo' => $verTodo ? '1' : null))
                        : array_filter(array('producto' => $item->marca_producto, 'linea' => $esMostrarTodos ? $linea : null, 'linea_abierta' => $esMostrarTodos ? $linea : null, 'q' => null, 'ver_todo' => $verTodo ? '1' : null)); ?>
                    <li><a class="{{ $esMostrarTodos ? ($producto === '-' && $lineaSeleccionada === $linea ? 'active' : '') : ($producto === $item->marca_producto ? 'active' : '') }}" href="{{ url('/') . '?' . http_build_query($brandParams) }}">{{ $esMostrarTodos ? 'Mostrar todos' : $item->marca_producto }}</a></li>
                @endforeach
            </ul>
            @endif
        </div>
    @endforeach
</div>
</td>
<td class="catalog-main">
<h2>Consulta de repuestos</h2>
<p class="note">Ingrese un codigo, descripcion, proveedor o rubro y presione Buscar.</p>
@if(!$verTodo)
    <p class="note">Mostrando catalogo del dueno. <a href="{{ url('/') . '?' . http_build_query(array_filter(array('q' => $q !== '' ? $q : null, 'producto' => $producto !== '' ? $producto : null, 'linea' => $lineaSeleccionada !== '' ? $lineaSeleccionada : null, 'linea_abierta' => $lineaAbierta !== '' ? $lineaAbierta : null, 'ver_todo' => '1'))) }}">Ver catalogo completo</a></p>
@else
    <p class="note">Mostrando catalogo completo. <a href="{{ url('/') . '?' . http_build_query(array_filter(array('q' => $q !== '' ? $q : null, 'producto' => $producto !== '' ? $producto : null, 'linea' => $lineaSeleccionada !== '' ? $lineaSeleccionada : null, 'linea_abierta' => $lineaAbierta !== '' ? $lineaAbierta : null))) }}">Ver catalogo del dueno</a></p>
@endif

@if(!$showResults)
    <p class="empty">Ingrese un termino de busqueda para ver resultados.</p>
@elseif(count($repuestos) === 0)
    <p class="empty">No se encontraron repuestos para la busqueda seleccionada.</p>
@else
    <?php
        $proveedores = array();
        foreach ($repuestos as $r) {
            $nombre = trim((string) $r->proveedor);
            if ($nombre !== '' && !in_array($nombre, $proveedores, true)) {
                $proveedores[] = $nombre;
            }
        }
    ?>
    @if(count($proveedores) > 0)
        <p class="result-provider">Proveedor: {{ implode(', ', $proveedores) }}</p>
    @endif
    <p class="result-count">Resultados: {{ count($repuestos) }} (maximo 100)</p>
    <table class="results" width="100%" cellpadding="4" cellspacing="0" border="1">
        <tr class="results-head">
            <th>Codigo</th>
            <th>Descripcion</th>
            <th>Precio</th>
        </tr>
        @foreach($repuestos as $r)
        <tr class="{{ $loop->odd ? 'row-odd' : 'row-even' }}">
            <td>{{ $r->codigo_articulo }}</td>
            <td>{{ $r->descripcion }}</td>
            <td class="num">${{ number_format((float) $r->precio_costo, 2, ',', '.') }}</td>
        </tr>
        @endforeach
    </table>
@endif
</td>
</tr>
</table>
@endsection
