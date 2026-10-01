<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TODO(release): esta migration usa o prefixo 9999_12_31_* PROPOSITALMENTE para
 * rodar SEMPRE por último (apos as migrations versionX_Y_Z existentes), evitando
 * conflito de ordenacao enquanto a migration de release do PE nao existe. Na release,
 * renomear para a data correta (entre a versionX_Y_(N-1) e a versionX_Y_N do bump do PE)
 * e remover o sufixo _TODO_reordenar_release do nome do arquivo.
 *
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
