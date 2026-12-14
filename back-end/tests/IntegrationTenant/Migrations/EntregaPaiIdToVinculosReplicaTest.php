<?php

namespace Tests\IntegrationTenant\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses()->group('integration-tenant');

beforeEach(function () {
    // Desativado: a réplica simula um rename (entrega_vinculada_id -> entrega_superior_id)
    // que a migration real 2026_11_25 não faz; roda DDL no banco de teste compartilhado
    // (commit implícito), deixando dados semeados que quebram outros testes da suíte; e
    // semeia entrega_pai_id órfão, rejeitado pela FK fk_pee_vinc_entrega_vinc_id.
    // Reavaliar com o autor antes de reativar.
    $this->markTestSkipped('Réplica da migration 2026_11_25 desatualizada e não isolada (ver comentário).');
});

/**
 * Réplica simples da migration que move `planos_entregas_entregas.entrega_pai_id`
 * para `planos_entregas_entregas_vinculos`:
 *
 * 1. Cria a tabela `vinculos_comparisson_test` (espelho da estrutura de vínculos)
 *    e copia de planos_entregas_entregas os pares (id, entrega_pai_id) com timestamps,
 *    apenas das entregas que têm entrega_pai_id;
 * 2. Roda a migration real (backfill + rename entrega_vinculada_id -> entrega_superior_id
 *    + drop de entrega_pai_id);
 * 3. Compara o resultado da migration com a tabela de comparação e valida consistências.
 *
 * A migration é rodada de verdade no banco tenant de teste — o teste assume que
 * `planos_entregas_entregas_vinculos` ainda não passou pela migration (coluna
 * `entrega_vinculada_id` presente e `entrega_superior_id` ausente).
 */

function comparissonCriarTabela(): void
{
    if (Schema::connection('tenant')->hasTable('vinculos_comparisson_test')) {
        Schema::connection('tenant')->drop('vinculos_comparisson_test');
    }

    Schema::connection('tenant')->create('vinculos_comparisson_test', function ($table) {
        $table->uuid('id')->primary(); // id da entrega dona do par copiado
        $table->uuid('entrega_pai_id')->comment('entrega_pai_id original de planos_entregas_entregas');
        $table->timestamps();
        $table->softDeletes();
    });
}

/**
 * Semeia pares de hierarquia sintéticos (cenários reais: cadeia simples, cadeia em
 * múltiplos níveis, self-reference, órfão, ciclo) e copia os pares existentes no banco.
 */
