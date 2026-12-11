<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2495: persiste a direção hierárquica da vinculação entre Entregas.
 *
 * A coluna `direcao` grava, no momento da criação do vínculo, a relação entre a
 * unidade da entrega vinculada (entrega_vinculada_id) e a unidade da entrega dona
 * (entrega_id): SUPERIOR, SUBORDINADA, MESMA_UNIDADE ou INDEFINIDA (sem relação
 * formal de hierarquia).
 *
 * O backfill deriva a direção da cadeia hierárquica formal atual (fn_obter_unidade_hierarquia).
 */
return new class extends Migration
{
    private const VALORES = 'SUPERIOR,SUBORDINADA,MESMA_UNIDADE,INDEFINIDA';

    public function up(): void
    {
        Schema::table('planos_entregas_entregas_vinculos', function (Blueprint $table) {
            $table->string('direcao', 20)
                ->nullable()
                ->after('entrega_vinculada_id')
                ->comment('Direção hierárquica da vinculação: SUPERIOR, SUBORDINADA, MESMA_UNIDADE ou INDEFINIDA');
        });

        // Backfill: deriva a direção pela cadeia hierárquica formal das unidades.
        // - vinculada é ascendente da dona  -> SUPERIOR
        // - vinculada é descendente da dona -> SUBORDINADA
        // - mesma unidade                   -> MESMA_UNIDADE
        // - sem relação formal              -> INDEFINIDA
        DB::statement(<<<'SQL'
            UPDATE planos_entregas_entregas_vinculos v
            JOIN planos_entregas_entregas dona ON dona.id = v.entrega_id
            JOIN planos_entregas_entregas vinculada ON vinculada.id = v.entrega_vinculada_id
            SET v.direcao = CASE
                WHEN dona.unidade_id = vinculada.unidade_id THEN 'MESMA_UNIDADE'
                WHEN fn_obter_unidade_hierarquia(dona.unidade_id) LIKE CONCAT(
                    fn_obter_unidade_hierarquia(vinculada.unidade_id), '%')
                    AND fn_obter_unidade_hierarquia(dona.unidade_id) <> fn_obter_unidade_hierarquia(vinculada.unidade_id)
                THEN 'SUPERIOR'
                WHEN fn_obter_unidade_hierarquia(vinculada.unidade_id) LIKE CONCAT(
                    fn_obter_unidade_hierarquia(dona.unidade_id), '%')
                THEN 'SUBORDINADA'
                ELSE 'INDEFINIDA'
            END
            WHERE v.direcao IS NULL
        SQL);

        Schema::table('planos_entregas_entregas_vinculos', function (Blueprint $table) {
            $table->index('direcao', 'idx_pee_vinc_direcao');
        });
    }

    public function down(): void
    {
        Schema::table('planos_entregas_entregas_vinculos', function (Blueprint $table) {
            $table->dropIndex('idx_pee_vinc_direcao');
            $table->dropColumn('direcao');
        });
    }
};
