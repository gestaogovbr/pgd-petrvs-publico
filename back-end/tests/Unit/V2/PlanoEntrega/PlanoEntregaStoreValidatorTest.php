<?php

use App\V2\PlanoEntrega\DTOs\PlanoEntregaStoreDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaStoreValidator;
use App\Repository\UnidadeRepository;
use App\Repository\ProgramaRepository;
use App\Repository\PlanoEntregaRepository;
use App\Models\Unidade;
use App\Models\Programa;
use App\Exceptions\ValidateException;
use App\Exceptions\ForbiddenException;
use Tests\TestCase;

uses(TestCase::class);

function buildPeStoreDTO(array $overrides = []): PlanoEntregaStoreDTO
{
    return PlanoEntregaStoreDTO::fromArray(array_merge([
        'nome' => 'Plano A',
        'unidade_id' => 'unidade-1',
        'programa_id' => 'programa-1',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
    ], $overrides), 'criador-1');
}

function unidadeExecutoraAtiva(): Unidade
{
    $unidade = Mockery::mock(Unidade::class)->makePartial();
    $unidade->data_inativacao = null;
    $unidade->executora = true;

    return $unidade;
}

beforeEach(function () {
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->programaRepo = Mockery::mock(ProgramaRepository::class);
    $this->planoRepo = Mockery::mock(PlanoEntregaRepository::class);

    $this->validator = new PlanoEntregaStoreValidator(
        $this->unidadeRepo,
        $this->programaRepo,
        $this->planoRepo,
    );
});

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaStoreValidator::validarAutorizacao', function () {

    test('lança ForbiddenException quando usuário não é gestor da unidade', function () {
        $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->with('unidade-1', 'criador-1', true)
            ->andReturnFalse();

        $this->validator->validarAutorizacao(buildPeStoreDTO());
    })->throws(ForbiddenException::class, 'Usuário sem atribuição de gestão na unidade executora do plano de entregas.');

    test('passa quando usuário é gestor recursivo da unidade', function () {
        $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')
            ->with('unidade-1', 'criador-1', true)
            ->andReturnTrue();

        $this->validator->validarAutorizacao(buildPeStoreDTO());

        expect(true)->toBeTrue();
    });
});

describe('PlanoEntregaStoreValidator::validar', function () {

    test('lança exceção quando unidade não encontrada', function () {
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturnNull();

        $this->validator->validar(buildPeStoreDTO());
    })->throws(ValidateException::class, 'A unidade informada não foi encontrada.');

    test('lança exceção quando unidade está inativa', function () {
        $unidade = Mockery::mock(Unidade::class)->makePartial();
        $unidade->data_inativacao = '2025-01-01';
        $unidade->executora = true;

        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn($unidade);

        $this->validator->validar(buildPeStoreDTO());
    })->throws(ValidateException::class, 'A unidade está inativa.');

    test('lança exceção quando unidade não é executora', function () {
        $unidade = Mockery::mock(Unidade::class)->makePartial();
        $unidade->data_inativacao = null;
        $unidade->executora = false;

        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn($unidade);

        $this->validator->validar(buildPeStoreDTO());
    })->throws(ValidateException::class, 'A unidade não está habilitada como executora.');

    test('lança exceção quando regramento não encontrado', function () {
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn(unidadeExecutoraAtiva());
        $this->programaRepo->shouldReceive('findById')->with('programa-1')->andReturnNull();

        $this->validator->validar(buildPeStoreDTO());
    })->throws(ValidateException::class, 'O Regramento informado não foi encontrado.');

    test('lança exceção quando data de início não é anterior à data de fim', function () {
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn(unidadeExecutoraAtiva());
        $this->programaRepo->shouldReceive('findById')->with('programa-1')->andReturn(Mockery::mock(Programa::class)->makePartial());

        $this->validator->validar(buildPeStoreDTO(['data_inicio' => '2026-06-30', 'data_fim' => '2026-06-30']));
    })->throws(ValidateException::class, 'A data de início deve ser anterior à data de fim.');

    test('lança exceção quando vigência excede 366 dias', function () {
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn(unidadeExecutoraAtiva());
        $this->programaRepo->shouldReceive('findById')->with('programa-1')->andReturn(Mockery::mock(Programa::class)->makePartial());

        $this->validator->validar(buildPeStoreDTO(['data_inicio' => '2026-01-01', 'data_fim' => '2027-01-31']));
    })->throws(ValidateException::class, 'O Plano de Entregas deve ter entre 1 e 366 dias.');

    test('lança exceção quando há sobreposição de período na unidade', function () {
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn(unidadeExecutoraAtiva());
        $this->programaRepo->shouldReceive('findById')->with('programa-1')->andReturn(Mockery::mock(Programa::class)->makePartial());
        $this->planoRepo->shouldReceive('existeSobreposicaoPeriodoNaUnidade')
            ->with('unidade-1', '2026-01-01', '2026-06-30')
            ->andReturnTrue();

        $this->validator->validar(buildPeStoreDTO());
    })->throws(ValidateException::class, 'Já existe Plano de Entregas para esta Unidade no período.');

    test('passa quando todos os requisitos são atendidos', function () {
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-1')->andReturn(unidadeExecutoraAtiva());
        $this->programaRepo->shouldReceive('findById')->with('programa-1')->andReturn(Mockery::mock(Programa::class)->makePartial());
        $this->planoRepo->shouldReceive('existeSobreposicaoPeriodoNaUnidade')
            ->with('unidade-1', '2026-01-01', '2026-06-30')
            ->andReturnFalse();

        $this->validator->validar(buildPeStoreDTO());

        expect(true)->toBeTrue();
    });
});
