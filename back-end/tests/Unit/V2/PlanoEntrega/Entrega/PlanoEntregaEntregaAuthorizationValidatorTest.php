<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaEntregaAuthorizationValidator', function () {

    test('retorna o plano de entregas carregado quando existe', function () {
        $plano = Mockery::mock(PlanoEntrega::class);

        $planoEntregaRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoEntregaRepo->shouldReceive('findById')->once()->with('plano-1')->andReturn($plano);

        $validator = new PlanoEntregaEntregaAuthorizationValidator($planoEntregaRepo);

        expect($validator->validar('plano-1', 'usuario-1'))->toBe($plano);
    });

    test('lança NotFoundException quando o plano de entregas não existe', function () {
        $planoEntregaRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoEntregaRepo->shouldReceive('findById')->once()->with('plano-inexistente')->andReturn(null);

        $validator = new PlanoEntregaEntregaAuthorizationValidator($planoEntregaRepo);

        $validator->validar('plano-inexistente', 'usuario-1');
    })->throws(NotFoundException::class, 'Plano de Entregas não encontrado.');
});
