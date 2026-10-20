<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Identificador amigável (numero) das Entregas do Plano de Entregas, gerado por
 * sequência (mesmo padrão de planos_entregas/planos_trabalhos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->integer('numero')->default(0)->after('id')
                ->comment('Número identificador da entrega (Gerado pelo sistema)');
        });

        Schema::table('sequences', function (Blueprint $table) {
            $table->integer('plano_entrega_entrega_numero')->default(0)
                ->comment('Sequência numérica das entregas do plano de entregas');
        });

        DB::unprepared('
            CREATE PROCEDURE sequence_plano_entrega_entrega_numero() BEGIN
                UPDATE sequences SET plano_entrega_entrega_numero = plano_entrega_entrega_numero + 1;
                SELECT plano_entrega_entrega_numero AS number FROM sequences;
            END
        ');

        // Numera as entregas já existentes de forma determinística (por criação).
        $ids = DB::table('planos_entregas_entregas')
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id');

        $numero = 0;
        foreach ($ids as $id) {
            $numero++;
            DB::table('planos_entregas_entregas')->where('id', $id)->update(['numero' => $numero]);
        }

        DB::statement('UPDATE sequences SET plano_entrega_entrega_numero = ?', [$numero]);
    }

    public function down(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS sequence_plano_entrega_entrega_numero');

        Schema::table('sequences', function (Blueprint $table) {
            $table->dropColumn('plano_entrega_entrega_numero');
        });

        Schema::table('planos_entregas_entregas', function (Blueprint $table) {
            $table->dropColumn('numero');
        });
    }
};
