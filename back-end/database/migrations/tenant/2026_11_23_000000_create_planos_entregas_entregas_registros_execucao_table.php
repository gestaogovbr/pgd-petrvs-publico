<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registros de Execução individuais da Entrega (v2):
 * um registro por período informado, com valores realizados que podem ser
 * negativos (ajustes/correções de período anterior).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planos_entregas_entregas_registros_execucao', function (Blueprint $table) {
            // Configurações:
            $table->uuid('id');
            $table->primary('id');
            $table->timestamps();
            $table->softDeletes();
            // Campos:
            $table->date('periodo_inicio')->comment("Data inicial do período do registro");
            $table->date('periodo_fim')->comment("Data final do período do registro");
            $table->decimal('realizado_periodo', 12, 2)->comment("Valor realizado no período (aceita negativo)");
            $table->decimal('acumulado', 12, 2)->comment("Valor acumulado até o período (aceita negativo)");
            $table->text('detalhamento')->nullable()->comment("Detalhamento do que foi realizado no período");
            // Chaves estrangeiras:
            $table->foreignUuid('usuario_id')
                ->constrained()
                ->onDelete('restrict')
                ->onUpdate('cascade')
                ->comment("Usuário responsável pelo registro");

            $table->uuid('plano_entrega_entrega_id')
                ->comment("Entrega do Plano de Entregas à qual este registro está vinculado");

            $table->foreign('plano_entrega_entrega_id', 'fk_entrega_registro_execucao')
                ->references('id')
                ->on('planos_entregas_entregas')
                ->onDelete('restrict')
                ->onUpdate('cascade');

            // Índices:
            $table->index(['plano_entrega_entrega_id', 'periodo_fim'], 'idx_entrega_registro_execucao_periodo_fim');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planos_entregas_entregas_registros_execucao');
    }
};
