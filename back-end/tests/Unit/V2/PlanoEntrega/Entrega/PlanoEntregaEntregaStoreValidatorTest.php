<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Exceptions\ValidateException;
use App\Models\Unidade;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function criarStoreValidator(
    ?UnidadeRepository $unidadeRepo = null,
): PlanoEntregaEntregaStoreValidator {
    $unidadeRepo ??= Mockery::mock(UnidadeRepository::class);
    $unidadeRepo->shouldReceive('findById')->andReturn(Mockery::mock(Unidade::class))->byDefault();

    return new PlanoEntregaEntregaStoreValidator($unidadeRepo);
}

function criarDTO(array $overrides = []): PlanoEntregaEntregaStoreDTO
{
    $defaults = [
        'descricao' => 'Relatório elaborado',
        'descricao_entrega' => 'Elaboração do relatório trimestral',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
        'tipo_meta' => \App\Enums\TipoMeta::QUANTIDADE,
        'meta_valor' => 20.0,
        'descricao_meta' => 'Percentual de servidores capacitados',
        'demandante_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'destinatario' => 'Diretoria de Gestão de Pessoas',
    ];

    $data = array_merge($defaults, $overrides);

    return new PlanoEntregaEntregaStoreDTO(
        planoEntregaId: 'plano-entrega-id-123',
        descricaoEntrega: $data['descricao_entrega'],
        descricao: $data['descricao'],
        dataInicio: $data['data_inicio'],
        dataFim: $data['data_fim'],
        tipoMeta: $data['tipo_meta'],
        metaValor: $data['meta_valor'],
        descricaoMeta: $data['descricao_meta'],
        demandanteId: $data['demandante_id'],
        destinatario: $data['destinatario'],
    );
}

describe('PlanoEntregaEntregaStoreValidator', function () {

    test('valida com sucesso quando a unidade demandante existe', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('findById')->once()->with('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')
            ->andReturn(Mockery::mock(Unidade::class));

        $validator = criarStoreValidator(unidadeRepo: $unidadeRepo);

        expect(fn () => $validator->validar(criarDTO()))->not->toThrow(ValidateException::class);
    });

    test('lança exceção quando unidade demandante não existe', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('findById')->with('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee')->andReturn(null);

        $validator = criarStoreValidator(unidadeRepo: $unidadeRepo);
        $dto = criarDTO();

        $validator->validar($dto);
    })->throws(ValidateException::class, 'A unidade demandante informada não foi encontrada.');
});
