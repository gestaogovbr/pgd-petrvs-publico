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
 * Pares órfãos (entrega_pai_id apontando para entrega inexistente) não são migrados,
 * pois violariam a FK fk_pee_vinc_entrega_vinc_id. Todos os pares, inclusive os órfãos,
 * ficam em `_backup_entrega_pai_id`, usado pelo down() para restaurar a coluna.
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
            CREATE TABLE IF NOT EXISTS _backup_entrega_pai_id AS
            SELECT p.id, p.entrega_pai_id
              FROM planos_entregas_entregas p
             WHERE p.entrega_pai_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            INSERT INTO planos_entregas_entregas_vinculos
                (id, entrega_id, entrega_vinculada_id, created_at, updated_at)
            SELECT UUID(), p.id, p.entrega_pai_id, NOW(), NOW()
              FROM planos_entregas_entregas p
             INNER JOIN planos_entregas_entregas pai ON pai.id = p.entrega_pai_id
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

        // Os vínculos inseridos pelo backfill NÃO são removidos: a tabela de vínculos também
        // contém vínculos do #2495 e não há como distingui-los sem uma coluna de origem.
        if (!Schema::hasTable('_backup_entrega_pai_id')) {
            return;
        }

        DB::statement(<<<'SQL'
            UPDATE planos_entregas_entregas p
              JOIN _backup_entrega_pai_id bk ON bk.id = p.id
               SET p.entrega_pai_id = bk.entrega_pai_id
        SQL);

        Schema::drop('_backup_entrega_pai_id');
    }
};
