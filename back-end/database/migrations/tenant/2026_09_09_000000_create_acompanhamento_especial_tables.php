<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acompanhamento_especial_categorias', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('usuario_id');
            $table->string('nome', 100);
            $table->string('cor', 16);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('usuario_id', 'acomp_esp_cat_usuario_fk')->references('id')->on('usuarios');
            $table->index(['usuario_id', 'nome']);
        });

        Schema::create('acompanhamento_especial_entregas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('usuario_id');
            $table->uuid('plano_entrega_entrega_id');
            $table->uuid('categoria_id')->nullable();
            $table->boolean('marcado')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('usuario_id', 'acomp_esp_ent_usuario_fk')->references('id')->on('usuarios');
            $table->foreign('plano_entrega_entrega_id', 'acomp_esp_ent_entrega_fk')->references('id')->on('planos_entregas_entregas');
            $table->foreign('categoria_id', 'acomp_esp_ent_categoria_fk')->references('id')->on('acompanhamento_especial_categorias')->nullOnDelete();
            $table->unique(['usuario_id', 'plano_entrega_entrega_id'], 'acomp_esp_user_entrega_unique');
            $table->index(['usuario_id', 'marcado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acompanhamento_especial_entregas');
        Schema::dropIfExists('acompanhamento_especial_categorias');
    }
};
