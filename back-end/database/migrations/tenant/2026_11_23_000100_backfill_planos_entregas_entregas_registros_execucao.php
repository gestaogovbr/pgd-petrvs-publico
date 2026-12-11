<?php

use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Migracao\MigradorRegistrosExecucao;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill aditivo e idempotente dos Registros de Execução a partir dos progressos legados;
 * rodar de novo conclui as entregas restantes.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(MigradorRegistrosExecucao::class)->migrar();
    }

    public function down(): void
    {
        // Sem reversão: a tabela é removida pela migration que a cria.
    }
};
