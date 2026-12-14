<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('criancas', fn (Blueprint $table) => $table->longText('dados_importacao')->nullable());
    }

    public function down(): void
    {
        Schema::table('criancas', fn (Blueprint $table) => $table->dropColumn('dados_importacao'));
    }
};
