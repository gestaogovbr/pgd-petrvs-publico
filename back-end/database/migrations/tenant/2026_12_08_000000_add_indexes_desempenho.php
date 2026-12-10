<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índices de desempenho para as tabelas mais acessadas do sistema:
 *
 * - unidades_integrantes_atribuicoes: cobre o padrão dominante
 *   WHERE unidade_integrante_id = ? AND atribuicao = ? AND deleted_at IS NULL
 *   (EXISTS em relatórios, view_relatorio_unidades*, integração SIAPE),
 *   incluindo a forma semicorrelacionada executada por integrante de unidade.
 *
 * - planos_trabalhos_entregas: lookup direto por entrega vigente no JOIN
 *   ON pte.plano_entrega_entrega_id = pee.id AND pte.deleted_at IS NULL
 *   (padrão dominante nas consultas de esforço/relatórios).
 *
 * Nota: o índice de sessions (tenant_id, last_activity) fica em migração central
 * (database/migrations/), pois a tabela sessions usada é a do banco principal —
 * SESSION_CONNECTION=mysql resolve a conexão central no registro do driver
 * custom-database, e a troca de conexão na inicialização de tenant não a afeta.
 */
return new class extends Migration
{
    private const INDICES = [
        'unidades_integrantes_atribuicoes' => [
            'nome' => 'idx_uia_vinculo_atribuicao',
            'colunas' => ['unidade_integrante_id', 'atribuicao', 'deleted_at'],
        ],
        'planos_trabalhos_entregas' => [
            'nome' => 'idx_pte_plano_entrega_entrega_deleted',
            'colunas' => ['plano_entrega_entrega_id', 'deleted_at'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $tabela => $def) {
            if ($this->existeIndice($tabela, $def['nome'])) {
                continue;
            }

            Schema::table($tabela, function (Blueprint $table) use ($tabela, $def) {
                $table->index($def['colunas'], $def['nome']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabela => $def) {
            if (!$this->existeIndice($tabela, $def['nome'])) {
                continue;
            }

            Schema::table($tabela, function (Blueprint $table) use ($def) {
                $table->dropIndex($def['nome']);
            });
        }
    }

    private function existeIndice(string $tabela, string $nome): bool
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $tabela)
            ->where('INDEX_NAME', $nome)
            ->exists();
    }
};
