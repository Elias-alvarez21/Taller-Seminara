<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repuestos', function (Blueprint $table) {
            $table->id();
            $table->string('proveedor');
            $table->string('codigo_articulo');
            $table->string('descripcion')->nullable();
            $table->decimal('precio_costo', 12, 2)->default(0);
            $table->string('rubro')->nullable();
            $table->string('ubicacion')->nullable();
            $table->timestamps();

            $table->unique(['proveedor', 'codigo_articulo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repuestos');
    }
};
