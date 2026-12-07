<?php

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\Usuario;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoCancelamentoValidator;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class);

afterEach(fn () => Mockery::close());

function makeCancelamentoValidator(PlanoEntregaRepository $planoRepo): PlanoEntregaAvaliacaoCancelamentoValidator
{
    return new PlanoEntregaAvaliacaoCancelamentoValidator($planoRepo, new PlanoEntregaStatusPolicy());
}

function mockUsuarioComCapacidade(bool $tem): Usuario
{
    $usuario = Mockery::mock(Usuario::class)->makePartial();
    $usuario->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn($tem);

    return $usuario;
}

describe('PlanoEntregaAvaliacaoCancelamentoValidator::autorizar (RN63)', function () {

    test('autoriza e retorna o plano quando usuário tem a capacidade MOD_PENT_CANC_AVAL', function () {
        Auth::shouldReceive('user')->once()->andReturn(mockUsuarioComCapacidade(true));

        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->id = 'pe-1';

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-1')->andReturn($plano);

        $validator = makeCancelamentoValidator($planoRepo);

        expect($validator->autorizar('pe-1'))->toBe($plano);
    });

    test('nega quando usuário não tem a capacidade (RN63 - exclusivo Adm Master)', function () {
        Auth::shouldReceive('user')->once()->andReturn(mockUsuarioComCapacidade(false));

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldNotReceive('findById');

        $validator = makeCancelamentoValidator($planoRepo);

        expect(fn () => $validator->autorizar('pe-1'))->toThrow(ForbiddenException::class);
    });

    test('nega quando não há usuário autenticado', function () {
        Auth::shouldReceive('user')->once()->andReturn(null);

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldNotReceive('findById');

        $validator = makeCancelamentoValidator($planoRepo);

        expect(fn () => $validator->autorizar('pe-1'))->toThrow(ForbiddenException::class);
    });

    test('lança NotFound quando o plano não existe (usuário autorizado)', function () {
        Auth::shouldReceive('user')->once()->andReturn(mockUsuarioComCapacidade(true));

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-x')->andReturn(null);

        $validator = makeCancelamentoValidator($planoRepo);

        expect(fn () => $validator->autorizar('pe-x'))->toThrow(NotFoundException::class);
    });
});

describe('PlanoEntregaAvaliacaoCancelamentoValidator::validar (RN65)', function () {

    test('passa quando o plano está no status Avaliado', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->status = \App\Enums\PlanoEntregaStatus::AVALIADO->value;

        $validator = makeCancelamentoValidator(Mockery::mock(PlanoEntregaRepository::class));

        $validator->validar($plano);

        expect(true)->toBeTrue();
    });

    test('rejeita quando o plano não está no status Avaliado', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->status = \App\Enums\PlanoEntregaStatus::CONCLUIDO->value;

        $validator = makeCancelamentoValidator(Mockery::mock(PlanoEntregaRepository::class));

        expect(fn () => $validator->validar($plano))
            ->toThrow(ValidateException::class, 'O cancelamento da avaliação só é permitido para planos no status Avaliado.');
    });
});
