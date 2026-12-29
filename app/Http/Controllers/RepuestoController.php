<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class RepuestoController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $producto = trim((string) $request->query('producto', ''));
        $lineaSeleccionada = trim((string) $request->query('linea', ''));
        $lineaAbierta = trim((string) $request->query('linea_abierta', ''));
        $verTodo = $request->query('ver_todo') === '1';
        if ($q !== '' && ($producto !== '' || $lineaSeleccionada !== '') && !$request->has('q')) {
            // Clicking sidebar brand or line when search is active clears q.
            $q = '';
        }
        if ($q !== '') {
            $producto = '';
            $lineaSeleccionada = '';
            $lineaAbierta = '';
        }
        $prefixes = $this->allowedPrefixes();
        $applyPrefixFilter = !$verTodo && count($prefixes) > 0;
        $prefixWhere = $this->prefixWhereClause($prefixes);

        $sidebarQuery = DB::table('repuestos')
            ->select('linea', 'marca_producto')
            ->whereNotNull('marca_producto')
            ->where('marca_producto', '<>', '');
        if ($applyPrefixFilter) {
            $sidebarQuery->whereRaw($prefixWhere['sql'], $prefixWhere['bindings']);
        }
        $productosPorLinea = $sidebarQuery
            ->distinct()
            ->orderBy('linea')
            ->orderBy('marca_producto')
            ->get()
            ->groupBy(function ($row) {
                return $row->linea !== null && $row->linea !== '' ? $row->linea : 'Sin linea';
            });
        $repuestos = new LengthAwarePaginator(array(), 0, 25, max(1, (int) $request->query('page', 1)), array(
            'path' => $request->url(),
            'query' => $request->query(),
        ));

        $showResults = $q !== '' || $producto !== '' || $applyPrefixFilter || $verTodo;
        if ($showResults) {
            $bindings = array();
            $where = array();
            $useFtsJoin = false;
            if ($q !== '') {
                $search = $this->buildSearchClause($q);
                if ($search['sql'] !== '') {
                    $where[] = $search['sql'];
                    $bindings = array_merge($bindings, $search['bindings']);
                    $useFtsJoin = $search['useFtsJoin'];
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
            if ($applyPrefixFilter) {
                $where[] = $prefixWhere['sql_prefixed'];
                $bindings = array_merge($bindings, $prefixWhere['bindings']);
            }
            if ($verTodo && count($where) === 0) {
                $where[] = '1 = 1';
            }
            if (count($where) > 0) {
                $from = $useFtsJoin
                    ? 'FROM repuestos_fts INNER JOIN repuestos r ON r.id = repuestos_fts.rowid '
                    : 'FROM repuestos r ';
                $fromSql = 'SELECT r.id, r.proveedor, r.codigo_articulo, r.descripcion, r.marca_vehiculo, r.modelo_vehiculo, r.precio_costo, r.rubro, r.ubicacion, r.estado '
                    . $from
                    . 'WHERE ' . implode(' AND ', $where);
                $order = $useFtsJoin ? 'rank, r.codigo_articulo, r.id' : 'r.codigo_articulo, r.id';
                $total = DB::selectOne('SELECT COUNT(*) AS aggregate FROM (' . $fromSql . ') AS catalog_results', $bindings)->aggregate;
                $page = max(1, (int) $request->query('page', 1));
                $rows = DB::select(
                    $fromSql . ' ORDER BY ' . $order . ' LIMIT 25 OFFSET ' . (($page - 1) * 25),
                    $bindings
                );
                $repuestos = new LengthAwarePaginator($rows, (int) $total, 25, $page, array(
                    'path' => $request->url(),
                    'query' => $request->query(),
                ));
            }
        }

        return view('home', array(
            'q' => $q,
            'producto' => $producto,
            'lineaSeleccionada' => $lineaSeleccionada,
            'lineaAbierta' => $lineaAbierta,
            'productosPorLinea' => $productosPorLinea,
            'repuestos' => $repuestos,
            'verTodo' => $verTodo,
            'showResults' => $showResults,
        ));
    }

    private function allowedPrefixes(): array
    {
        $prefixes = config('catalogo.lista_dueno', array());
        if (!is_array($prefixes)) {
            return array();
        }
        $clean = array();
        foreach ($prefixes as $prefix) {
            $value = trim((string) $prefix);
            if ($value !== '' && preg_match('/^[0-9]+$/', $value)) {
                $clean[] = $value;
            }
        }
        return array_values(array_unique($clean));
    }

    private function prefixWhereClause(array $prefixes): array
    {
        $parts = array();
        $bindings = array();
        foreach ($prefixes as $prefix) {
            $parts[] = 'codigo_articulo LIKE ?';
            $bindings[] = $prefix . '-%';
        }
        $sql = '(' . implode(' OR ', $parts) . ')';
        $partsPrefixed = array();
        foreach ($prefixes as $prefix) {
            $partsPrefixed[] = 'r.codigo_articulo LIKE ?';
        }
        return array(
            'sql' => $sql,
            'sql_prefixed' => '(' . implode(' OR ', $partsPrefixed) . ')',
            'bindings' => $bindings,
        );
    }

    private function buildFtsMatch(string $q): string
    {
        $parts = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array();

        foreach ($parts as $part) {
            $clean = preg_replace('/[^\p{L}\p{N}_-]+/u', '', $part);
            if ($clean !== null && $clean !== '') {
                // Quote token to avoid FTS5 operators (-, etc.) breaking the query.
                $tokens[] = '"' . str_replace('"', '""', $clean) . '"*';
            }
        }

        return implode(' ', $tokens);
    }

    private function buildSearchClause(string $q): array
    {
        $hasComma = strpos($q, ',') !== false;
        $segments = explode(',', $q, 2);
        $codeInput = trim($segments[0]);
        $textInput = $hasComma ? trim($segments[1]) : '';
        $codeClauses = $this->buildCodeClauses($hasComma ? $codeInput : $q);
        if ($hasComma && $codeClauses && $textInput !== '') {
            $match = $this->buildFtsMatch($textInput);
            if ($match !== '') {
                $codeSql = array();
                $codeBindings = array();
                foreach ($codeClauses as $clause) {
                    $codeSql[] = $clause['sql'];
                    $codeBindings = array_merge($codeBindings, $clause['bindings']);
                }
                return array(
                    'sql' => '((' . implode(' OR ', $codeSql) . ') AND r.id IN (SELECT rowid FROM repuestos_fts WHERE repuestos_fts MATCH ?))',
                    'bindings' => array_merge($codeBindings, array($match)),
                    'useFtsJoin' => false,
                );
            }
        }
        if ($hasComma && $codeClauses) {
            $clauses = array();
            $bindings = array();
            foreach ($codeClauses as $clause) {
                $clauses[] = $clause['sql'];
                $bindings = array_merge($bindings, $clause['bindings']);
            }
            return array('sql' => '(' . implode(' OR ', $clauses) . ')', 'bindings' => $bindings, 'useFtsJoin' => false);
        }
        if ($hasComma && !$codeClauses) {
            $q = $textInput;
            $codeClauses = array();
        }
        $isCodeQuery = count($codeClauses) > 0 && preg_match('/^[0-9][0-9\-]*$/', trim($q));

        // For code-like queries use LIKE clauses only (FTS tokenization/hyphen semantics are unreliable for codes).
        if ($isCodeQuery) {
            $bindings = array();
            $clauses = array();
            foreach ($codeClauses as $clause) {
                $clauses[] = $clause['sql'];
                $bindings = array_merge($bindings, $clause['bindings']);
            }
            return array('sql' => '(' . implode(' OR ', $clauses) . ')', 'bindings' => $bindings, 'useFtsJoin' => false);
        }

        $match = $this->buildFtsMatch($q);
        $bindings = array();
        $clauses = array();
        if ($match !== '') {
            $clauses[] = 'repuestos_fts MATCH ?';
            $bindings[] = $match;
        }
        foreach ($codeClauses as $clause) {
            $clauses[] = $clause['sql'];
            $bindings = array_merge($bindings, $clause['bindings']);
        }

        if (count($clauses) === 0) {
            return array('sql' => '', 'bindings' => array(), 'useFtsJoin' => false);
        }

        $useFtsJoin = $match !== '' && count($codeClauses) === 0;
        if (!$useFtsJoin && $match !== '') {
            // Mixed case: use subselect to avoid MATCH outside FTS context.
            $clauses = array();
            $bindings = array();
            $clauses[] = 'r.id IN (SELECT rowid FROM repuestos_fts WHERE repuestos_fts MATCH ?)';
            $bindings[] = $match;
            foreach ($codeClauses as $clause) {
                $clauses[] = $clause['sql'];
                $bindings = array_merge($bindings, $clause['bindings']);
            }
        }

        return array('sql' => '(' . implode(' OR ', $clauses) . ')', 'bindings' => $bindings, 'useFtsJoin' => $useFtsJoin);
    }

    private function buildCodeClauses(string $q): array
    {
        $trimmed = trim($q);
        if ($trimmed === '' || !preg_match('/^[0-9][0-9\-]*$/', $trimmed)) {
            return array();
        }

        $clauses = array();
        $digits = preg_replace('/[^0-9]/', '', $trimmed);
        if ($digits === null || $digits === '') {
            return array();
        }

        $normalized = ltrim($digits, '0');
        if ($normalized === '') {
            $normalized = '0';
        }

        $clauses[] = array(
            'sql' => "REPLACE(r.codigo_articulo, '-', '') LIKE ?",
            'bindings' => array('%' . $normalized . '%'),
        );

        if ($normalized !== $digits) {
            $clauses[] = array(
                'sql' => "REPLACE(r.codigo_articulo, '-', '') LIKE ?",
                'bindings' => array('%' . $digits . '%'),
            );
        }

        $clauses[] = array(
            'sql' => 'r.codigo_articulo LIKE ?',
            'bindings' => array('%' . $trimmed . '%'),
        );

        return $clauses;
    }
}
