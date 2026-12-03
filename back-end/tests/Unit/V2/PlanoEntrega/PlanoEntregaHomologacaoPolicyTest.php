<?php

use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\PlanoEntregaHomologacaoPolicy;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->policy = new PlanoEntregaHomologacaoPolicy($this->unidadeRepo);
});

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaHomologacaoPolicy::isDispensadoDeHomologacao (RN34)', function () {

    test('dispensa quando a unidade é a própria unidade máxima (1 nível)', function () {
        $this->unidadeRepo->shouldReceive('linhaAscendente')
            ->once()->with('unidade-1')->andReturn(['unidade-1']);

        expect($this->policy->isDispensadoDeHomologacao('unidade-1'))->toBeTrue();
    });

    test('dispensa quando imediatamente subordinada à unidade máxima (2 níveis)', function () {
        $this->unidadeRepo->shouldReceive('linhaAscendente')
            ->once()->with('unidade-1')->andReturn(['unidade-maxima', 'unidade-1']);

        expect($this->policy->isDispensadoDeHomologacao('unidade-1'))->toBeTrue();
    });

    test('NÃO dispensa quando há unidade intermediária (3 níveis)', function () {
        $this->unidadeRepo->shouldReceive('linhaAscendente')
            ->once()->with('unidade-1')->andReturn(['raiz', 'intermediaria', 'unidade-1']);

        expect($this->policy->isDispensadoDeHomologacao('unidade-1'))->toBeFalse();
    });

    test('NÃO dispensa em hierarquia profunda (4+ níveis)', function () {
        $this->unidadeRepo->shouldReceive('linhaAscendente')
            ->once()->with('unidade-1')->andReturn(['raiz', 'n2', 'n3', 'unidade-1']);

        expect($this->policy->isDispensadoDeHomologacao('unidade-1'))->toBeFalse();
    });
});
