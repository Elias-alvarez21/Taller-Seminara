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
<td class="catalog-main" valign="top">
<div class="catalog-heading">
    <h2>Consulta de repuestos</h2>
    <div class="catalog-switch">
        <?php
            $switchBaseParams = array_filter(array(
                'q' => $q !== '' ? $q : null,
                'producto' => ($q === '' && $producto !== '') ? $producto : null,
                'linea' => ($q === '' && $lineaSeleccionada !== '') ? $lineaSeleccionada : null,
                'linea_abierta' => ($q === '' && $lineaAbierta !== '') ? $lineaAbierta : null
            ));
            $switchCompletoParams = array_merge($switchBaseParams, array('ver_todo' => '1'));
        ?>
        @if($verTodo)
            <a href="{{ url('/') . (count($switchBaseParams) ? '?' . http_build_query($switchBaseParams) : '') }}">Cat&aacute;logo del due&ntilde;o</a>
            <a class="active" href="{{ url('/') . '?' . http_build_query($switchCompletoParams) }}">Ver cat&aacute;logo completo</a>
        @else
            <a class="active" href="{{ url('/') . (count($switchBaseParams) ? '?' . http_build_query($switchBaseParams) : '') }}">Cat&aacute;logo del due&ntilde;o</a>
            <a href="{{ url('/') . '?' . http_build_query($switchCompletoParams) }}">Ver cat&aacute;logo completo</a>
        @endif
    </div>
</div>
<p class="note">Ingrese un codigo, descripcion, proveedor o rubro y presione Buscar.</p>
@if(!$verTodo)
    <p class="note">Mostrando catalogo del dueno.</p>
@else
    <p class="note">Mostrando catalogo completo.</p>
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
    <p class="result-count">Resultados: {{ $repuestos->firstItem() ?? 0 }}–{{ $repuestos->lastItem() ?? 0 }} de {{ $repuestos->total() }}</p>
    <table class="results" width="100%" cellpadding="4" cellspacing="0" border="1">
        <tr class="results-head">
            <th>Codigo</th>
            <th>Descripcion</th>
            <th>Marca</th>
            <th>Modelo</th>
            <th>Precio</th>
            <th>Estado</th>
        </tr>
        @foreach($repuestos as $r)
        <?php
            $sinDescripcion = trim((string) $r->descripcion) === '';
            $sinPrecio = $r->precio_costo === null || (float) $r->precio_costo <= 0;
            $noDisponible = ($r->estado ?? '') === 'No se encuentra';
            $precioTexto = $sinPrecio ? 'No se encuentra' : '$' . number_format((float) $r->precio_costo, 2, ',', '.');
        ?>
        <tr class="{{ $loop->odd ? 'row-odd' : 'row-even' }}">
            <td>{{ trim((string) $r->codigo_articulo) !== '' ? $r->codigo_articulo : 'No se encuentra' }}</td>
            <td>{{ $sinDescripcion ? 'No se encuentra' : $r->descripcion }}</td>
            <td>{{ trim((string) ($r->marca_vehiculo ?? '')) !== '' ? $r->marca_vehiculo : 'No se encuentra' }}</td>
            <td>{{ trim((string) ($r->modelo_vehiculo ?? '')) !== '' ? $r->modelo_vehiculo : 'No se encuentra' }}</td>
            <td class="num">{{ $precioTexto }}</td>
            <td class="{{ $noDisponible ? 'state-missing' : '' }}">{{ $noDisponible ? 'No se encuentra' : 'Disponible' }}</td>
        </tr>
        @endforeach
    </table>
    @if($repuestos->hasPages())
        <div class="catalog-pagination">{{ $repuestos->links() }}</div>
    @endif
@endif
</td>
</tr>
</table>
<script>
(function () {
    if (!window.fetch || !window.DOMParser || !window.history || !history.pushState) return;

    var main = document.querySelector('.catalog-main');
    var menu = document.querySelector('.product-menu');
    if (!main || !menu) return;

    function isSameOrigin(url) {
        var a = document.createElement('a');
        a.href = url;
        return a.protocol === window.location.protocol && a.host === window.location.host;
    }

    function swapFromHtml(html, url, push) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var newMain = doc.querySelector('.catalog-main');
        var newMenu = doc.querySelector('.product-menu');
        if (!newMain || !newMenu) {
            window.location.href = url;
            return;
        }
        main.innerHTML = newMain.innerHTML;
        var nextUrl = new URL(url, window.location.href);
        if (!nextUrl.searchParams.has('page')) {
            menu.innerHTML = newMenu.innerHTML;
        }
        if (push) {
            history.pushState({catalogAjax: true}, '', url);
        }
        bind();
    }

    function navigate(url, push) {
        if (!isSameOrigin(url)) {
            window.location.href = url;
            return;
        }
        main.style.opacity = '0.6';
        fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.text();
        }).then(function (html) {
            swapFromHtml(html, url, push);
        }).catch(function () {
            window.location.href = url;
        }).then(function () {
            main.style.opacity = '';
        }, function () {
            main.style.opacity = '';
        });
    }

    function bind() {
        var links = document.querySelectorAll('.product-menu a, .catalog-switch a, .catalog-pagination a');
        for (var i = 0; i < links.length; i++) {
            if (links[i].getAttribute('data-ajax-bound') === '1') continue;
            links[i].setAttribute('data-ajax-bound', '1');
            links[i].addEventListener('click', function (e) {
                if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                var url = this.href;
                if (!url || !isSameOrigin(url)) return;
                e.preventDefault();
                navigate(url, true);
            });
        }

        var form = menu.querySelector('form.search-form');
        if (form && form.getAttribute('data-ajax-bound') !== '1') {
            form.setAttribute('data-ajax-bound', '1');
            form.addEventListener('submit', function (e) {
                if (e.defaultPrevented) return;
                e.preventDefault();
                var action = form.getAttribute('action') || window.location.href;
                var params = [];
                var elements = form.elements;
                for (var i = 0; i < elements.length; i++) {
                    var el = elements[i];
                    if (!el.name || el.disabled) continue;
                    if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) continue;
                    if (el.type === 'submit' || el.type === 'button' || el.type === 'image') continue;
                    params.push(encodeURIComponent(el.name) + '=' + encodeURIComponent(el.value));
                }
                var query = params.join('&');
                var url = action;
                if (query) {
                    url += (action.indexOf('?') === -1 ? '?' : '&') + query;
                }
                navigate(url, true);
            });
        }
    }

    window.addEventListener('popstate', function () {
        navigate(window.location.href, false);
    });

    bind();
})();
</script>
@endsection
