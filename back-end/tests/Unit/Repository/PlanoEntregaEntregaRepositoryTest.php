<?php

use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use App\Repository\PlanoEntregaEntregaRepository;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaEntregaRepository', function () {
    test('delega busca da entrega por id', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findById')->once()->with('entrega-uuid-123')->andReturn($entrega);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->findById('entrega-uuid-123'))->toBe($entrega);
    });

    test('delega busca por id e plano', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findByIdAndPlano')
            ->once()
            ->with('entrega-uuid-123', 'plano-uuid-1')
            ->andReturn($entrega);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->findByIdAndPlano('entrega-uuid-123', 'plano-uuid-1'))->toBe($entrega);
    });

    test('delega criação ao write repository', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $atributos = ['descricao' => 'Nova entrega', 'plano_entrega_id' => 'plano-uuid-1'];

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('create')->once()->with($atributos)->andReturn($entrega);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->create($atributos))->toBe($entrega);
    });

    test('delega atualização ao write repository', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $atributos = ['descricao' => 'Editada'];

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('update')->once()->with('entrega-uuid-123', $atributos)->andReturn($entrega);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->update('entrega-uuid-123', $atributos))->toBe($entrega);
    });

    test('update retorna null quando a entrega não existe', function () {
        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('update')->once()->with('inexistente', [])->andReturn(null);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->update('inexistente', []))->toBeNull();
    });

    test('delega busca por id com relações', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findByIdComRelacoes')
            ->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->findByIdComRelacoes('entrega-1', 'plano-1'))->toBe($entrega);
    });

    test('delega cálculo de esforço da entrega', function () {
        $esforco = ['planejado' => 12.0, 'realizado' => 4.0];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('esforcoDaEntrega')->once()->with('entrega-1')->andReturn($esforco);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->esforcoDaEntrega('entrega-1'))->toBe($esforco);
    });

    test('delega verificação de vínculo com planejamento', function () {
        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('possuiVinculoPlanejamento')->once()->with('entrega-1')->andReturn(true);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->possuiVinculoPlanejamento('entrega-1'))->toBeTrue();
    });

    test('delega verificação de vínculo com cadeia de valor', function () {
        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('possuiVinculoCadeiaValor')->once()->with('entrega-1')->andReturn(false);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->possuiVinculoCadeiaValor('entrega-1'))->toBeFalse();
    });

    test('delega busca de participantes da entrega', function () {
        $participantes = [['usuario_id' => 'u-1', 'nome' => 'Ana', 'plano_trabalho_id' => 'pt-1', 'plano_trabalho_numero' => 1]];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('participantesDaEntrega')->once()->with('entrega-1')->andReturn($participantes);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->participantesDaEntrega('entrega-1'))->toBe($participantes);
    });

    test('delega busca de contribuições individuais', function () {
        $contribuicoes = [['participante' => 'Ana', 'plano_trabalho_id' => 'pt-1']];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('contribuicoesIndividuais')->once()->with('entrega-1')->andReturn($contribuicoes);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->contribuicoesIndividuais('entrega-1'))->toBe($contribuicoes);
    });
});
