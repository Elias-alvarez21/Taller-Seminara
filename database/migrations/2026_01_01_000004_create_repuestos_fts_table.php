<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "CREATE VIRTUAL TABLE repuestos_fts USING fts5(" .
            "proveedor, codigo_articulo, descripcion, rubro, " .
            "content='repuestos', content_rowid='id'" .
            ")"
        );

        DB::statement(
            "CREATE TRIGGER repuestos_ai AFTER INSERT ON repuestos BEGIN " .
            "INSERT INTO repuestos_fts(rowid, proveedor, codigo_articulo, descripcion, rubro) " .
            "VALUES (new.id, new.proveedor, new.codigo_articulo, coalesce(new.descripcion, ''), coalesce(new.rubro, '')); " .
            "END"
        );

        DB::statement(
            "CREATE TRIGGER repuestos_ad AFTER DELETE ON repuestos BEGIN " .
            "INSERT INTO repuestos_fts(repuestos_fts, rowid, proveedor, codigo_articulo, descripcion, rubro) " .
            "VALUES ('delete', old.id, old.proveedor, old.codigo_articulo, coalesce(old.descripcion, ''), coalesce(old.rubro, '')); " .
            "END"
        );

        DB::statement(
            "CREATE TRIGGER repuestos_au AFTER UPDATE ON repuestos BEGIN " .
            "INSERT INTO repuestos_fts(repuestos_fts, rowid, proveedor, codigo_articulo, descripcion, rubro) " .
            "VALUES ('delete', old.id, old.proveedor, old.codigo_articulo, coalesce(old.descripcion, ''), coalesce(old.rubro, '')); " .
            "INSERT INTO repuestos_fts(rowid, proveedor, codigo_articulo, descripcion, rubro) " .
            "VALUES (new.id, new.proveedor, new.codigo_articulo, coalesce(new.descripcion, ''), coalesce(new.rubro, '')); " .
            "END"
        );
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS repuestos_au');
        DB::statement('DROP TRIGGER IF EXISTS repuestos_ad');
        DB::statement('DROP TRIGGER IF EXISTS repuestos_ai');
        DB::statement('DROP TABLE IF EXISTS repuestos_fts');
    }
};