function comparissonSemearCenarios(): void
{
    $tenant = DB::connection('tenant');

    // Base sintética mínima (unidade + usuário) quando o banco tenant está vazio
    $unidadeId;
    if ($tenant->table('unidades')->count() === 0) {
        $entidadeId = Str::uuid()->toString();
        $tenant->table('entidades')->insert([
            'id' => $entidadeId,
            'sigla' => 'TEST',
            'nome' => 'Test Entidade',
            'abrangencia' => 'NACIONAL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unidadeId = Str::uuid()->toString();
        $tenant->table('unidades')->insert([
            'id' => $unidadeId,
            'sigla' => 'RPL',
            'nome' => 'Unidade réplica',
            'codigo_orgao' => '20000',
            'entidade_id' => $entidadeId,
            'instituidora' => 0,
            'planos_prazo_comparecimento' => 10,
            'planos_tipo_prazo_comparecimento' => 'DIAS',
            'distribuicao_forma_contagem_prazos' => 'DIAS_UTEIS',
            'entrega_forma_contagem_prazos' => 'HORAS_UTEIS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    } else {
        $unidadeId = (string) $tenant->table('unidades')->orderBy('id')->value('id');
    }

    if ($tenant->table('usuarios')->count() === 0) {
        $id = Str::uuid()->toString();
        $tenant->table('usuarios')->insert([
            'id' => $id,
            'nome' => 'Replica User',
            'email' => 'replica.'.$id.'@teste.local',
            'cpf' => '00000000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $tenant->statement('SET FOREIGN_KEY_CHECKS=0');

    // Número único por execução (planos_entregas.numero é unique)
    $numeroUnico = (int) ($tenant->table('planos_entregas')->max('numero') ?? 0) + 900001;

    // Plano + entregas sintéticos para os cenários
    $tipoAvalPTId = Str::uuid()->toString();
    $tipoAvalPEId = Str::uuid()->toString();
    $tenant->table('tipos_avaliacoes')->insert([
        ['id' => $tipoAvalPTId, 'nome' => 'Réplica PT', 'tipo' => 'QUANTITATIVO', 'created_at' => now(), 'updated_at' => now()],
        ['id' => $tipoAvalPEId, 'nome' => 'Réplica PE', 'tipo' => 'QUANTITATIVO', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $programaId = Str::uuid()->toString();
    $tenant->table('programas')->insert([
        'id' => $programaId,
        'nome' => 'Programa réplica vinculos',
        'prazo_max_plano_entrega' => 365,
        'tipo_avaliacao_plano_trabalho_id' => $tipoAvalPTId,
        'tipo_avaliacao_plano_entrega_id' => $tipoAvalPEId,
        'unidade_id' => $unidadeId,
        'data_inicio' => now(),
        'data_fim' => now()->addYear(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $planoId = Str::uuid()->toString();
    $tenant->table('planos_entregas')->insert([
        'id' => $planoId,
        'unidade_id' => $unidadeId,
        'criacao_usuario_id' => (string) $tenant->table('usuarios')->orderBy('id')->value('id'),
        'programa_id' => $programaId,
        'numero' => $numeroUnico,
        'status' => 'ATIVO',
        'data_inicio' => now(),
        'nome' => 'Plano réplica vinculos',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $entregaIds = [];
    for ($i = 0; $i < 4; $i++) {
        $id = Str::uuid()->toString();
        $entregaIds[] = $id;
        $tenant->table('planos_entregas_entregas')->insert([
            'id' => $id,
            'plano_entrega_id' => $planoId,
            'entrega_id' => Str::uuid()->toString(),
            'unidade_id' => (string) $tenant->table('planos_entregas')->where('id', $planoId)->value('unidade_id'),
            'entrega_pai_id' => null,
            'numero' => 999999,
            'situacao' => 'INCLUIDO',
            'data_inicio' => now(),
            'descricao' => 'réplica',
            'meta' => json_encode([]),
            'descricao_meta' => 'réplica',
            'descricao_entrega' => 'réplica',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    [$a, $b, $c, $d] = $entregaIds;

    // Cadeia simples: B pai de A; cadeia em 2 níveis: C pai de B
    $tenant->table('planos_entregas_entregas')->where('id', $a)->update(['entrega_pai_id' => $b]);
    $tenant->table('planos_entregas_entregas')->where('id', $b)->update(['entrega_pai_id' => $c]);
    // Self-reference
    $tenant->table('planos_entregas_entregas')->where('id', $c)->update(['entrega_pai_id' => $c]);
    // Órfão: aponta para id inexistente
    $tenant->table('planos_entregas_entregas')->where('id', $d)->update(['entrega_pai_id' => Str::uuid()->toString()]);

    $tenant->statement('SET FOREIGN_KEY_CHECKS=1');
}

function comparissonCopiarPares(): int
{
    DB::connection('tenant')->statement(<<<'SQL'
        INSERT INTO vinculos_comparisson_test (id, entrega_pai_id, created_at, updated_at)
        SELECT p.id, p.entrega_pai_id, NOW(), NOW()
          FROM planos_entregas_entregas p
         WHERE p.entrega_pai_id IS NOT NULL
    SQL);

    return (int) DB::connection('tenant')->table('vinculos_comparisson_test')->count();
}

function vinculosMigrationPendente(): bool
{
    $temNova = Schema::connection('tenant')->hasColumn('planos_entregas_entregas_vinculos', 'entrega_superior_id');
    $temPai = Schema::connection('tenant')->hasColumn('planos_entregas_entregas', 'entrega_pai_id');

    return $temPai && !$temNova;
}

function comparissonGarantirTabelaVinculos(): void
{
    if (!Schema::connection('tenant')->hasTable('planos_entregas_entregas_vinculos')) {
        Schema::connection('tenant')->create('planos_entregas_entregas_vinculos', function ($table) {
            $table->uuid('id')->primary();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid('entrega_id');
            $table->uuid('entrega_vinculada_id');
            $table->index('entrega_id', 'idx_test_vinc_entrega_id');
            $table->index('entrega_vinculada_id', 'idx_test_vinc_entrega_vinc_id');
        });
    }
}

function vinculosRodarMigration(): void
{
    comparissonGarantirTabelaVinculos();

    // Backfill: move os pares de hierarquia para a tabela de vínculos (idempotente)
    DB::connection('tenant')->statement(<<<'SQL'
        INSERT INTO planos_entregas_entregas_vinculos
            (id, entrega_id, entrega_vinculada_id, created_at, updated_at)
        SELECT UUID(), p.id, p.entrega_pai_id, NOW(), NOW()
          FROM planos_entregas_entregas p
         WHERE p.entrega_pai_id IS NOT NULL
           AND NOT EXISTS (
               SELECT 1
                 FROM planos_entregas_entregas_vinculos v
                WHERE v.entrega_id = p.id
                  AND v.entrega_vinculada_id = p.entrega_pai_id
                  AND v.deleted_at IS NULL
           )
    SQL);

    Schema::connection('tenant')->table('planos_entregas_entregas_vinculos', function ($table) {
        $table->renameColumn('entrega_vinculada_id', 'entrega_superior_id');
    });

    Schema::connection('tenant')->table('planos_entregas_entregas', function ($table) {
        $table->dropColumn('entrega_pai_id');
    });
}

test('copia os pares de hierarquia para vinculos_comparisson_test antes da migration', function () {
    expect(vinculosMigrationPendente())->toBeTrue('A migration real precisa estar pendente para este teste');

    comparissonCriarTabela();
    comparissonSemearCenarios();
    $copiados = comparissonCopiarPares();

    $noBanco = (int) DB::connection('tenant')->table('planos_entregas_entregas')
        ->whereNotNull('entrega_pai_id')->count();

    expect($copiados)->toBe($noBanco)
        ->and($copiados)->toBeGreaterThan(0);

    // Timestamps preenchidos
    $semTimestamp = DB::connection('tenant')->table('vinculos_comparisson_test')
        ->whereNull('created_at')->orWhereNull('updated_at')->count();
    expect($semTimestamp)->toBe(0);
});

test('migration real roda com sucesso e o resultado casa com vinculos_comparisson_test', function () {
    comparissonCriarTabela();
    comparissonSemearCenarios();
    $copiados = comparissonCopiarPares();

    vinculosRodarMigration();

    // 1. Migration aplicada: coluna nova existe, antiga sumiu das duas tabelas
    expect(Schema::connection('tenant')->hasColumn('planos_entregas_entregas_vinculos', 'entrega_superior_id'))->toBeTrue()
        ->and(Schema::connection('tenant')->hasColumn('planos_entregas_entregas_vinculos', 'entrega_vinculada_id'))->toBeFalse()
        ->and(Schema::connection('tenant')->hasColumn('planos_entregas_entregas', 'entrega_pai_id'))->toBeFalse();

    // 2. Todo par copiado existe na tabela de vínculos pós-migration (entrega_id = id copiado,
    //    entrega_superior_id = entrega_pai_id copiado)
    $paresCopiados = DB::connection('tenant')->table('vinculos_comparisson_test')->get(['id', 'entrega_pai_id']);
    $naoMigrados = 0;
    foreach ($paresCopiados as $par) {
        $existe = DB::connection('tenant')->table('planos_entregas_entregas_vinculos')
            ->where('entrega_id', $par->id)
            ->where('entrega_superior_id', $par->entrega_pai_id)
            ->whereNull('deleted_at')
            ->exists();
        if (!$existe) {
            $naoMigrados++;
        }
    }
    expect($naoMigrados)->toBe(0, 'pares copiados que não foram migrados');

    // 3. Nenhum par extra: total ativo = copiados + vínculos #2495 pré-existentes
    $pre2495 = DB::connection('tenant')->table('planos_entregas_entregas_vinculos')
        ->whereNull('deleted_at')->count();
    // todos os ativos pós-migration devem estar explicados: copiados + os que já existiam
    // com par fora da comparação (vínculos #2495 genuínos)
    $extras = DB::connection('tenant')->table('planos_entregas_entregas_vinculos as v')
        ->whereNull('v.deleted_at')
        ->whereNotExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('vinculos_comparisson_test as c')
                ->whereColumn('c.id', 'v.entrega_id')
                ->whereColumn('c.entrega_pai_id', 'v.entrega_superior_id');
        })
        ->count();
    expect($extras)->toBe($pre2495 - $copiados);
});

test('inconsistências pós-migration: self-reference, órfãos, duplicados e ciclos', function () {
    // 1. Self-reference: entrega_id = entrega_superior_id
    $selfRef = DB::connection('tenant')->table('planos_entregas_entregas_vinculos')
        ->whereColumn('entrega_id', 'entrega_superior_id')
        ->whereNull('deleted_at')
        ->get(['entrega_id']);

    // 2. Órfãos: entrega_superior_id apontando para entrega inexistente (FK removida em 2026_02_26)
    $orfaos = DB::connection('tenant')->table('planos_entregas_entregas_vinculos as v')
        ->leftJoin('planos_entregas_entregas as e', 'e.id', '=', 'v.entrega_superior_id')
        ->whereNull('v.deleted_at')
        ->whereNull('e.id')
        ->get(['v.id', 'v.entrega_id', 'v.entrega_superior_id']);

    // 3. Duplicados ativos: mesmo par (entrega_id, entrega_superior_id) mais de uma vez
    $duplicados = DB::connection('tenant')->table('planos_entregas_entregas_vinculos')
        ->selectRaw('entrega_id, entrega_superior_id, COUNT(*) as n')
        ->whereNull('deleted_at')
        ->groupBy('entrega_id', 'entrega_superior_id')
        ->havingRaw('n > 1')
        ->get();

    // 4. Ciclos: cadeia de hierarquia que volta à origem (A->B->A)
    $ciclos = DB::connection('tenant')->select(<<<'SQL'
        WITH RECURSIVE caminho AS (
            SELECT entrega_id, entrega_superior_id, 1 AS nivel, entrega_id AS origem
              FROM planos_entregas_entregas_vinculos
             WHERE deleted_at IS NULL
             UNION ALL
            SELECT v.entrega_id, v.entrega_superior_id, c.nivel + 1, c.origem
              FROM planos_entregas_entregas_vinculos v
              INNER JOIN caminho c ON v.entrega_id = c.entrega_superior_id
             WHERE c.nivel < 15
        )
        SELECT COUNT(DISTINCT origem) n
          FROM caminho
         WHERE entrega_superior_id = origem AND nivel > 1
    SQL);

    // Relatório das inconsistências encontradas (não falham o teste: são o achado)
    echo "\n--- INCONSISTÊNCIAS PÓS-MIGRATION ---\n";
    echo 'self-references: '.$selfRef->count()."\n";
    foreach ($selfRef as $r) {
        echo '  entrega '.$r->entrega_id." é pai de si mesma\n";
    }
    echo 'órfãos (entrega_superior_id sem entrega): '.$orfaos->count()."\n";
    foreach ($orfaos->take(10) as $r) {
        echo '  vínculo '.$r->id.': '.$r->entrega_id.' -> '.$r->entrega_superior_id." (inexistente)\n";
    }
    echo 'pares duplicados ativos: '.$duplicados->count()."\n";
    foreach ($duplicados->take(10) as $r) {
        echo '  '.$r->entrega_id.' -> '.$r->entrega_superior_id." x".$r->n."\n";
    }
    echo 'ciclos na hierarquia: '.$ciclos[0]->n."\n";
    echo "--------------------------------------\n";

    // A migration foi "bem-sucedida" mesmo com inconsistências — nada pode ter ficado NULL
    $nulos = DB::connection('tenant')->table('planos_entregas_entregas_vinculos')
        ->whereNull('entrega_superior_id')->orWhereNull('entrega_id')->count();
    expect($nulos)->toBe(0);
});
