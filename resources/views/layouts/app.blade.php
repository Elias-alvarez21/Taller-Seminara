<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN" "http://www.w3.org/TR/html4/loose.dtd">
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=8">
    <title>@yield('title', 'Catalogo de Repuestos')</title>
    <link rel="stylesheet" type="text/css" href="{{ asset('css/app.css') }}">
</head>
<body>
    <table class="layout" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td class="header">
                <table width="100%" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td class="header-title">
                            <h1>Taller Seminara</h1>
                            <p class="header-sub">Consulta interna - Catalogo de Repuestos </p>
                        </td>
                        <td class="header-nav" align="right">
                            <a class="nav-link" href="{{ url('/') }}">Inicio</a>
                            <span class="nav-sep">|</span>
                            <a class="nav-link" href="{{ url('/admin') }}">Administracion</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="content">
                @yield('content')
            </td>
        </tr>
        <tr>
            <td class="footer">
                Catalogo interno. Precios sujetos a actualizacion.
            </td>
        </tr>
    </table>
</body>
</html>
