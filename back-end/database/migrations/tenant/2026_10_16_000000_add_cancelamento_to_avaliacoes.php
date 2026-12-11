<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2498 RN63-68: cancelamento da avaliação do Plano de Entregas.
 *
 * A avaliação cancelada é preservada no histórico (não é removida), marcada
 * com data/hora, usuário responsável e justificativa do cancelamento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('avaliacoes', function (Blueprint $table) {
            $table->datetime('cancelada_em')
                ->nullable()
                ->after('data_recurso')
                ->comment('Data e hora do cancelamento da avaliação (RN68.IV)');

            $table->foreignUuid('cancelada_por_id')
                ->nullable()
                ->after('cancelada_em')
                ->constrained('usuarios')
                ->onDelete('set null')
                ->onUpdate('cascade')
                ->comment('Usuário responsável pelo cancelamento da avaliação (RN68.IV)');

            $table->text('justificativa_cancelamento')
                ->nullable()
                ->after('cancelada_por_id')
                ->comment('Justificativa apresentada para o cancelamento da avaliação (RN68.III)');
        });
    }

    public function down(): void
    {
        Schema::table('avaliacoes', function (Blueprint $table) {
            $table->dropForeign(['cancelada_por_id']);
            $table->dropColumn(['cancelada_em', 'cancelada_por_id', 'justificativa_cancelamento']);
        });
    }
};
