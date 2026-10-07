<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Enums\EntregaSituacao;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoPolicy;
use Carbon\Carbon;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(fn () => Mockery::close());

function entregaComRepeticao(bool $repeticaoAtiva, EntregaSituacao $situacao = EntregaSituacao::EM_ANDAMENTO): PlanoEntregaEntrega
{
    $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $entrega->repeticao_ativa = $repeticaoAtiva;
    $entrega->situacao = $situacao;

    return $entrega;
}

function registro(string $id, string $dataReferencia, float $valor, string $createdAt): PlanoEntregaEntregaProgresso
{
    $r = Mockery::mock(PlanoEntregaEntregaProgresso::class)->makePartial();
    $r->id = $id;
    $r->data_progresso = $dataReferencia;
    $r->realizado = ['quantitativo' => $valor];
    $r->created_at = Carbon::parse($createdAt);

    return $r;
}

describe('RegistroExecucaoPolicy ciclo de vida', function () {
    test('bloqueia registro quando a Entrega está Finalizada (RN51)', function () {
        $policy = new RegistroExecucaoPolicy();
        expect($policy->permiteRegistro(entregaComRepeticao(false, EntregaSituacao::FINALIZADA)))->toBeFalse();
    });

    test('permite registro quando a Entrega não está Finalizada (RN50/52)', function () {
        $policy = new RegistroExecucaoPolicy();
        expect($policy->permiteRegistro(entregaComRepeticao(false, EntregaSituacao::EM_ANDAMENTO)))->toBeTrue();
    });
});

describe('RegistroExecucaoPolicy valor atingido - cumulativa (RN17/RN25)', function () {
    test('exige valor >= último quando não retroativo (RN17)', function () {
        $policy = new RegistroExecucaoPolicy();
        $registros = [registro('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 12.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeTrue();
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 8.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeFalse();
    });

    test('registro retroativo cumulativo exige valor entre o anterior e o próximo (RN25)', function () {
        $policy = new RegistroExecucaoPolicy();
        $registros = [
            registro('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00'),
            registro('r2', '2026-09-10', 20.0, '2026-09-10 09:00:00'),
        ];

        // data retroativa entre r1(10) e r2(20) → deve ser 10 <= valor < 20
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 15.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeTrue();
        // igual ao anterior: válido (limite inferior inclusivo, alinhado à RN17)
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 10.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeTrue();
        // menor que o anterior: inválido
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 8.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeFalse();
        // >= próximo: inválido
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 20.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeFalse();
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 25.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeFalse();
    });

    test('registro retroativo antes do primeiro registro só limita pelo próximo (RN25)', function () {
        $policy = new RegistroExecucaoPolicy();
        $registros = [registro('r2', '2026-09-10', 20.0, '2026-09-10 09:00:00')];

        // sem anterior: apenas valor < próximo(20)
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 5.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeTrue();
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(false), 20.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeFalse();
    });

    test('default é zero quando não há registros (RN16)', function () {
        $policy = new RegistroExecucaoPolicy();
        expect($policy->valorAtingidoAtual([], 'QUANTIDADE'))->toBe(0.0);
    });
});

describe('RegistroExecucaoPolicy valor atingido - repetição (RN18)', function () {
    test('permite qualquer valor quando repeticao_ativa', function () {
        $policy = new RegistroExecucaoPolicy();
        $registros = [registro('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(true), 3.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeTrue();
        expect($policy->valorAtingidoValidoParaInclusao(entregaComRepeticao(true), 30.0, '2026-09-05', $registros, 'QUANTIDADE'))->toBeTrue();
    });
});

describe('RegistroExecucaoPolicy último registro (RN46)', function () {
    test('identifica o último por created_at, não por data de referência', function () {
        $policy = new RegistroExecucaoPolicy();
        // r2 tem data de referência anterior mas foi criado depois → é o último
        $r1 = registro('r1', '2026-09-10', 20.0, '2026-09-10 09:00:00');
        $r2 = registro('r2', '2026-09-05', 8.0, '2026-09-11 09:00:00');
        $registros = [$r1, $r2];

        expect($policy->ultimoRegistroPorCriacao($registros)->id)->toBe('r2');
        expect($policy->podeEditarValor($r2, $registros, 'QUANTIDADE'))->toBeTrue();
        expect($policy->podeEditarValor($r1, $registros, 'QUANTIDADE'))->toBeFalse();
    });

    test('registroMaisRecentePorReferencia usa a data informada (RN15)', function () {
        $policy = new RegistroExecucaoPolicy();
        $r1 = registro('r1', '2026-09-10', 20.0, '2026-09-01 09:00:00');
        $r2 = registro('r2', '2026-09-05', 8.0, '2026-09-11 09:00:00');

        expect($policy->registroMaisRecentePorReferencia([$r1, $r2])->id)->toBe('r1');
        expect($policy->valorAtingidoAtual([$r1, $r2], 'QUANTIDADE'))->toBe(20.0);
    });
});
