<?php

use App\Enums\PlanoEntregaStatus;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Validators\PlanoEntregaClonarValidator;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);

    $this->validator = new PlanoEntregaClonarValidator(
        $this->planoRepo,
        $this->unidadeRepo,
    );
});

afterEach(function () {
    Mockery::close();
});

function peOrigem(string $status = 'ATIVO'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->id = 'pe-origem';
    $plano->unidade_id = 'unidade-1';
    $plano->status = $status;

    return $plano;
}

describe('PlanoEntregaClonarValidator::validar', function () {

    test('lança NotFoundException quando o PE de origem não existe', function () {
        $this->planoRepo->shouldReceive('findById')->once()->with('pe-x')->andReturnNull();
        $this->unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        expect(fn () => $this->validator->validar('pe-x', 'user-1'))
            ->toThrow(NotFoundException::class);
    });

    test('lança ValidateException quando o PE de origem está CANCELADO (RN) ', function () {
        $this->planoRepo->shouldReceive('findById')->once()->andReturn(peOrigem(PlanoEntregaStatus::CANCELADO->value));
        $this->unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        expect(fn () => $this->validator->validar('pe-origem', 'user-1'))
            ->toThrow(ValidateException::class);
    });

    test('#2498 RN81: lança ForbiddenException quando usuário não tem gestão na unidade executora', function () {
        $this->planoRepo->shouldReceive('findById')->once()->andReturn(peOrigem());
        $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'user-1', true)->andReturnFalse();

        expect(fn () => $this->validator->validar('pe-origem', 'user-1'))
            ->toThrow(ForbiddenException::class);
    });

    test('#2498 RN81: retorna o PE de origem quando usuário tem gestão (chefia/substituta/delegado)', function () {
        $origem = peOrigem();
        $this->planoRepo->shouldReceive('findById')->once()->andReturn($origem);
        $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'user-1', true)->andReturnTrue();

        expect($this->validator->validar('pe-origem', 'user-1'))->toBe($origem);
    });
});
