<?php

use App\Models\Entrega;
use App\Repository\Entrega\Contracts\EntregaReadRepositoryContract;
use App\Repository\Entrega\Contracts\EntregaWriteRepositoryContract;
use App\Repository\EntregaRepository;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

describe('EntregaRepository', function () {
    test('delega busca por tipo de indicador', function () {
        $entrega = Mockery::mock(Entrega::class);

        $readRepository = Mockery::mock(EntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findFirstByTipoIndicador')
            ->once()
            ->with('QUANTIDADE')
            ->andReturn($entrega);

        $writeRepository = Mockery::mock(EntregaWriteRepositoryContract::class);

        $repository = new EntregaRepository($readRepository, $writeRepository);

        expect($repository->findFirstByTipoIndicador('QUANTIDADE'))->toBe($entrega);
    });

    test('retorna null quando não há entrega do tipo informado', function () {
        $readRepository = Mockery::mock(EntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findFirstByTipoIndicador')
            ->once()
            ->with('QUANTIDADE')
            ->andReturn(null);

        $writeRepository = Mockery::mock(EntregaWriteRepositoryContract::class);

        $repository = new EntregaRepository($readRepository, $writeRepository);

        expect($repository->findFirstByTipoIndicador('QUANTIDADE'))->toBeNull();
    });

    test('delega criação da entrega de catálogo', function () {
        $entrega = Mockery::mock(Entrega::class);
        $atributos = [
            'nome' => 'Meta Quantitativa',
            'descricao' => 'Meta quantitativa padrão para entregas do PGD',
            'tipo_indicador' => 'QUANTIDADE',
        ];

        $readRepository = Mockery::mock(EntregaReadRepositoryContract::class);

        $writeRepository = Mockery::mock(EntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('create')->once()->with($atributos)->andReturn($entrega);

        $repository = new EntregaRepository($readRepository, $writeRepository);

        expect($repository->create($atributos))->toBe($entrega);
    });
});
