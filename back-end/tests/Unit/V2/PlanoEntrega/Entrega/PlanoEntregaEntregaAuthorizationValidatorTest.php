<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaGestaoPolicy;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

/**
 * @param array<string, string|null> $overrides
 */
function fakeEntrega(array $overrides = []): PlanoEntregaEntrega
{
    $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $entrega->unidade_id = $overrides['unidade_id'] ?? 'unidade-1';
    $entrega->ponto_focal_id = $overrides['ponto_focal_id'] ?? null;

    return $entrega;
}

function makeValidator(PlanoEntregaRepository $planoRepo, UnidadeRepository $unidadeRepo): PlanoEntregaEntregaAuthorizationValidator
{
    return new PlanoEntregaEntregaAuthorizationValidator($planoRepo, new PlanoEntregaEntregaGestaoPolicy($unidadeRepo));
}

describe('PlanoEntregaEntregaAuthorizationValidator::validar', function () {

    test('retorna o plano de entregas carregado quando existe', function () {
        $plano = Mockery::mock(PlanoEntrega::class);

        $planoEntregaRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoEntregaRepo->shouldReceive('findById')->once()->with('plano-1')->andReturn($plano);

        $validator = makeValidator($planoEntregaRepo, Mockery::mock(UnidadeRepository::class));

        expect($validator->validar('plano-1', 'usuario-1'))->toBe($plano);
    });

    test('lança NotFoundException quando o plano de entregas não existe', function () {
        $planoEntregaRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoEntregaRepo->shouldReceive('findById')->once()->with('plano-inexistente')->andReturn(null);

        $validator = makeValidator($planoEntregaRepo, Mockery::mock(UnidadeRepository::class));

        $validator->validar('plano-inexistente', 'usuario-1');
    })->throws(NotFoundException::class, 'Plano de Entregas não encontrado.');
});

describe('PlanoEntregaEntregaAuthorizationValidator RN01-04', function () {

    test('autoriza chefia titular da unidade da entrega', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorTitularDaUnidade')->once()->with('unidade-1', 'chefe')->andReturn(true);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirEntrega(fakeEntrega(), 'chefe'))->toBeTrue();
    });

    test('autoriza chefia substituta da unidade da entrega', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorTitularDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorSubstitutoDaUnidade')->once()->with('unidade-1', 'substituto')->andReturn(true);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirEntrega(fakeEntrega(), 'substituto'))->toBeTrue();
    });

    test('autoriza delegado da unidade da entrega', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorTitularDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorSubstitutoDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorDelegadoDaUnidade')->once()->with('unidade-1', 'delegado')->andReturn(true);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirEntrega(fakeEntrega(), 'delegado'))->toBeTrue();
    });

    test('autoriza o Ponto Focal da entrega sem consultar atribuições da unidade (RN02)', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldNotReceive('isUsuarioGestorTitularDaUnidade');

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirEntrega(fakeEntrega(['ponto_focal_id' => 'focal']), 'focal'))->toBeTrue();
    });

    test('nega usuário sem atribuição e que não é ponto focal (RN04)', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorTitularDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorSubstitutoDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorDelegadoDaUnidade')->once()->andReturn(false);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirEntrega(fakeEntrega(), 'consulta'))->toBeFalse();
    });

    test('autorizarGestaoEntrega lança ForbiddenException quando não pode gerir', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorTitularDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorSubstitutoDaUnidade')->once()->andReturn(false);
        $unidadeRepo->shouldReceive('isUsuarioGestorDelegadoDaUnidade')->once()->andReturn(false);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        $validator->autorizarGestaoEntrega(fakeEntrega(), 'consulta');
    })->throws(ForbiddenException::class, 'Usuário sem permissão para gerenciar esta Entrega.');
});
