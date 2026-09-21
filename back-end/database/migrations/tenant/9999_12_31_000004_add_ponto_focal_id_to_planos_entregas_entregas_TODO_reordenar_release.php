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
            $table->foreignUuid('ponto_focal_id')
                ->nullable()
                ->after('unidade_id')
                ->constrained('usuarios')
                ->onDelete('set null')
                ->onUpdate('cascade')
                ->comment('Participante responsável (Ponto Focal) pela entrega');
        });
    }

    public function down(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->dropForeign(['ponto_focal_id']);
            $table->dropColumn('ponto_focal_id');
        });
    }
};
