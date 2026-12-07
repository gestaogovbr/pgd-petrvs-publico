<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versão da tela em que o Plano de Entregas foi criado:
 * 1 = tela legada / registros existentes (default), 2 = API das telas v2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_entregas', function (Blueprint $table) {
            $table->unsignedTinyInteger('versao_tela')
                ->default(1)
                ->after('criacao_usuario_id')
                ->comment('Versão da tela em que o plano foi criado');
        });
    }

    public function down(): void
    {
        Schema::table('planos_entregas', function (Blueprint $table) {
            $table->dropColumn('versao_tela');
        });
    }
};
