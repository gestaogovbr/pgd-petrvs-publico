<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\TipoMeta;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Testes de mapeamento dos DTOs da Modal Dados da Entrega.
 * Baseados nas regras RN03 (campos) e RN22/RN24 (Meta e Tipo de meta).
 */

function dadosEntregaRequest(array $overrides = []): array
{
    return array_merge([
        'descricao' => 'Relatório elaborado',
        'descricao_entrega' => 'Descrição da entrega',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
        'tipo_meta' => 'QUANTIDADE',
        'meta_valor' => 20.0,
        'descricao_meta' => 'Descrição da meta',
        'demandante_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'destinatario' => 'Diretoria',
    ], $overrides);
}

describe('PlanoEntregaEntregaStoreDTO - mapeamento', function () {

    test('RN03 - mapeia todos os campos estruturantes da modal', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(), 'plano-1');

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->descricaoEntrega)->toBe('Descrição da entrega')
            ->and($dto->descricao)->toBe('Relatório elaborado')
            ->and($dto->dataInicio)->toBe('2026-01-01')
            ->and($dto->dataFim)->toBe('2026-06-30')
            ->and($dto->metaValor)->toBe(20.0)
            ->and($dto->descricaoMeta)->toBe('Descrição da meta')
            ->and($dto->demandanteId)->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')
            ->and($dto->destinatario)->toBe('Diretoria');
    });

    test('store grava iniciar_automaticamente como verdadeiro', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(), 'plano-1');

        expect($dto->toModelArray()['iniciar_automaticamente'])->toBeTrue();
    });

    test('store ignora iniciar_automaticamente, progresso_inicio e repetição enviados na requisição', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest([
            'iniciar_automaticamente' => false,
            'progresso_inicio' => 5.0,
            'repeticao_ativa' => true,
            'repeticao_valor' => 2,
            'repeticao_unidade' => 'SEMANA',
        ]), 'plano-1');

        $model = $dto->toModelArray();

        expect($model['iniciar_automaticamente'])->toBeTrue()
            ->and($model)->not->toHaveKeys(['progresso_inicio', 'repeticao_ativa', 'repeticao_valor', 'repeticao_unidade']);
    });

    test('RN25 - descricao_meta ausente não quebra o mapeamento (opcional)', function () {
        $dados = dadosEntregaRequest();
        unset($dados['descricao_meta']);

        $dto = PlanoEntregaEntregaStoreDTO::fromArray($dados, 'plano-1');

        expect($dto->descricaoMeta)->toBe('');
    });

    test('RN22/RN24-A - meta é persistida na sub-chave conforme o tipo (QUANTIDADE)', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(['tipo_meta' => 'QUANTIDADE', 'meta_valor' => 20]), 'plano-1');

        $model = $dto->toModelArray();

        expect($dto->tipoMeta)->toBe(TipoMeta::QUANTIDADE)
            ->and($model['meta'])->toBe(['quantitativo' => 20.0]);
    });

    test('RN24-A/B - meta PORCENTAGEM é persistida na sub-chave porcentagem', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(['tipo_meta' => 'PORCENTAGEM', 'meta_valor' => 80]), 'plano-1');

        $model = $dto->toModelArray();

        expect($dto->tipoMeta)->toBe(TipoMeta::PORCENTAGEM)
            ->and($model['meta'])->toBe(['porcentagem' => 80.0]);
    });

    test('RN22 - meta aceita uma casa decimal', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest(['meta_valor' => 20.5]), 'plano-1');

        expect($dto->metaValor)->toBe(20.5)
            ->and($dto->toModelArray()['meta'])->toBe(['quantitativo' => 20.5]);
    });

    test('realizado (valor atingido) inicia zerado; será sincronizado pelos registros de execução', function () {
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

        expect($dto->toModelArray()['situacao'])->toBe('INCLUIDO');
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
            ->and($dto->descricaoEntrega)->toBe('Descrição da entrega')
            ->and($dto->descricao)->toBe('Relatório elaborado')
            ->and($dto->metaValor)->toBe(20.0)
            ->and($dto->demandanteId)->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
    });

    test('update não grava iniciar_automaticamente, progresso_inicio nem repetição, mesmo se enviados', function () {
        $dto = PlanoEntregaEntregaUpdateDTO::fromArray(dadosEntregaRequest([
            'iniciar_automaticamente' => false,
            'progresso_inicio' => 3,
            'repeticao_ativa' => true,
            'repeticao_valor' => 1,
            'repeticao_unidade' => 'MES',
        ]), 'plano-1', 'entrega-1');

        expect($dto->toModelArray())->not->toHaveKeys([
            'iniciar_automaticamente',
            'progresso_inicio',
            'repeticao_ativa',
            'repeticao_valor',
            'repeticao_unidade',
        ]);
    });

    test('RN25 - update com descricao_meta ausente não quebra o mapeamento (opcional)', function () {
        $dados = dadosEntregaRequest();
        unset($dados['descricao_meta']);

        $dto = PlanoEntregaEntregaUpdateDTO::fromArray($dados, 'plano-1', 'entrega-1');

        expect($dto->descricaoMeta)->toBe('');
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

describe('ElegiveisPontoFocalQueryDTO - mapeamento (padrão size/filters[termo])', function () {
    test('lê size, page e filters[termo] do request', function () {
        $dto = ElegiveisPontoFocalQueryDTO::fromRequest(
            ['size' => 50, 'page' => 3, 'filters' => ['termo' => 'Ana']],
            'plano-1',
            'entrega-1',
        );

        expect($dto->planoEntregaId)->toBe('plano-1')
            ->and($dto->entregaId)->toBe('entrega-1')
            ->and($dto->perPage)->toBe(50)
            ->and($dto->page)->toBe(3)
            ->and($dto->termo)->toBe('Ana');
    });

    test('aplica defaults quando ausentes (page 1, size padrão, termo nulo)', function () {
        $dto = ElegiveisPontoFocalQueryDTO::fromRequest([], 'plano-1', 'entrega-1');

        expect($dto->page)->toBe(1)
            ->and($dto->perPage)->toBe(20)
            ->and($dto->termo)->toBeNull();
    });

    test('normaliza termo vazio/whitespace para nulo', function () {
        $dto = ElegiveisPontoFocalQueryDTO::fromRequest(
            ['filters' => ['termo' => '   ']],
            'plano-1',
            'entrega-1',
        );

        expect($dto->termo)->toBeNull();
    });

    test('limita size ao máximo e mínimo', function () {
        $maximo = ElegiveisPontoFocalQueryDTO::fromRequest(['size' => 999], 'p', 'e');
        $minimo = ElegiveisPontoFocalQueryDTO::fromRequest(['size' => 0], 'p', 'e');

        expect($maximo->perPage)->toBe(100)
            ->and($minimo->perPage)->toBe(1);
    });
});

/**
 * @param array<string, mixed> $overrides
 */
function entregaPersistida(array $overrides = []): PlanoEntregaEntrega
{
    $entrega = new PlanoEntregaEntrega();
    $entrega->descricao = 'Entrega 1';
    $entrega->descricao_entrega = 'Descrição da entrega';
    $entrega->data_inicio = '2026-01-01 00:00:00';
    $entrega->data_fim = '2026-06-30 00:00:00';
    $entrega->iniciar_automaticamente = false;
    $entrega->meta = ['quantitativo' => 20];
    $entrega->progresso_inicio = ['quantitativo' => 5];
    $entrega->descricao_meta = 'Descrição da meta';
    $entrega->repeticao_ativa = false;
    $entrega->repeticao_valor = null;
    $entrega->repeticao_unidade = null;
    $entrega->unidade_id = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    $entrega->destinatario = 'Diretoria';

    foreach ($overrides as $campo => $valor) {
        $entrega->{$campo} = $valor;
    }

    return $entrega;
}

describe('PlanoEntregaEntregaStoreDTO::dadosParaValidacao', function () {

    test('RN24-B - mapeia o registro persistido para o payload do store (meta quantitativa)', function () {
        $dados = PlanoEntregaEntregaStoreDTO::dadosParaValidacao(entregaPersistida());

        expect($dados['descricao'])->toBe('Entrega 1')
            ->and($dados['descricao_entrega'])->toBe('Descrição da entrega')
            ->and($dados['data_inicio'])->toBe('2026-01-01 00:00:00')
            ->and($dados['data_fim'])->toBe('2026-06-30 00:00:00')
            ->and($dados['tipo_meta'])->toBe('QUANTIDADE')
            ->and($dados['meta_valor'])->toBe(20)
            ->and($dados['descricao_meta'])->toBe('Descrição da meta')
            ->and($dados['demandante_id'])->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')
            ->and($dados['destinatario'])->toBe('Diretoria')
            ->and($dados)->not->toHaveKeys([
                'iniciar_automaticamente',
                'progresso_inicio',
                'repeticao_ativa',
                'repeticao_valor',
                'repeticao_unidade',
            ]);
    });

    test('RN24-B - infere o tipo PORCENTAGEM a partir da sub-chave do JSON', function () {
        $dados = PlanoEntregaEntregaStoreDTO::dadosParaValidacao(entregaPersistida([
            'meta' => ['porcentagem' => 12.5],
        ]));

        expect($dados['tipo_meta'])->toBe('PORCENTAGEM')
            ->and($dados['meta_valor'])->toBe(12.5);
    });

    test('preserva meta ausente como nulo para acionar as regras required', function () {
        $dados = PlanoEntregaEntregaStoreDTO::dadosParaValidacao(entregaPersistida([
            'meta' => [],
        ]));

        expect($dados['meta_valor'])->toBeNull();
    });
});
