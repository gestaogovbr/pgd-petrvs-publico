<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2461: matriz de contribuições dos participantes definida pela chefia no Plano de
 * Entregas (Entrega × Participante → percentual planejado). Referência prévia e
 * opcional para a criação de Planos de Trabalho, totalmente desacoplada deles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planos_entregas_contribuicoes', function (Blueprint $table) {
            $table->uuid('id');
            $table->primary('id');
            $table->timestamps();
            $table->softDeletes();

            $table->decimal('percentual', 6, 2)->comment('Percentual de contribuição planejado do participante na entrega (>= 0, pode ultrapassar 100)');

            $table->foreignUuid('plano_entrega_id')->constrained('planos_entregas')->onDelete('cascade')->onUpdate('cascade')->comment('Plano de Entregas ao qual a contribuição pertence');
            $table->foreignUuid('plano_entrega_entrega_id')->constrained('planos_entregas_entregas')->onDelete('cascade')->onUpdate('cascade')->comment('Entrega do Plano de Entregas');
            $table->foreignUuid('usuario_id')->constrained('usuarios')->onDelete('cascade')->onUpdate('cascade')->comment('Participante ao qual o percentual se refere');

            $table->unique(['plano_entrega_entrega_id', 'usuario_id'], 'uq_contribuicao_entrega_usuario');
            $table->index('plano_entrega_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planos_entregas_contribuicoes');
    }
};
