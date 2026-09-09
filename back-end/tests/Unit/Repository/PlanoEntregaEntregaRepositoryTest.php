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
});
