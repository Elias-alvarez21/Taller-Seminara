# Catalogo publico - filtro del dueno y busqueda

## Filtro por defecto (lista del dueno)

La home (`GET /`) muestra por defecto solo repuestos cuyo `codigo_articulo` comienza con los prefijos configurados en `config/catalogo.php`, clave `lista_dueno`.

Prefijos iniciales: `078, 072, 062, 074, 090, 058, 111, 141, 023, 021, 101`.

Para agregar o quitar prefijos, editar `config/catalogo.php` (solo el arreglo, sin tocar codigo).

## Ver todo el catalogo

Parametro GET: `ver_todo=1`.

- Sin `ver_todo=1`: se aplica el filtro de `lista_dueno`.
- Con `ver_todo=1`: se muestra todo el catalogo (sin filtro por prefijo).

El parametro se conserva en la busqueda y en la navegacion del sidebar (marca/linea) mediante links/hidden input.

Los toggles «Catálogo del dueño» y «Ver catálogo completo» aparecen junto al título «Consulta de repuestos». En pantallas angostas pasan debajo del título.

## Busqueda por codigo

La busqueda (`q`) acepta:
- codigo con prefijo normal (`078`)
- variante con cero extra (`0078`)
- codigo completo (`078-180942`)
- sufijo (`180942`)

La busqueda por descripcion sigue funcionando por FTS5.

## Sidebar

Con el filtro activo, las opciones de `marca_producto` y `linea` se calculan sobre el conjunto filtrado para no mostrar grupos que no tengan resultados dentro del catalogo del dueno.
