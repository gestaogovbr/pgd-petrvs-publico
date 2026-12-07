<?php


use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoWriteRepositoryContract;
use App\Repository\PlanoEntregaEntregaVinculoRepository;

uses(Tests\TestCase::class);

test('facade delega listarEntregaSuperiorIds e listarEntregaSubordinadaIds ao read contract', function () {
    $read = Mockery::mock(PlanoEntregaEntregaVinculoReadRepositoryContract::class);
    $write = Mockery::mock(PlanoEntregaEntregaVinculoWriteRepositoryContract::class);
    $repo = new PlanoEntregaEntregaVinculoRepository($read, $write);

    $read->shouldReceive('listarEntregaSuperiorIds')->once()->with('entrega-1')->andReturn(['sup-1']);
    $read->shouldReceive('listarEntregaSubordinadaIds')->once()->with('entrega-1')->andReturn(['sub-1', 'sub-2']);

    expect($repo->listarEntregaSuperiorIds('entrega-1'))->toBe(['sup-1'])
        ->and($repo->listarEntregaSubordinadaIds('entrega-1'))->toBe(['sub-1', 'sub-2']);
});
