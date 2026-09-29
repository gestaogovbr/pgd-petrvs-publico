<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2461 RN28-RN31 (pe-v2) / RN18-RN21 (ciclo-de-vida): Pendência de Ciência.
 *
 * Quando um Plano de Entregas Em Execução é editado, a chefia titular/substituta da
 * unidade imediatamente superior recebe uma pendência para dar ciência (apenas
 * informativa) da alteração. Cada ciência aponta para o registro de auditoria
 * (audits.id) da edição. O estado pendente/registrada é derivado de `data_ciencia`.
 *
 * TODO(release): prefixo 9999_12_31_* PROPOSITAL para rodar por último (após as
 * migrations versionX_Y_Z). Na release, renomear para a data correta e remover o
 * sufixo _TODO_reordenar_release.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planos_entregas_ciencias', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();
            $table->softDeletes();

            $table->foreignUuid('plano_entrega_id')
                ->constrained('planos_entregas')
                ->onDelete('cascade')
                ->onUpdate('cascade')
                ->comment('Plano de Entregas cuja edição gerou a pendência de ciência');

            $table->unsignedBigInteger('audit_id')
                ->comment('Registro de auditoria (audits.id) da edição que originou a ciência');

            $table->foreignUuid('unidade_id')
                ->constrained('unidades')
                ->onDelete('cascade')
                ->onUpdate('cascade')
                ->comment('Unidade imediatamente superior à executora, alvo da ciência');

            $table->foreignUuid('usuario_ciente_id')
                ->nullable()
                ->constrained('usuarios')
                ->onDelete('set null')
                ->onUpdate('cascade')
                ->comment('Chefia que registrou a ciência (null enquanto pendente)');

            $table->datetime('data_ciencia')
                ->nullable()
                ->comment('Data/hora do registro da ciência (null enquanto pendente)');

            $table->foreign('audit_id')
                ->references('id')->on('audits')
                ->onDelete('cascade')
                ->onUpdate('cascade');

            $table->index(['unidade_id', 'data_ciencia'], 'pe_ciencias_unidade_pendente_idx');
            $table->index('plano_entrega_id', 'pe_ciencias_plano_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planos_entregas_ciencias');
    }
};
