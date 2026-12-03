<?php

namespace Tests\Unit\V2\PlanoEntrega\Ciencia;

use App\Models\PlanoEntrega;
use App\Models\Unidade;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaRegistrar;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->cienciaRepo = Mockery::mock(PlanoEntregaCienciaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->registrar = new PlanoEntregaCienciaRegistrar($this->cienciaRepo, $this->unidadeRepo);
});

afterEach(function () {
    Mockery::close();
});

function planoEm(string $unidadeId = 'unidade-exec'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->id = 'pe-1';
    $plano->unidade_id = $unidadeId;

    return $plano;
}

test('não registra ciência quando a unidade executora não possui unidade superior', function () {
    $plano = planoEm();

    $unidadeSemPai = Mockery::mock(Unidade::class)->makePartial();
    $unidadeSemPai->unidade_pai_id = null;
    $this->unidadeRepo->shouldReceive('findById')->once()->with('unidade-exec')->andReturn($unidadeSemPai);

    // Sem unidade superior → não há audit a consultar nem ciência a criar.
    $this->cienciaRepo->shouldNotReceive('create');

    $this->registrar->registrarEdicaoPlano($plano);
});

test('não registra ciência quando a unidade executora não é encontrada', function () {
    $plano = planoEm();

    $this->unidadeRepo->shouldReceive('findById')->once()->with('unidade-exec')->andReturn(null);
    $this->cienciaRepo->shouldNotReceive('create');

    $this->registrar->registrarEdicaoPlano($plano);
});
