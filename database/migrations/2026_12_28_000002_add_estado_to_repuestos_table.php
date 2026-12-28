<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('repuestos', function (Blueprint $table): void {
            $table->string('estado', 32)->default('Disponible')->after('ubicacion');
        });
    }

    public function down(): void
    {
        Schema::table('repuestos', function (Blueprint $table): void {
            $table->dropColumn('estado');
        });
    }
};
