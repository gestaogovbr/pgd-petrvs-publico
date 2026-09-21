<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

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
        DB::statement("ALTER TABLE planos_entregas_entregas MODIFY homologado TINYINT NOT NULL DEFAULT 0 COMMENT 'Se a entrega foi ou não homologada'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE planos_entregas_entregas MODIFY homologado TINYINT NOT NULL COMMENT 'Se a entrega foi ou não homologada'");
    }
};
