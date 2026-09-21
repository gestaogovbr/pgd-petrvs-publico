<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TODO(release): esta migration usa o prefixo 9999_12_31_* PROPOSITALMENTE para
 * rodar SEMPRE por último (apos as migrations versionX_Y_Z existentes), evitando
 * conflito de ordenacao enquanto a migration de release do PE nao existe. Na release,
 * renomear para a data correta (entre a versionX_Y_(N-1) e a versionX_Y_N do bump do PE)
 * e remover o sufixo _TODO_reordenar_release do nome do arquivo.
 *
 * #2499: Situação da Entrega (ciclo de vida) + histórico das transições.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->enum('situacao', ['INCLUIDO', 'EM_ANDAMENTO', 'PAUSADA', 'FINALIZADA'])
                ->default('INCLUIDO')
                ->after('homologado')
                ->comment('Situação principal da entrega no ciclo de vida (#2499 RN01)');

            $table->enum('situacao_anterior_finalizacao', ['EM_ANDAMENTO', 'PAUSADA'])
                ->nullable()
                ->after('situacao')
                ->comment('Situação imediatamente anterior à finalização, para cancelamento (#2499 RN57/RN63-64)');

            $table->timestamp('iniciada_em')->nullable()->after('situacao_anterior_finalizacao')
                ->comment('Data/hora efetiva do início da entrega (#2499 RN46)');

            $table->timestamp('finalizada_em')->nullable()->after('iniciada_em')
                ->comment('Data/hora efetiva da finalização da entrega (#2499 RN58)');
        });

        Schema::table('status_justificativas', function (Blueprint $table) {
            $table->foreignUuid('plano_entrega_entrega_id')
                ->nullable()
                ->after('plano_entrega_id')
                ->constrained('planos_entregas_entregas')
                ->onDelete('restrict')
                ->onUpdate('cascade')
                ->comment('Entrega do Plano de Entregas à qual se refere o status');
        });

        // #2499: o histórico da Entrega usa a mesma tabela; o codigo passa a aceitar
        // também as situações da Entrega (EM_ANDAMENTO, PAUSADA, FINALIZADA). A inclusão
        // reusa o valor masculino INCLUIDO já existente (a exibição "Incluída" é do front).
        DB::statement("ALTER TABLE `status_justificativas` MODIFY `codigo`
            ENUM('ATIVO','AVALIADO','CANCELADO','CONCLUIDO','HOMOLOGANDO','AGUARDANDO_ASSINATURA','INCLUIDO','INICIADO','EM_RECURSO','SUSPENSO','EM_ANDAMENTO','PAUSADA','FINALIZADA')
            NOT NULL COMMENT 'Status do artefato (plano de entregas, entrega, plano de trabalho, consolidação ou atividade)'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `status_justificativas` MODIFY `codigo`
            ENUM('ATIVO','AVALIADO','CANCELADO','CONCLUIDO','HOMOLOGANDO','AGUARDANDO_ASSINATURA','INCLUIDO','INICIADO','EM_RECURSO','SUSPENSO')
            NOT NULL COMMENT 'Status do artefato (plano de entregas, plano de trabalho, consolidação ou atividade)'");

        Schema::table('status_justificativas', function (Blueprint $table) {
            $table->dropForeign(['plano_entrega_entrega_id']);
            $table->dropColumn('plano_entrega_entrega_id');
        });

        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->dropColumn(['situacao', 'situacao_anterior_finalizacao', 'iniciada_em', 'finalizada_em']);
        });
    }
};
