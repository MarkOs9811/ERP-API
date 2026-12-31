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
        Schema::create('mesas', function (Blueprint $table) {
            $table->id();
            $table->integer('numero');
            $table->integer('piso');
            $table->integer('capacidad');
            $table->integer('pos_x')->default(20);
            $table->integer('pos_y')->default(20);
            $table->integer('ancho')->default(220);
            $table->integer('alto')->default(190);
            $table->string('forma', 20)->default('rectangular');
            $table->char('estado', 1)->default('1');
            $table->timestamps();
           
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mesas');
    }
};
