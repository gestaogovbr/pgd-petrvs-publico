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

function fakePlano(string $unidadeId = 'unidade-plano'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->unidade_id = $unidadeId;

    return $plano;
}

/**
 * @param array<string, string|null> $overrides
 */
function fakeEntrega(array $overrides = []): PlanoEntregaEntrega
{
    $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $entrega->unidade_id = $overrides['unidade_id'] ?? 'unidade-entrega';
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

describe('PlanoEntregaEntregaAuthorizationValidator RN10 (ciclo de vida)', function () {

    test('autoriza gestor recursivo (com delegado) da unidade do plano', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->once()->with('unidade-plano', 'chefe', true)->andReturn(true);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->autorizarCicloVidaBool(fakePlano(), 'chefe'))->toBeTrue();
    });

    test('NÃO autoriza o Ponto Focal no ciclo de vida (RN10 não contempla Ponto Focal)', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->once()->with('unidade-plano', 'focal', true)->andReturn(false);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->autorizarCicloVidaBool(fakePlano(), 'focal'))->toBeFalse();
    });

    test('autorizarCicloVida lança ForbiddenException quando não é gestor', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->once()->andReturn(false);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        $validator->autorizarCicloVida(fakePlano(), 'consulta');
    })->throws(ForbiddenException::class, 'Usuário sem permissão para gerenciar esta Entrega.');
});

describe('PlanoEntregaEntregaAuthorizationValidator RN01-04 (registros de execução)', function () {

    test('autoriza gestor recursivo (com delegado) da unidade do plano', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->once()->with('unidade-plano', 'chefe', true)->andReturn(true);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirRegistroExecucao(fakePlano(), fakeEntrega(), 'chefe'))->toBeTrue();
    });

    test('autoriza o Ponto Focal da entrega sem consultar atribuições da unidade (RN02)', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirRegistroExecucao(fakePlano(), fakeEntrega(['ponto_focal_id' => 'focal']), 'focal'))->toBeTrue();
    });

    test('nega usuário sem atribuição e que não é ponto focal (RN04)', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->once()->andReturn(false);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        expect($validator->podeGerirRegistroExecucao(fakePlano(), fakeEntrega(), 'consulta'))->toBeFalse();
    });

    test('autorizarRegistroExecucao lança ForbiddenException quando não pode gerir', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->once()->andReturn(false);

        $validator = makeValidator(Mockery::mock(PlanoEntregaRepository::class), $unidadeRepo);

        $validator->autorizarRegistroExecucao(fakePlano(), fakeEntrega(), 'consulta');
    })->throws(ForbiddenException::class, 'Usuário sem permissão para gerenciar os Registros de Execução desta Entrega.');
});
