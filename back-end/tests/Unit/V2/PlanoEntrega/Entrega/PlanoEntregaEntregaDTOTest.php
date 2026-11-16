<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\RepeticaoUnidade;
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
 * Baseados nas regras RN03 (campos), RN17/RN29 (defaults dos toggles),
 * RN22/RN24 (Meta e Tipo de meta) e RN31-35 (Repetição).
 */

function dadosEntregaRequest(array $overrides = []): array
{
    return array_merge([
        'descricao' => 'Relatório elaborado',
        'descricao_entrega' => 'Descrição da entrega',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
        'iniciar_automaticamente' => false,
        'tipo_meta' => 'QUANTIDADE',
        'meta_valor' => 20.0,
        'progresso_inicio' => 5.0,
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
            ->and($dto->descricaoEntrega)->toBe('Descrição da entrega')
            ->and($dto->descricao)->toBe('Relatório elaborado')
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

    test('RN24-C - progresso ao início é persistido em coluna própria na unidade da meta', function () {
        $dto = PlanoEntregaEntregaStoreDTO::fromArray(dadosEntregaRequest([
            'tipo_meta' => 'PORCENTAGEM',
            'progresso_inicio' => 12.5,
        ]), 'plano-1');

        $model = $dto->toModelArray();

        expect($dto->progressoInicio)->toBe(12.5)
            ->and($model['progresso_inicio'])->toBe(['porcentagem' => 12.5]);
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
            ->and($dto->descricaoEntrega)->toBe('Descrição da entrega')
            ->and($dto->descricao)->toBe('Relatório elaborado')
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
            ->and($dados['progresso_inicio'])->toBe(5)
            ->and($dados['demandante_id'])->toBe('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')
            ->and($dados['destinatario'])->toBe('Diretoria');
    });

    test('RN24-B - infere o tipo PORCENTAGEM a partir da sub-chave do JSON', function () {
        $dados = PlanoEntregaEntregaStoreDTO::dadosParaValidacao(entregaPersistida([
            'meta' => ['porcentagem' => 12.5],
            'progresso_inicio' => ['porcentagem' => 0],
        ]));

        expect($dados['tipo_meta'])->toBe('PORCENTAGEM')
            ->and($dados['meta_valor'])->toBe(12.5)
            ->and($dados['progresso_inicio'])->toBe(0);
    });

    test('preserva meta/progresso ausentes como nulo para acionar as regras required', function () {
        $dados = PlanoEntregaEntregaStoreDTO::dadosParaValidacao(entregaPersistida([
            'meta' => [],
            'progresso_inicio' => null,
        ]));

        expect($dados['meta_valor'])->toBeNull()
            ->and($dados['progresso_inicio'])->toBeNull();
    });
});
