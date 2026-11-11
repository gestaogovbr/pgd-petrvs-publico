<?php

use App\Enums\ConsultaCpfSiapeCodigo;
use App\Exceptions\ErrorDataSiapeException;
use App\Exceptions\ErrorDataSiapeFaultCodeException;
use App\Services\Siape\MensagemConsultaServidorSiape;

test('issue 2657 - codigo de falha reconhece ausencia pela cadeia tipada sem comparar mensagem', function (Throwable $falha, ConsultaCpfSiapeCodigo $codigo): void {
    expect(MensagemConsultaServidorSiape::codigoFalha($falha))->toBe($codigo);
})->with([
    'ausencia direta' => fn () => [
        new ErrorDataSiapeFaultCodeException('Diagnóstico sintético'),
        ConsultaCpfSiapeCodigo::NAO_LOCALIZADO,
    ],
    'ausencia encapsulada' => fn () => [
        new ErrorDataSiapeException('Orientação de negócio', 0,
            new Exception('Causa intermediária', 0, new ErrorDataSiapeFaultCodeException('Outro texto'))),
        ConsultaCpfSiapeCodigo::NAO_LOCALIZADO,
    ],
    'mensagem identica sem causa tipada' => fn () => [
        new RuntimeException(MensagemConsultaServidorSiape::DADOS_FUNCIONAIS_AUSENTES),
        ConsultaCpfSiapeCodigo::FALHA_COMUNICACAO,
    ],
    'falha de transporte' => fn () => [
        new RuntimeException('Timeout sintético'),
        ConsultaCpfSiapeCodigo::FALHA_COMUNICACAO,
    ],
    'erro de tipagem' => fn () => [
        new TypeError('Erro sintético'),
        ConsultaCpfSiapeCodigo::FALHA_COMUNICACAO,
    ],
]);
