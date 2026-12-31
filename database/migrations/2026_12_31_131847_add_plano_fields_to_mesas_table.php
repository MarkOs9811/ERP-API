<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mesas', function (Blueprint $table) {
            $table->integer('pos_x')->default(20);
            $table->integer('pos_y')->default(20);
            $table->integer('ancho')->default(220);
            $table->integer('alto')->default(190);
            $table->string('forma', 20)->default('rectangular');
        });
    }

    public function down(): void
    {
        Schema::table('mesas', function (Blueprint $table) {
            $table->dropColumn(['pos_x', 'pos_y', 'ancho', 'alto', 'forma']);
        });
    }
};
