<?php

namespace Tests\Unit\V2\PlanoEntrega\Contribuicao;

use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoCelulaDTO;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use Tests\TestCase;

uses(TestCase::class);

test('ContribuicaoCelulaDTO::fromArray converte tipos e identifica contribuição', function () {
    $dto = ContribuicaoCelulaDTO::fromArray([
        'plano_entrega_entrega_id' => 'entrega-1',
        'usuario_id' => 'usuario-1',
        'percentual' => '40',
    ]);

    expect($dto->planoEntregaEntregaId)->toBe('entrega-1');
    expect($dto->usuarioId)->toBe('usuario-1');
    expect($dto->percentual)->toBe(40.0);
    expect($dto->temContribuicao())->toBeTrue();
});

test('ContribuicaoCelulaDTO::temContribuicao é falso para percentual zero', function () {
    $dto = ContribuicaoCelulaDTO::fromArray([
        'plano_entrega_entrega_id' => 'entrega-1',
        'usuario_id' => 'usuario-1',
        'percentual' => 0,
    ]);

    expect($dto->temContribuicao())->toBeFalse();
});

test('ContribuicaoStoreDTO::linhasPersistiveis mantém apenas células com percentual positivo', function () {
    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 50],
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u2', 'percentual' => 0],
            ['plano_entrega_entrega_id' => 'e2', 'usuario_id' => 'u1', 'percentual' => 30.5],
        ],
    ], 'plano-1');

    $linhas = $dto->linhasPersistiveis();

    expect($linhas)->toHaveCount(2);
    expect($linhas[0])->toBe(['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 50.0]);
    expect($linhas[1])->toBe(['plano_entrega_entrega_id' => 'e2', 'usuario_id' => 'u1', 'percentual' => 30.5]);
});

test('ContribuicaoStoreDTO::fromArray aceita matriz vazia', function () {
    $dto = ContribuicaoStoreDTO::fromArray(['contribuicoes' => []], 'plano-1');

    expect($dto->planoEntregaId)->toBe('plano-1');
    expect($dto->linhasPersistiveis())->toBe([]);
});
