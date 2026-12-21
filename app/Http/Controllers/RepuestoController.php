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
        $repuestos = array();

        if ($q !== '') {
            $match = $this->buildFtsMatch($q);
            if ($match !== '') {
                $repuestos = DB::select(
                    'SELECT r.id, r.proveedor, r.codigo_articulo, r.descripcion, r.precio_costo, r.rubro, r.ubicacion '
                    . 'FROM repuestos_fts '
                    . 'INNER JOIN repuestos r ON r.id = repuestos_fts.rowid '
                    . 'WHERE repuestos_fts MATCH ? '
                    . 'ORDER BY rank '
                    . 'LIMIT 100',
                    array($match)
                );
            }
        }

        return view('home', array(
            'q' => $q,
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
