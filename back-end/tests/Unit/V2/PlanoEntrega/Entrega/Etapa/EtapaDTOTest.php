<?php

use App\V2\PlanoEntrega\Entrega\Etapa\DTOs\EtapaDTO;
use App\V2\PlanoEntrega\Entrega\Etapa\DTOs\SincronizarEtapasDTO;
use Tests\TestCase;

uses(TestCase::class);

describe('EtapaDTO', function () {
    test('fromArray mantém id informado, faz trim do texto e converte checked', function () {
        $dto = EtapaDTO::fromArray(['id' => 'e1', 'texto' => '  Fazer X ', 'checked' => 1]);

        expect($dto->id)->toBe('e1')
            ->and($dto->texto)->toBe('Fazer X')
            ->and($dto->checked)->toBeTrue();
    });

    test('fromArray gera UUID quando id ausente/vazio', function () {
        $dto = EtapaDTO::fromArray(['texto' => 'Nova etapa']);

        expect($dto->id)->not->toBe('')
            ->and(strlen($dto->id))->toBe(36)
            ->and($dto->checked)->toBeFalse();
    });

    test('toArray devolve o shape canônico', function () {
        $dto = new EtapaDTO('e1', 'Texto', true);

        expect($dto->toArray())->toBe(['id' => 'e1', 'texto' => 'Texto', 'checked' => true]);
    });
});

describe('SincronizarEtapasDTO', function () {
    test('fromArray preserva ordem, descarta texto vazio e deduplica por id', function () {
        $dto = SincronizarEtapasDTO::fromArray([
            'etapas' => [
                ['id' => 'b', 'texto' => 'Segunda', 'checked' => false],
                ['id' => 'a', 'texto' => 'Primeira', 'checked' => true],
                ['id' => 'a', 'texto' => 'Primeira dup', 'checked' => false],
                ['id' => 'c', 'texto' => '   '], // texto vazio → descartada
                'não-array',
            ],
        ], 'plano-1', 'entrega-1');

        $ids = array_map(fn ($e) => $e->id, $dto->etapas);
        expect($ids)->toBe(['b', 'a']) // ordem preservada, dup 'a' removida, 'c' vazia descartada
            ->and($dto->etapas[0]->texto)->toBe('Segunda')
            ->and($dto->etapas[1]->checked)->toBeTrue();
    });

    test('fromArray gera ids para etapas novas sem id', function () {
        $dto = SincronizarEtapasDTO::fromArray([
            'etapas' => [['texto' => 'Nova 1'], ['texto' => 'Nova 2']],
        ], 'plano-1', 'entrega-1');

        expect($dto->etapas)->toHaveCount(2)
            ->and($dto->etapas[0]->id)->not->toBe('')
            ->and($dto->etapas[1]->id)->not->toBe('')
            ->and($dto->etapas[0]->id)->not->toBe($dto->etapas[1]->id);
    });

    test('toModelArray serializa a lista', function () {
        $dto = SincronizarEtapasDTO::fromArray([
            'etapas' => [['id' => 'a', 'texto' => 'A', 'checked' => true]],
        ], 'plano-1', 'entrega-1');

        expect($dto->toModelArray())->toBe([['id' => 'a', 'texto' => 'A', 'checked' => true]]);
    });

    test('fromArray trata ausência de etapas como lista vazia', function () {
        $dto = SincronizarEtapasDTO::fromArray([], 'plano-1', 'entrega-1');

        expect($dto->etapas)->toBe([]);
    });
});
