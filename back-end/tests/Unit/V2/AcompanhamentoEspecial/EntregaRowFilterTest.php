<?php

use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;
use App\V2\AcompanhamentoEspecial\Support\EntregaRowFilter;
use Tests\TestCase;

uses(TestCase::class);

function rowFiltroGrid(array $overrides = []): AcompanhamentoEspecialEntregaRowDTO
{
    $row = (object) array_merge([
        'id' => 'ent-1',
        'entrega_nome' => 'Relatório anual de entregas 2024',
        'unidade_id' => 'u1',
        'unidade_nome' => 'Unidade',
        'unidade_sigla' => 'UND',
        'demandante_hierarquia' => 'UI1 / DIR1',
        'data_inicio' => '2026-01-10',
        'data_fim' => '2026-12-31',
        'meta' => json_encode(['quantitativo' => 10]),
        'realizado' => json_encode(['quantitativo' => 5]),
        'progresso_inicio' => json_encode(['quantitativo' => 0]),
        'tipo_indicador' => 'QUANTIDADE',
        'repeticao_ativa' => false,
        'situacao' => 'EM_ANDAMENTO',
        'entrega_pai_id' => null,
        'esforco_planejado' => 10,
        'esforco_realizado' => 3,
        'vinculo_planejamento' => false,
        'vinculo_cadeia_valor' => false,
        'vinculo_entrega_subordinada' => false,
        'ponto_focal_nome' => null,
        'plano_id' => 'p1',
        'plano_numero' => '12',
        'plano_nome' => 'Plano Alfa',
        'categoria_nome' => 'Prioridade',
    ], $overrides);

    return AcompanhamentoEspecialEntregaRowDTO::fromQueryRow($row);
}

describe('EntregaRowFilter', function () {
    it('filtra nome da entrega contendo o termo', function () {
        $filtro = new EntregaRowFilter();
        $rows = [
            rowFiltroGrid(),
            rowFiltroGrid(['id' => 'ent-2', 'entrega_nome' => 'Outra entrega']),
        ];

        $filtradas = $filtro->filtrar($rows, ['entregaNome' => 'anual de entregas']);

        expect($filtradas)->toHaveCount(1)
            ->and($filtradas[0]->id)->toBe('ent-1');
    });

    it('filtra situacao de forma exata', function () {
        $filtro = new EntregaRowFilter();
        $rows = [rowFiltroGrid()];

        expect($filtro->filtrar($rows, ['situacao' => 'em andamento']))->toHaveCount(1)
            ->and($filtro->filtrar($rows, ['situacao' => 'finalizada']))->toHaveCount(0);
    });
});
