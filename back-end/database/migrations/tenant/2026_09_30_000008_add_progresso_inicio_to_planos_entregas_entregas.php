<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2486 RN24-C: progresso acumulado ao início do plano de entregas, na mesma
 * unidade da meta (JSON EntregaValor: quantitativo|porcentagem). Campo próprio
 * para não colidir com `realizado` (que reflete o último registro de execução).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->longText('progresso_inicio')
                ->nullable()
                ->after('realizado')
                ->comment('Progresso acumulado ao início do plano (mesma unidade da meta)');
        });
    }

    public function down(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->dropColumn('progresso_inicio');
        });
    }
};
