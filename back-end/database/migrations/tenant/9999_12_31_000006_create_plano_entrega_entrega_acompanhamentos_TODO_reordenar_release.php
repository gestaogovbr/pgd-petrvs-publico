<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2461 RN45/RN46: Acompanhamento Especial de Entregas — marcação INDIVIDUAL
 * (por usuário) de Entregas do Plano de Entregas. Tabela-pivô usuário × entrega:
 * a existência de uma linha (não soft-deletada) indica que aquele usuário marcou
 * aquela Entrega para acompanhamento especial. Não é visível a outros usuários.
 *
 * TODO(release): usa o prefixo 9999_12_31_* PROPOSITALMENTE para rodar SEMPRE por
 * último enquanto a migration de release do PE não existe. Na release, renomear
 * para a data correta e remover o sufixo _TODO_reordenar_release.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plano_entrega_entrega_acompanhamentos', function (Blueprint $table) {
            $table->uuid('id');
            $table->primary('id');
            $table->timestamps();
            $table->softDeletes();

            $table->uuid('usuario_id')->comment('Usuário que marcou a Entrega para acompanhamento especial');
            $table->uuid('plano_entrega_entrega_id')->comment('Entrega marcada para acompanhamento especial');

            $table->foreign('usuario_id', 'peea_usuario_fk')
                ->references('id')->on('usuarios')
                ->onDelete('cascade')->onUpdate('cascade');

            $table->foreign('plano_entrega_entrega_id', 'peea_entrega_fk')
                ->references('id')->on('planos_entregas_entregas')
                ->onDelete('cascade')->onUpdate('cascade');

            $table->unique(['usuario_id', 'plano_entrega_entrega_id'], 'peea_usuario_entrega_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plano_entrega_entrega_acompanhamentos');
    }
};
