<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\RepeticaoUnidade;
use App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Testes de mapeamento dos DTOs da Modal Dados da Entrega.
 * Baseados nas regras RN03 (campos), RN17/RN29 (defaults dos toggles),
 * RN22/RN27 (Meta) e RN31-35 (Repetição).
 */

function dadosEntregaRequest(array $overrides = []): array
{
    return array_merge([
        'descricao_entrega' => 'Relatório elaborado',
        'descricao' => 'Descrição da entrega',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
        'iniciar_automaticamente' => false,
        'meta_valor' => 20.0,
        'descricao_meta' => 'Descrição da meta',
        'repeticao_ativa' => false,
        'repeticao_valor' => null,
        'repeticao_unidade' => null,
        'demandante_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'destinatario' => 'Diretoria',
    ], $overrides);
}

describe('PlanoEntregaEntregaStoreDTO - mapeamento', function () {

    test('RN03 - mapeia todos os campos estruturantes da modal', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(), 'plano-1');

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->descricaoEntrega)->toBe('Relatório elaborado')
            ->and($dto->descricao)->toBe('Descrição da entrega')
            ->and($dto->dataInicio)->toBe('2026-01-01')
            ->and($dto->dataFim)->toBe('2026-06-30')
            ->and($dto->metaValor)->toBe(20.0)
            ->and($dto->descricaoMeta)->toBe('Descrição da meta')
            ->and($dto->demandanteId)->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')
            ->and($dto->destinatario)->toBe('Diretoria');
    });

    test('RN17 - Iniciar Automaticamente assume falso por padrão quando ausente', function () {
        $dados = dadosEntregaRequest();
        unset($dados['iniciar_automaticamente']);

        $dto = PlanoEntregaEntregaStoreDTO::fromArray($dados, 'plano-1');

        expect($dto->iniciarAutomaticamente)->toBeFalse();
    });

    test('RN29 - Repetir Periodicamente assume falso por padrão quando ausente', function () {
        $dados = dadosEntregaRequest();
        unset($dados['repeticao_ativa']);

        $dto = PlanoEntregaEntregaStoreDTO::fromArray($dados, 'plano-1');

        expect($dto->repeticaoAtiva)->toBeFalse();
    });

    test('RN31-35 - mapeia repetição quando ativa', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest([
            'repeticao_ativa' => true,
            'repeticao_valor' => 2,
            'repeticao_unidade' => 'SEMANA',
        ]), 'plano-1');

        expect($dto->repeticaoAtiva)->toBeTrue()
            ->and($dto->repeticaoValor)->toBe(2)
            ->and($dto->repeticaoUnidade)->toBe(RepeticaoUnidade::SEMANA);
    });

    test('RN22/RN27 - meta é persistida como quantitativo sem unidade automática', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(['meta_valor' => 20.5]), 'plano-1');

        $model = $dto->toModelArray();

        expect($model['meta'])->toBe(['quantitativo' => 20.5]);
    });

    test('realizado inicia zerado como estado inicial da meta quantitativa', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(), 'plano-1');

        $model = $dto->toModelArray();

        expect($model['realizado'])->toBe(['quantitativo' => 0]);
    });

    test('mapeia demandante para unidade_id no modelo', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(), 'plano-1');

        $model = $dto->toModelArray();

        expect($model['unidade_id'])->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')
            ->and($model['destinatario'])->toBe('Diretoria');
    });

    test('#2499 RN15 - store define a situação inicial como INCLUIDA', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(), 'plano-1');

        expect($dto->toModelArray()['situacao'])->toBe('INCLUIDA');
    });

    test('RN31 - repetição inativa não persiste valor/unidade', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest([
            'repeticao_ativa' => false,
            'repeticao_valor' => 5,
            'repeticao_unidade' => 'DIA',
        ]), 'plano-1');

        $model = $dto->toModelArray();

        expect($model['repeticao_ativa'])->toBeFalse()
            ->and($model['repeticao_valor'])->toBeNull()
            ->and($model['repeticao_unidade'])->toBeNull();
    });

    test('formata datas em Y-m-d no modelo (contrato ISO do front-end)', function () {
        // O front-end (EntregaDadosModalComponent) envia datas em YYYY-MM-DD.
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest([
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]), 'plano-1');

        $model = $dto->toModelArray();

        expect($model['data_inicio'])->toBe('2026-01-01')
            ->and($model['data_fim'])->toBe('2026-06-30');
    });
});

describe('PlanoEntregaEntregaUpdateDTO - mapeamento', function () {

    test('RN50/RN56 - mapeia campos estruturantes para edição', function () {
        $dto = PlanoEntregaEntregaUpdateDTO::fromArray(dadosEntregaRequest(), 'plano-1', 'entrega-1');

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->entregaId)->toBe('entrega-1')
            ->and($dto->descricaoEntrega)->toBe('Relatório elaborado')
            ->and($dto->descricao)->toBe('Descrição da entrega')
            ->and($dto->metaValor)->toBe(20.0)
            ->and($dto->demandanteId)->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
    });

    test('RN31 - update com repetição ativa persiste valor/unidade', function () {
        $dto = PlanoEntregaEntregaUpdateDTO::fromArray(dadosEntregaRequest([
            'repeticao_ativa' => true,
            'repeticao_valor' => 1,
            'repeticao_unidade' => 'MES',
        ]), 'plano-1', 'entrega-1');

        $model = $dto->toModelArray();

        expect($model['repeticao_ativa'])->toBeTrue()
            ->and($model['repeticao_valor'])->toBe(1)
            ->and($model['repeticao_unidade'])->toBe('MES');
    });
});

describe('DefinirPontoFocalDTO - mapeamento (RN39/RN40)', function () {

    test('mapeia ponto_focal_id informado', function () {
        $dto = DefinirPontoFocalDTO::fromArray(['ponto_focal_id' => 'user-1'], 'plano-1', 'entrega-1');

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->entregaId)->toBe('entrega-1')
            ->and($dto->pontoFocalId)->toBe('user-1');
    });

    test('ponto_focal_id ausente ou vazio vira null (remoção)', function () {
        $ausente = DefinirPontoFocalDTO::fromArray([], 'plano-1', 'entrega-1');
        $vazio = DefinirPontoFocalDTO::fromArray(['ponto_focal_id' => ''], 'plano-1', 'entrega-1');
        $nulo = DefinirPontoFocalDTO::fromArray(['ponto_focal_id' => null], 'plano-1', 'entrega-1');

        expect($ausente->pontoFocalId)->toBeNull()
            ->and($vazio->pontoFocalId)->toBeNull()
            ->and($nulo->pontoFocalId)->toBeNull();
    });
});
