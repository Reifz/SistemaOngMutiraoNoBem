<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matriculas', function (Blueprint $table) {
            $table->string('origem', 30)->nullable();
        });
        Schema::table('responsaveis', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('telefone')->nullable()->change();
            foreach (['consentimento_lgpd', 'tem_cadastro_unico', 'recebe_transferencia_renda', 'recebe_bpc', 'desempregado'] as $column) {
                $table->boolean($column)->nullable()->default(null)->change();
            }
        });
        Schema::table('criancas', function (Blueprint $table) {
            foreach (['esta_na_escola', 'possui_deficiencia'] as $column) {
                $table->boolean($column)->nullable()->default(null)->change();
            }
        });
        Schema::table('familiares', function (Blueprint $table) {
            foreach (['estuda', 'inserido_cca'] as $column) {
                $table->boolean($column)->nullable()->default(null)->change();
            }
            $table->decimal('renda', 10, 2)->nullable()->default(null)->change();
        });
        Schema::table('inscricoes', function (Blueprint $table) {
            $table->boolean('consentimento_lgpd')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('matriculas', fn (Blueprint $table) => $table->dropColumn('origem'));
        // Keep nullable fields: imported unknown values cannot safely become invented data.
    }
};
