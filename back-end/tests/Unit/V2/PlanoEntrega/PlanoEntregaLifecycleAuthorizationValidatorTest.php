<?php

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function planoLifecycle(string $unidadeId = 'unidade-1'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->id = 'pe-1';
    $plano->unidade_id = $unidadeId;

    return $plano;
}

describe('PlanoEntregaLifecycleAuthorizationValidator::autorizarGestao', function () {

    test('autoriza gestor recursivo da unidade executora', function () {
        $plano = planoLifecycle();

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-1')->andReturn($plano);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'gestor-1', true)->andReturn(true);

        $validator = new PlanoEntregaLifecycleAuthorizationValidator($planoRepo, $unidadeRepo);

        expect($validator->autorizarGestao('pe-1', 'gestor-1', 'msg'))->toBe($plano);
    });

    test('RN29/37/47/52 - exclui delegado quando incluirDelegado é false', function () {
        $plano = planoLifecycle();

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-1')->andReturn($plano);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'chefe', false)->andReturn(true);

        $validator = new PlanoEntregaLifecycleAuthorizationValidator($planoRepo, $unidadeRepo);

        expect($validator->autorizarGestao('pe-1', 'chefe', 'msg', incluirDelegado: false))->toBe($plano);
    });

    test('nega quando não é gestor', function () {
        $plano = planoLifecycle();

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-1')->andReturn($plano);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'estranho', true)->andReturn(false);

        $validator = new PlanoEntregaLifecycleAuthorizationValidator($planoRepo, $unidadeRepo);

        expect(fn () => $validator->autorizarGestao('pe-1', 'estranho', 'msg'))
            ->toThrow(ForbiddenException::class);
    });

    test('lança NotFoundException quando o plano não existe', function () {
        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-x')->andReturn(null);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        $validator = new PlanoEntregaLifecycleAuthorizationValidator($planoRepo, $unidadeRepo);

        expect(fn () => $validator->autorizarGestao('pe-x', 'u', 'msg'))
            ->toThrow(NotFoundException::class);
    });
});

describe('PlanoEntregaLifecycleAuthorizationValidator::autorizarHomologacao', function () {

    test('autoriza chefia em unidade estritamente superior', function () {
        $plano = planoLifecycle('unidade-exec');

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-1')->andReturn($plano);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')
            ->once()->with('unidade-exec', 'chefe')->andReturn(true);

        $validator = new PlanoEntregaLifecycleAuthorizationValidator($planoRepo, $unidadeRepo);

        expect($validator->autorizarHomologacao('pe-1', 'chefe'))->toBe($plano);
    });

    test('nega quando não há chefia superior (só chefia da própria unidade executora)', function () {
        $plano = planoLifecycle('unidade-exec');

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findById')->once()->with('pe-1')->andReturn($plano);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')
            ->once()->with('unidade-exec', 'chefe-local')->andReturn(false);

        $validator = new PlanoEntregaLifecycleAuthorizationValidator($planoRepo, $unidadeRepo);

        expect(fn () => $validator->autorizarHomologacao('pe-1', 'chefe-local'))
            ->toThrow(ForbiddenException::class);
    });
});
