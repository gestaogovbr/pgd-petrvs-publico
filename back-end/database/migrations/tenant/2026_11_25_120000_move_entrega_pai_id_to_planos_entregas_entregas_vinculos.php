<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Move as relações de hierarquia `planos_entregas_entregas.entrega_pai_id` para a
 * tabela `planos_entregas_entregas_vinculos` (#2495).
 *
 * Direção persistida no backfill: entrega_id = Entrega filha, entrega_vinculada_id =
 * Entrega pai (unidade superior). Idempotente: vinculos já existentes (inclusive os
 * do #2495) são preservados e pares duplicados não são reinseridos.
 *
 * ATENÇÃO: o código que ainda lê `entrega_pai_id` (model, repositories, services e
 * factory) precisa ser migrado junto, senão queries com a coluna explícita falham
 * com "Unknown column 1054" após o drop.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO planos_entregas_entregas_vinculos
                (id, entrega_id, entrega_vinculada_id, created_at, updated_at)
            SELECT UUID(), p.id, p.entrega_pai_id, NOW(), NOW()
              FROM planos_entregas_entregas p
             WHERE p.entrega_pai_id IS NOT NULL
               AND NOT EXISTS (
                   SELECT 1
                     FROM planos_entregas_entregas_vinculos v
                    WHERE v.entrega_id = p.id
                      AND v.entrega_vinculada_id = p.entrega_pai_id
                      AND v.deleted_at IS NULL
               )
        SQL);

        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->dropColumn('entrega_pai_id');
        });
    }

    public function down(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->uuid('entrega_pai_id')->nullable();
            $table->index('entrega_pai_id', 'planos_entregas_entregas_entrega_pai_id_foreign');
        });

        // Os dados NÃO são restaurados: a tabela de vínculos também contém vínculos do
        // #2495 (não hierárquicos) e não há como distingui-los sem uma coluna de origem.
    }
};
