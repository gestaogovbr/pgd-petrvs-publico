<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
