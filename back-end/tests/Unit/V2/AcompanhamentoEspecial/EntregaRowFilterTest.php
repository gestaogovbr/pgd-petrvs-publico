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
        'destinatario' => 'Público interno',
        'data_inicio' => '2026-01-10',
        'data_fim' => '2026-12-31',
        'plano_id' => 'p1',
        'plano_numero' => '12',
        'plano_nome' => 'Plano Alfa',
        'categoria_nome' => 'Prioridade',
    ], $overrides);

    return AcompanhamentoEspecialEntregaRowDTO::fromQueryRow($row, '2026-06-01');
}

describe('EntregaRowFilter', function () {
    it('filtra nome da entrega com like à esquerda e à direita', function () {
        $filtro = new EntregaRowFilter();
        $rows = [
            rowFiltroGrid(),
            rowFiltroGrid(['id' => 'ent-2', 'entrega_nome' => 'Outra entrega']),
        ];

        $filtradas = $filtro->filtrar($rows, ['entregaNome' => 'anual 2024']);

        expect($filtradas)->toHaveCount(1)
            ->and($filtradas[0]->id)->toBe('ent-1');
    });

    it('filtra situacao de forma exata', function () {
        $filtro = new EntregaRowFilter();
        $rows = [rowFiltroGrid()];

        expect($filtro->filtrar($rows, ['situacao' => 'Em andamento']))->toHaveCount(1)
            ->and($filtro->filtrar($rows, ['situacao' => 'Finalizada']))->toHaveCount(0);
    });
});
