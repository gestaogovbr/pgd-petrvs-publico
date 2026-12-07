<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índice de cobertura para a agregação do esforço executado
 * (EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoPteJoinSql), que agrupa
 * as contribuições por plano_trabalho_entrega_id filtrando deleted_at/registrado_at
 * e lê consolidação e esforco_executado — tudo resolvido pelo índice, sem acessar a linha.
 */
return new class extends Migration
{
    private const TABELA = 'planos_trabalhos_consolidacoes_contribuicoes';
    private const INDICE = 'idx_ptcc_esforco_executado';
    private const INDICE_FK = 'fk_ptcc_entrega_id';

    public function up(): void
    {
        if (!$this->existeIndice(self::INDICE)) {
            Schema::table(self::TABELA, function (Blueprint $table) {
                $table->index(
                    ['plano_trabalho_entrega_id', 'deleted_at', 'registrado_at', 'plano_trabalho_consolidacao_id', 'esforco_executado'],
                    self::INDICE,
                );
            });
        }

        // MySQL e MariaDB descartam sozinhos o índice da FK quando ele foi criado
        // implicitamente; se foi criado explicitamente (ex.: por um down anterior),
        // ele permanece redundante — o composto já atende a FK.
        if ($this->existeIndice(self::INDICE_FK)) {
            Schema::table(self::TABELA, function (Blueprint $table) {
                $table->dropIndex(self::INDICE_FK);
            });
        }
    }

    public function down(): void
    {
        if (!$this->existeIndice(self::INDICE)) {
            return;
        }

        // O índice da FK não existe mais (descartado ao criar o composto, que também
        // a atende); recria-o antes, senão o DROP falha por violar a FK.
        if (!$this->existeIndice(self::INDICE_FK)) {
            Schema::table(self::TABELA, function (Blueprint $table) {
                $table->index('plano_trabalho_entrega_id', self::INDICE_FK);
            });
        }

        Schema::table(self::TABELA, function (Blueprint $table) {
            $table->dropIndex(self::INDICE);
        });
    }

    private function existeIndice(string $nome): bool
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', self::TABELA)
            ->where('INDEX_NAME', $nome)
            ->exists();
    }
};
