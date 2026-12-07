<?php

use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->policy = new PlanoEntregaStatusPolicy();
});

describe('PlanoEntregaStatusPolicy::podeTransicionar', function () {

    test('permite Rascunho para Aguardando Homologação e Em Execução', function () {
        expect($this->policy->podeTransicionar('INCLUIDO', 'HOMOLOGANDO'))->toBeTrue()
            ->and($this->policy->podeTransicionar('INCLUIDO', 'ATIVO'))->toBeTrue();
    });

    test('permite Aguardando Homologação voltar para Rascunho ou avançar para Em Execução', function () {
        expect($this->policy->podeTransicionar('HOMOLOGANDO', 'INCLUIDO'))->toBeTrue()
            ->and($this->policy->podeTransicionar('HOMOLOGANDO', 'ATIVO'))->toBeTrue();
    });

    test('nega transições inválidas', function () {
        expect($this->policy->podeTransicionar('INCLUIDO', 'AVALIADO'))->toBeFalse()
            ->and($this->policy->podeTransicionar('ATIVO', 'INCLUIDO'))->toBeFalse()
            ->and($this->policy->podeTransicionar('AVALIADO', 'INCLUIDO'))->toBeFalse();
    });

    test('mapeia Em Execução <-> Aguardando Avaliação (CONCLUIDO) e Avaliado', function () {
        expect($this->policy->podeTransicionar('ATIVO', 'CONCLUIDO'))->toBeTrue()
            ->and($this->policy->podeTransicionar('CONCLUIDO', 'AVALIADO'))->toBeTrue()
            ->and($this->policy->podeTransicionar('CONCLUIDO', 'ATIVO'))->toBeTrue()
            ->and($this->policy->podeTransicionar('AVALIADO', 'CONCLUIDO'))->toBeTrue();
    });
});

describe('PlanoEntregaStatusPolicy - labels e guards', function () {

    test('retorna rótulos legíveis', function () {
        expect($this->policy->label('INCLUIDO'))->toBe('Rascunho')
            ->and($this->policy->label('HOMOLOGANDO'))->toBe('Aguardando Homologação')
            ->and($this->policy->label('ATIVO'))->toBe('Em Execução')
            ->and($this->policy->label('CONCLUIDO'))->toBe('Aguardando Avaliação')
            ->and($this->policy->label('AVALIADO'))->toBe('Avaliado');
    });

    test('guards de status', function () {
        expect($this->policy->isRascunho('INCLUIDO'))->toBeTrue()
            ->and($this->policy->isAguardandoHomologacao('HOMOLOGANDO'))->toBeTrue()
            ->and($this->policy->isEmExecucao('ATIVO'))->toBeTrue()
            ->and($this->policy->isAguardandoAvaliacao('CONCLUIDO'))->toBeTrue()
            ->and($this->policy->isAvaliado('AVALIADO'))->toBeTrue()
            ->and($this->policy->isRascunho('ATIVO'))->toBeFalse();
    });
});
