<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índice de limpeza de sessões no banco central.
 *
 * A tabela `sessions` usada é a do banco PRINCIPAL (central):
 * SESSION_CONNECTION=mysql resolve a conexão central no registro do driver
 * custom-database (TenancySessionServiceProvider), e o SessionManager cacheia
 * o driver na primeira resolução — a troca de conexão na inicialização de
 * tenant (DatabaseTenancyBootstrapper) não afeta a conexão já embutida no
 * TenantSessionHandler. Sessões de todos os tenants convivem nesta tabela,
 * identificadas pela coluna tenant_id.
 *
 * Cobre a limpeza de sessões gerada pelo DatabaseSessionHandler::gc() via
 * TenantSessionHandler (injeta tenant_id na query), executada pela loteria
 * a cada request:
 *   DELETE FROM sessions WHERE tenant_id = ? AND last_activity <= ?
 */
return new class extends Migration
{
    private const TABELA = 'sessions';
    private const INDICE = 'idx_sessions_tenant_last_activity';

    public function up(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if ($this->existeIndice()) {
            return;
        }

        Schema::table(self::TABELA, function (Blueprint $table) {
            $table->index(['tenant_id', 'last_activity'], self::INDICE);
        });
    }

    public function down(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (!$this->existeIndice()) {
            return;
        }

        Schema::table(self::TABELA, function (Blueprint $table) {
            $table->dropIndex(self::INDICE);
        });
    }

    private function existeIndice(): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', self::TABELA)
            ->where('INDEX_NAME', self::INDICE)
            ->exists();
    }
};
