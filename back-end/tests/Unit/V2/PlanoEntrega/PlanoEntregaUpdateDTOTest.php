<?php

use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use Tests\TestCase;

uses(TestCase::class);

function baseUpdateData(array $overrides = []): array
{
    return array_merge([
        'nome' => 'Plano Editado',
        'unidade_id' => 'unidade-1',
        'programa_id' => 'programa-1',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
    ], $overrides);
}

describe('PlanoEntregaUpdateDTO::toArray (update parcial — #2461 RN27)', function () {

    test('NÃO inclui planejamento_id/cadeia_valor_id quando ausentes no request (preserva vínculos)', function () {
        $dto = PlanoEntregaUpdateDTO::fromArray(baseUpdateData(), 'pe-1');

        $array = $dto->toArray();

        expect($array)->toBe([
            'nome' => 'Plano Editado',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);
        expect($array)->not->toHaveKey('planejamento_id');
        expect($array)->not->toHaveKey('cadeia_valor_id');
    });

    test('inclui planejamento_id quando informado (inclusive null explícito para limpar)', function () {
        $comValor = PlanoEntregaUpdateDTO::fromArray(baseUpdateData(['planejamento_id' => 'planej-1']), 'pe-1');
        expect($comValor->toArray())->toHaveKey('planejamento_id', 'planej-1');

        $comNull = PlanoEntregaUpdateDTO::fromArray(baseUpdateData(['planejamento_id' => null]), 'pe-1');
        expect($comNull->toArray())->toHaveKey('planejamento_id', null);
    });

    test('inclui cadeia_valor_id quando informado', function () {
        $dto = PlanoEntregaUpdateDTO::fromArray(baseUpdateData(['cadeia_valor_id' => 'cadeia-1']), 'pe-1');
        expect($dto->toArray())->toHaveKey('cadeia_valor_id', 'cadeia-1');
    });

    test('mantém sempre os campos básicos da edição', function () {
        $dto = PlanoEntregaUpdateDTO::fromArray(baseUpdateData(), 'pe-1');
        expect($dto->toArray())->toHaveKeys(['nome', 'unidade_id', 'programa_id', 'data_inicio', 'data_fim']);
        // status não é alterado na edição (RN17)
        expect($dto->toArray())->not->toHaveKey('status');
    });
});
