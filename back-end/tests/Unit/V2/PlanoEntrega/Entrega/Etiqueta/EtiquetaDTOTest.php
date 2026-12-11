<?php

use App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs\EtiquetaDTO;
use App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs\SincronizarEtiquetasDTO;
use Tests\TestCase;

uses(TestCase::class);

describe('EtiquetaDTO', function () {
    test('fromArray mapeia campos e normaliza color/icon vazios para null', function () {
        $dto = EtiquetaDTO::fromArray(['key' => 'k1', 'value' => '  Urgente ', 'color' => '', 'icon' => null]);

        expect($dto->key)->toBe('k1')
            ->and($dto->value)->toBe('Urgente')
            ->and($dto->color)->toBeNull()
            ->and($dto->icon)->toBeNull();
    });

    test('toArray devolve o shape canônico', function () {
        $dto = new EtiquetaDTO('k1', 'Urgente', '#fff', 'fa-star');

        expect($dto->toArray())->toBe(['key' => 'k1', 'value' => 'Urgente', 'color' => '#fff', 'icon' => 'fa-star']);
    });
});

describe('SincronizarEtiquetasDTO', function () {
    test('fromArray deduplica por key e descarta key vazia', function () {
        $dto = SincronizarEtiquetasDTO::fromArray([
            'etiquetas' => [
                ['key' => 'a', 'value' => 'A'],
                ['key' => 'a', 'value' => 'A dup'],
                ['key' => '', 'value' => 'Sem key'],
                ['key' => 'b', 'value' => 'B', 'color' => '#000', 'icon' => 'fa-tag'],
                'não-array',
            ],
        ], 'plano-1', 'entrega-1');

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->entregaId)->toBe('entrega-1')
            ->and($dto->etiquetas)->toHaveCount(2)
            ->and($dto->etiquetas[0]->key)->toBe('a')
            ->and($dto->etiquetas[1]->key)->toBe('b');
    });

    test('toModelArray serializa a lista', function () {
        $dto = SincronizarEtiquetasDTO::fromArray([
            'etiquetas' => [['key' => 'a', 'value' => 'A', 'color' => null, 'icon' => null]],
        ], 'plano-1', 'entrega-1');

        expect($dto->toModelArray())->toBe([
            ['key' => 'a', 'value' => 'A', 'color' => null, 'icon' => null],
        ]);
    });

    test('fromArray trata ausência de etiquetas como lista vazia', function () {
        $dto = SincronizarEtiquetasDTO::fromArray([], 'plano-1', 'entrega-1');

        expect($dto->etiquetas)->toBe([]);
    });
});
