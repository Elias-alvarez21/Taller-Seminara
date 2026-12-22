<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repuestos', function (Blueprint $table) {
            $table->string('linea')->nullable()->after('descripcion');
            $table->string('marca_vehiculo')->nullable()->after('linea');
            $table->string('modelo_vehiculo')->nullable()->after('marca_vehiculo');
            $table->string('marca_producto')->nullable()->after('modelo_vehiculo');
            $table->decimal('precio_lista', 12, 2)->nullable()->after('marca_producto');
        });
    }

    public function down(): void
    {
        Schema::table('repuestos', function (Blueprint $table) {
            $table->dropColumn([
                'linea',
                'marca_vehiculo',
                'modelo_vehiculo',
                'marca_producto',
                'precio_lista',
            ]);
        });
    }
};
