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
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->boolean('iniciar_automaticamente')
                ->default(false)
                ->after('data_fim')
                ->comment('Se a entrega deve ser iniciada automaticamente na data prevista');

            $table->boolean('repeticao_ativa')
                ->default(false)
                ->after('descricao_meta')
                ->comment('Se a meta deve ser repetida periodicamente');

            $table->unsignedInteger('repeticao_valor')
                ->nullable()
                ->after('repeticao_ativa')
                ->comment('Valor numérico do intervalo de repetição da meta');

            $table->string('repeticao_unidade', 10)
                ->nullable()
                ->after('repeticao_valor')
                ->comment('Unidade de medida da repetição: DIA, SEMANA ou MES');
        });
    }

    public function down(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->dropColumn([
                'iniciar_automaticamente',
                'repeticao_ativa',
                'repeticao_valor',
                'repeticao_unidade',
            ]);
        });
    }
};
