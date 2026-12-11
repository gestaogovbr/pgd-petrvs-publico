<?php

use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\SincronizarVinculosDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoNavegacaoNodeDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoNavegacaoQueryDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;
use Tests\TestCase;

uses(TestCase::class);

describe('VinculoNavegacaoQueryDTO', function () {
    test('fromRequest mapeia tipo e normaliza vazios para null', function () {
        $dto = VinculoNavegacaoQueryDTO::fromRequest([
            'tipo' => 'PLANEJAMENTO',
            'planejamento_id' => '  ',
            'parent_id' => 'obj-1',
            'unidade_id' => '',
            'plano_entrega_selecionado_id' => null,
        ], 'plano-1', 'entrega-1');

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->entregaId)->toBe('entrega-1')
            ->and($dto->tipo)->toBe(TipoVinculo::PLANEJAMENTO)
            ->and($dto->planejamentoId)->toBeNull()
            ->and($dto->parentId)->toBe('obj-1')
            ->and($dto->unidadeSelecionadaId)->toBeNull()
            ->and($dto->planoEntregaSelecionadoId)->toBeNull();
    });
});

describe('VinculoNavegacaoNodeDTO', function () {
    test('toArray expõe o contrato do nó', function () {
        $node = new VinculoNavegacaoNodeDTO('id-1', 'Nome', true, true, true);

        expect($node->toArray())->toBe([
            'id' => 'id-1',
            'nome' => 'Nome',
            'tem_filhos' => true,
            'selecionavel' => true,
            'ja_vinculado' => true,
        ]);
    });

    test('ja_vinculado é falso por padrão', function () {
        $node = new VinculoNavegacaoNodeDTO('id-1', 'Nome', false, false);

        expect($node->toArray()['ja_vinculado'])->toBeFalse();
    });
});

describe('SincronizarVinculosDTO', function () {
    test('fromArray extrai ids únicos como strings', function () {
        $dto = SincronizarVinculosDTO::fromArray(
            ['ids' => ['a', 'a', 'b']],
            'plano-1',
            'entrega-1',
            TipoVinculo::CADEIA_VALOR,
        );

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->entregaId)->toBe('entrega-1')
            ->and($dto->tipo)->toBe(TipoVinculo::CADEIA_VALOR)
            ->and($dto->elementoIds)->toBe(['a', 'b']);
    });

    test('fromArray trata ausência de ids como lista vazia', function () {
        $dto = SincronizarVinculosDTO::fromArray([], 'plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO);

        expect($dto->elementoIds)->toBe([]);
    });
});

describe('TipoVinculo', function () {
    test('values retorna todos os valores', function () {
        expect(TipoVinculo::values())->toBe([
            'PLANEJAMENTO',
            'CADEIA_VALOR',
            'ENTREGA_SUPERIOR',
            'ENTREGA_SUBORDINADA',
        ]);
    });

    test('isEntrega true apenas para os tipos de entrega', function () {
        expect(TipoVinculo::ENTREGA_SUPERIOR->isEntrega())->toBeTrue()
            ->and(TipoVinculo::ENTREGA_SUBORDINADA->isEntrega())->toBeTrue()
            ->and(TipoVinculo::PLANEJAMENTO->isEntrega())->toBeFalse()
            ->and(TipoVinculo::CADEIA_VALOR->isEntrega())->toBeFalse();
    });
});
