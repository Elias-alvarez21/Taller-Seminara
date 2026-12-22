<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RepuestoController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $producto = trim((string) $request->query('producto', ''));
        $lineaSeleccionada = trim((string) $request->query('linea', ''));
        $lineaAbierta = trim((string) $request->query('linea_abierta', ''));
        $productosPorLinea = DB::table('repuestos')
            ->select('linea', 'marca_producto')
            ->whereNotNull('marca_producto')
            ->where('marca_producto', '<>', '')
            ->distinct()
            ->orderBy('linea')
            ->orderBy('marca_producto')
            ->get()
            ->groupBy(function ($row) {
                return $row->linea !== null && $row->linea !== '' ? $row->linea : 'Sin linea';
            });
        $repuestos = array();

        if ($q !== '' || $producto !== '') {
            $bindings = array();
            $where = array();
            if ($q !== '') {
            $match = $this->buildFtsMatch($q);
            if ($match !== '') {
                    $where[] = 'repuestos_fts MATCH ?';
                    $bindings[] = $match;
                }
            }
            if ($producto !== '-' && $producto !== '') {
                $where[] = 'r.marca_producto = ?';
                $bindings[] = $producto;
            }
            if ($producto === '-' && $lineaSeleccionada !== '') {
                $where[] = 'r.linea = ?';
                $bindings[] = $lineaSeleccionada;
            }
            if (count($where) > 0) {
                $from = $q !== ''
                    ? 'FROM repuestos_fts INNER JOIN repuestos r ON r.id = repuestos_fts.rowid '
                    : 'FROM repuestos r ';
                $repuestos = DB::select(
                    'SELECT r.id, r.proveedor, r.codigo_articulo, r.descripcion, r.precio_costo, r.rubro, r.ubicacion '
                    . $from
                    . 'WHERE ' . implode(' AND ', $where) . ' '
                    . 'ORDER BY ' . ($q !== '' ? 'rank' : 'r.codigo_articulo') . ' LIMIT 100',
                    $bindings
                );
            }
        }

        return view('home', array(
            'q' => $q,
            'producto' => $producto,
            'lineaSeleccionada' => $lineaSeleccionada,
            'lineaAbierta' => $lineaAbierta,
            'productosPorLinea' => $productosPorLinea,
            'repuestos' => $repuestos,
        ));
    }

    private function buildFtsMatch(string $q): string
    {
        $parts = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array();

        foreach ($parts as $part) {
            $clean = preg_replace('/[^\p{L}\p{N}_-]+/u', '', $part);
            if ($clean !== null && $clean !== '') {
                $tokens[] = $clean . '*';
            }
        }

        return implode(' ', $tokens);
    }
}
