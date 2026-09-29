<?php

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeIntegranteRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function planoParaAutorizacao(string $criador, string $unidadeId): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->criacao_usuario_id = $criador;
    $plano->unidade_id = $unidadeId;

    return $plano;
}

describe('PlanoEntregaAuthorizationValidator::autorizarLeitura', function () {

    test('autoriza o criador do plano sem consultar hierarquia ou vínculo', function () {
        $plano = planoParaAutorizacao('criador-1', 'unidade-1');

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findByIdComRelacoes')->once()->with('pe-1')->andReturn($plano);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        $integranteRepo = Mockery::mock(UnidadeIntegranteRepository::class);
        $integranteRepo->shouldNotReceive('isUsuarioIntegranteAtivo');

        $validator = new PlanoEntregaAuthorizationValidator($planoRepo, $unidadeRepo, $integranteRepo);

        expect($validator->autorizarLeitura('pe-1', 'criador-1'))->toBe($plano);
    });

    test('#2288 RN03: autoriza integrante ativo (colaborador) da unidade do plano', function () {
        $plano = planoParaAutorizacao('criador-1', 'unidade-1');

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findByIdComRelacoes')->once()->with('pe-1')->andReturn($plano);

        $integranteRepo = Mockery::mock(UnidadeIntegranteRepository::class);
        $integranteRepo->shouldReceive('isUsuarioIntegranteAtivo')
            ->once()->with('unidade-1', 'colaborador-5')->andReturn(true);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        $validator = new PlanoEntregaAuthorizationValidator($planoRepo, $unidadeRepo, $integranteRepo);

        expect($validator->autorizarLeitura('pe-1', 'colaborador-5'))->toBe($plano);
    });

    test('#2288 RN03: autoriza gestor recursivo (unidade ascendente) quando não é integrante direto', function () {
        $plano = planoParaAutorizacao('criador-1', 'unidade-1');

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findByIdComRelacoes')->once()->with('pe-1')->andReturn($plano);

        $integranteRepo = Mockery::mock(UnidadeIntegranteRepository::class);
        $integranteRepo->shouldReceive('isUsuarioIntegranteAtivo')
            ->once()->with('unidade-1', 'gestor-9')->andReturn(false);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'gestor-9')->andReturn(true);

        $validator = new PlanoEntregaAuthorizationValidator($planoRepo, $unidadeRepo, $integranteRepo);

        expect($validator->autorizarLeitura('pe-1', 'gestor-9'))->toBe($plano);
    });

    test('nega quem não é dono, nem integrante, nem gestor', function () {
        $plano = planoParaAutorizacao('criador-1', 'unidade-1');

        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findByIdComRelacoes')->once()->with('pe-1')->andReturn($plano);

        $integranteRepo = Mockery::mock(UnidadeIntegranteRepository::class);
        $integranteRepo->shouldReceive('isUsuarioIntegranteAtivo')
            ->once()->with('unidade-1', 'estranho-7')->andReturn(false);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'estranho-7')->andReturn(false);

        $validator = new PlanoEntregaAuthorizationValidator($planoRepo, $unidadeRepo, $integranteRepo);

        expect(fn () => $validator->autorizarLeitura('pe-1', 'estranho-7'))
            ->toThrow(ForbiddenException::class);
    });

    test('lança NotFoundException quando o plano não existe', function () {
        $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
        $planoRepo->shouldReceive('findByIdComRelacoes')->once()->with('pe-x')->andReturn(null);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $unidadeRepo->shouldNotReceive('isUsuarioGestorRecursivo');

        $integranteRepo = Mockery::mock(UnidadeIntegranteRepository::class);
        $integranteRepo->shouldNotReceive('isUsuarioIntegranteAtivo');

        $validator = new PlanoEntregaAuthorizationValidator($planoRepo, $unidadeRepo, $integranteRepo);

        expect(fn () => $validator->autorizarLeitura('pe-x', 'usuario-1'))
            ->toThrow(NotFoundException::class);
    });
});

describe('PlanoEntrega::getOwnerIds', function () {

    test('retorna o criacao_usuario_id', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->criacao_usuario_id = 'criador-1';

        expect($plano->getOwnerIds())->toBe(['criador-1']);
    });

    test('retorna vazio quando criacao_usuario_id é nulo', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->criacao_usuario_id = null;

        expect($plano->getOwnerIds())->toBe([]);
    });
});
