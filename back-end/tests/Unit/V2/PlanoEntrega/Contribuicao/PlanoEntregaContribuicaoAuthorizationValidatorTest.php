<?php

namespace Tests\Unit\V2\PlanoEntrega\Contribuicao;

use App\Exceptions\ForbiddenException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Contribuicao\Enums\ContribuicaoEscopoEnum;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoAuthorizationValidator;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->contribuicaoRepo = Mockery::mock(PlanoEntregaContribuicaoRepository::class);

    $this->validator = new PlanoEntregaContribuicaoAuthorizationValidator(
        $this->planoRepo,
        $this->unidadeRepo,
        $this->contribuicaoRepo,
    );

    $this->plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $this->plano->unidade_id = 'unidade-1';
});

afterEach(function () {
    Mockery::close();
});

test('chefia recursiva recebe escopo COMPLETO', function () {
    $this->planoRepo->shouldReceive('findById')->with('pe-1')->andReturn($this->plano);
    $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->with('unidade-1', 'u1')->andReturn(true);
    $this->contribuicaoRepo->shouldNotReceive('participantesDaUnidade');

    $escopo = $this->validator->autorizarGestao('pe-1', 'u1');

    expect($escopo->ehCompleto())->toBeTrue();
    expect($escopo->escopo)->toBe(ContribuicaoEscopoEnum::COMPLETO);
    expect($escopo->plano)->toBe($this->plano);
});

test('participante da unidade (não chefia) recebe escopo PROPRIA_COLUNA', function () {
    $this->planoRepo->shouldReceive('findById')->with('pe-1')->andReturn($this->plano);
    $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->with('unidade-1', 'u1')->andReturn(false);
    $this->contribuicaoRepo->shouldReceive('participantesDaUnidade')->with('unidade-1')->once()->andReturn([
        ['id' => 'u2', 'nome' => 'Bia'],
        ['id' => 'u1', 'nome' => 'Ana'],
    ]);

    $escopo = $this->validator->autorizarGestao('pe-1', 'u1');

    expect($escopo->ehPropriaColuna())->toBeTrue();
    expect($escopo->escopo)->toBe(ContribuicaoEscopoEnum::PROPRIA_COLUNA);
});

test('integrante ativo que não está em participantesDaUnidade (RN05) recebe 403', function () {
    $this->planoRepo->shouldReceive('findById')->with('pe-1')->andReturn($this->plano);
    $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->with('unidade-1', 'u1')->andReturn(false);
    // Mesmo sendo integrante ativo da unidade, fora da lista RN05 não é participante.
    $this->contribuicaoRepo->shouldReceive('participantesDaUnidade')->with('unidade-1')->once()->andReturn([
        ['id' => 'u2', 'nome' => 'Bia'],
    ]);

    $this->validator->autorizarGestao('pe-1', 'u1');
})->throws(ForbiddenException::class);

test('usuário sem vínculo com a unidade recebe 403', function () {
    $this->planoRepo->shouldReceive('findById')->with('pe-1')->andReturn($this->plano);
    $this->unidadeRepo->shouldReceive('isUsuarioGestorRecursivo')->with('unidade-1', 'u1')->andReturn(false);
    $this->contribuicaoRepo->shouldReceive('participantesDaUnidade')->with('unidade-1')->once()->andReturn([]);

    $this->validator->autorizarGestao('pe-1', 'u1');
})->throws(ForbiddenException::class);

test('plano inexistente recebe 404', function () {
    $this->planoRepo->shouldReceive('findById')->with('pe-x')->andReturn(null);

    $this->validator->autorizarGestao('pe-x', 'u1');
})->throws(\App\Exceptions\NotFoundException::class);
