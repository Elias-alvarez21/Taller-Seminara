<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('repuestos_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('etiqueta', 128)->nullable();
            $table->unsignedInteger('items_count')->default(0);
            $table->timestamps();
        });

        Schema::create('repuestos_snapshot_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('snapshot_id')->constrained('repuestos_snapshots')->cascadeOnDelete();
            $table->string('proveedor');
            $table->string('codigo_articulo');
            $table->string('descripcion')->nullable();
            $table->decimal('precio_costo', 12, 2)->default(0);
            $table->string('rubro')->nullable();
            $table->string('ubicacion')->nullable();
            $table->string('linea')->nullable();
            $table->string('marca_vehiculo')->nullable();
            $table->string('modelo_vehiculo')->nullable();
            $table->string('marca_producto')->nullable();
            $table->decimal('precio_lista', 12, 2)->nullable();
            $table->string('estado', 32)->default('Disponible');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index(array('snapshot_id', 'proveedor', 'codigo_articulo'), 'snapshot_items_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repuestos_snapshot_items');
        Schema::dropIfExists('repuestos_snapshots');
    }
};
