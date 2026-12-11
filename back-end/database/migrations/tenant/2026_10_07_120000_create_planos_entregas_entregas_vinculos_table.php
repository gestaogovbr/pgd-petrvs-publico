<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2495: vínculo entre uma Entrega e outra Entrega de unidade superior/subordinada.
 *
 * A direção (superior/subordinada) NÃO é persistida: é derivada da hierarquia de
 * unidades no momento da leitura. Assim, o vínculo é mantido para registro mesmo que
 * o plano da entrega vinculada deixe de estar "Em execução" (RN43/RN44).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planos_entregas_entregas_vinculos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();
            $table->softDeletes();

            $table->uuid('entrega_id')
                ->comment('Entrega "dona" do vínculo (planos_entregas_entregas)');
            $table->uuid('entrega_vinculada_id')
                ->comment('Entrega vinculada, de unidade superior ou subordinada (planos_entregas_entregas)');

            $table->foreign('entrega_id', 'fk_pee_vinc_entrega_id')
                ->references('id')->on('planos_entregas_entregas')
                ->onDelete('restrict')->onUpdate('cascade');
            $table->foreign('entrega_vinculada_id', 'fk_pee_vinc_entrega_vinc_id')
                ->references('id')->on('planos_entregas_entregas')
                ->onDelete('restrict')->onUpdate('cascade');

            $table->index('entrega_id', 'idx_pee_vinc_entrega_id');
            $table->index('entrega_vinculada_id', 'idx_pee_vinc_entrega_vinc_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planos_entregas_entregas_vinculos');
    }
};
