<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\EntregaSituacao;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaSituacaoPolicy;
use Carbon\Carbon;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->policy = new PlanoEntregaEntregaSituacaoPolicy();
});

describe('PlanoEntregaEntregaSituacaoPolicy - guards (RN43-65)', function () {

    test('iniciar só quando Incluída', function () {
        expect($this->policy->podeIniciar(EntregaSituacao::INCLUIDA))->toBeTrue()
            ->and($this->policy->podeIniciar(EntregaSituacao::EM_ANDAMENTO))->toBeFalse()
            ->and($this->policy->podeIniciar(EntregaSituacao::PAUSADA))->toBeFalse()
            ->and($this->policy->podeIniciar(EntregaSituacao::FINALIZADA))->toBeFalse();
    });

    test('pausar só quando Em andamento', function () {
        expect($this->policy->podePausar(EntregaSituacao::EM_ANDAMENTO))->toBeTrue()
            ->and($this->policy->podePausar(EntregaSituacao::INCLUIDA))->toBeFalse()
            ->and($this->policy->podePausar(EntregaSituacao::PAUSADA))->toBeFalse();
    });

    test('continuar só quando Pausada', function () {
        expect($this->policy->podeContinuar(EntregaSituacao::PAUSADA))->toBeTrue()
            ->and($this->policy->podeContinuar(EntregaSituacao::EM_ANDAMENTO))->toBeFalse();
    });

    test('finalizar quando Em andamento ou Pausada', function () {
        expect($this->policy->podeFinalizar(EntregaSituacao::EM_ANDAMENTO))->toBeTrue()
            ->and($this->policy->podeFinalizar(EntregaSituacao::PAUSADA))->toBeTrue()
            ->and($this->policy->podeFinalizar(EntregaSituacao::INCLUIDA))->toBeFalse()
            ->and($this->policy->podeFinalizar(EntregaSituacao::FINALIZADA))->toBeFalse();
    });

    test('cancelar finalização só quando Finalizada', function () {
        expect($this->policy->podeCancelarFinalizacao(EntregaSituacao::FINALIZADA))->toBeTrue()
            ->and($this->policy->podeCancelarFinalizacao(EntregaSituacao::EM_ANDAMENTO))->toBeFalse();
    });

    test('excluir quando Incluída, Em andamento ou Pausada', function () {
        expect($this->policy->podeExcluir(EntregaSituacao::INCLUIDA))->toBeTrue()
            ->and($this->policy->podeExcluir(EntregaSituacao::EM_ANDAMENTO))->toBeTrue()
            ->and($this->policy->podeExcluir(EntregaSituacao::PAUSADA))->toBeTrue()
            ->and($this->policy->podeExcluir(EntregaSituacao::FINALIZADA))->toBeFalse();
    });

    test('exige ausência de contribuição para excluir apenas quando Em andamento ou Pausada', function () {
        expect($this->policy->exigeAusenciaContribuicaoParaExcluir(EntregaSituacao::EM_ANDAMENTO))->toBeTrue()
            ->and($this->policy->exigeAusenciaContribuicaoParaExcluir(EntregaSituacao::PAUSADA))->toBeTrue()
            ->and($this->policy->exigeAusenciaContribuicaoParaExcluir(EntregaSituacao::INCLUIDA))->toBeFalse()
            ->and($this->policy->exigeAusenciaContribuicaoParaExcluir(EntregaSituacao::FINALIZADA))->toBeFalse();
    });
});

describe('PlanoEntregaEntregaSituacaoPolicy - situação complementar derivada (RN05-07)', function () {

    test('RN05 - Início atrasado: Incluída e hoje após a data prevista de início', function () {
        $hoje = Carbon::parse('2026-05-10');

        expect($this->policy->situacaoComplementar(EntregaSituacao::INCLUIDA, '2026-05-01', '2026-06-30', $hoje))
            ->toBe(PlanoEntregaEntregaSituacaoPolicy::COMPLEMENTAR_INICIO_ATRASADO);
    });

    test('RN05 - sem Início atrasado quando ainda dentro do prazo de início', function () {
        $hoje = Carbon::parse('2026-04-20');

        expect($this->policy->situacaoComplementar(EntregaSituacao::INCLUIDA, '2026-05-01', '2026-06-30', $hoje))
            ->toBeNull();
    });

    test('RN06 - Finalização atrasada: Em andamento e hoje após a data prevista de fim', function () {
        $hoje = Carbon::parse('2026-07-05');

        expect($this->policy->situacaoComplementar(EntregaSituacao::EM_ANDAMENTO, '2026-05-01', '2026-06-30', $hoje))
            ->toBe(PlanoEntregaEntregaSituacaoPolicy::COMPLEMENTAR_FINALIZACAO_ATRASADA);
    });

    test('RN07 - Pausada e Finalizada não recebem situação complementar', function () {
        $hoje = Carbon::parse('2026-07-05');

        expect($this->policy->situacaoComplementar(EntregaSituacao::PAUSADA, '2026-05-01', '2026-06-30', $hoje))->toBeNull()
            ->and($this->policy->situacaoComplementar(EntregaSituacao::FINALIZADA, '2026-05-01', '2026-06-30', $hoje))->toBeNull();
    });
});
