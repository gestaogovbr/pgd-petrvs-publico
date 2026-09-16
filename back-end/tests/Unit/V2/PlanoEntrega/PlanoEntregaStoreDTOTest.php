<?php

use App\V2\PlanoEntrega\DTOs\PlanoEntregaStoreDTO;
use Tests\TestCase;

uses(TestCase::class);

describe('PlanoEntregaStoreDTO', function () {

    test('fromArray mapeia campos obrigatórios e injeta criacao_usuario_id', function () {
        $dto = PlanoEntregaStoreDTO::fromArray([
            'nome' => 'Plano A',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ], 'criador-1');

        expect($dto->nome)->toBe('Plano A')
            ->and($dto->unidadeId)->toBe('unidade-1')
            ->and($dto->programaId)->toBe('programa-1')
            ->and($dto->dataInicio)->toBe('2026-01-01')
            ->and($dto->dataFim)->toBe('2026-06-30')
            ->and($dto->criacaoUsuarioId)->toBe('criador-1')
            ->and($dto->planejamentoId)->toBeNull()
            ->and($dto->cadeiaValorId)->toBeNull();
    });

    test('fromArray mapeia vínculos opcionais quando informados', function () {
        $dto = PlanoEntregaStoreDTO::fromArray([
            'nome' => 'Plano B',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
            'planejamento_id' => 'planejamento-1',
            'cadeia_valor_id' => 'cadeia-1',
        ], 'criador-1');

        expect($dto->planejamentoId)->toBe('planejamento-1')
            ->and($dto->cadeiaValorId)->toBe('cadeia-1');
    });

    test('toArray retorna estrutura pronta para persistência', function () {
        $dto = PlanoEntregaStoreDTO::fromArray([
            'nome' => 'Plano C',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
            'planejamento_id' => 'planejamento-1',
        ], 'criador-1');

        expect($dto->toArray())->toBe([
            'nome' => 'Plano C',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
            'criacao_usuario_id' => 'criador-1',
            'planejamento_id' => 'planejamento-1',
            'cadeia_valor_id' => null,
        ]);
    });
});
