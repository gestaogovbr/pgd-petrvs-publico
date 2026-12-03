<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use App\Enums\EntregaSituacao;
use App\Enums\TipoMeta;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\CalculadoraRegistrosExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\OperacaoRegistroExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegistroExecucaoDominio;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoStatusPolicy;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoValidator;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoValorValidator;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use Tests\TestCase;

uses(TestCase::class);

const VALIDATOR_INICIO_ENTREGA = '2026-01-01';
const VALIDATOR_FIM_ENTREGA = '2026-12-31';

function registroValidator(
    string $inicio,
    string $fim,
    ?float $realizado,
    ?float $acumulado = null,
    ?string $id = null,
    ?string $detalhamento = 'execução',
): RegistroExecucaoDominio {
    return new RegistroExecucaoDominio(
        id: $id,
        periodoInicio: $inicio,
        periodoFim: $fim,
        realizadoInformado: $realizado,
        acumuladoInformado: $acumulado,
        detalhamento: $detalhamento,
    );
}

/** @return array<int, RegistroExecucaoDominio> r1 (10), r2 (20) e r3 (5) */
function existentesValidator(): array
{
    return [
        registroValidator('2026-01-01', '2026-01-10', 10.0, id: 'r1'),
        registroValidator('2026-01-11', '2026-01-20', 20.0, id: 'r2'),
        registroValidator('2026-02-01', '2026-02-10', 5.0, id: 'r3'),
    ];
}

function planoComStatus(string $status): PlanoEntrega
{
    $plano = new PlanoEntrega();
    $plano->status = $status;

    return $plano;
}

function entregaComSituacao(EntregaSituacao $situacao): PlanoEntregaEntrega
{
    $entrega = new PlanoEntregaEntrega();
    $entrega->situacao = $situacao;

    return $entrega;
}

beforeEach(function () {
    $this->policy = new RegistroExecucaoStatusPolicy(new PlanoEntregaStatusPolicy());
    $this->validator = new RegistroExecucaoValidator($this->policy, new RegistroExecucaoValorValidator(), new CalculadoraRegistrosExecucao());
    $this->validar = fn (RegistroExecucaoDominio $registro, array $existentes = [], ?string $fim = VALIDATOR_FIM_ENTREGA) => $this->validator->validarRegistro(
        $registro,
        $existentes,
        VALIDATOR_INICIO_ENTREGA,
        $fim,
        TipoMeta::QUANTIDADE,
    );
});

describe('RegistroExecucaoStatusPolicy', function () {
    test('permite registro com Plano Em Execução e Entrega não Finalizada', function () {
        expect($this->policy->permiteRegistro(planoComStatus('ATIVO'), entregaComSituacao(EntregaSituacao::EM_ANDAMENTO)))->toBeTrue();
    });

    test('não permite registro com Plano fora de execução', function () {
        expect($this->policy->permiteRegistro(planoComStatus('INCLUIDO'), entregaComSituacao(EntregaSituacao::EM_ANDAMENTO)))->toBeFalse();
    });

    test('não permite registro em Entrega Finalizada', function () {
        expect($this->policy->permiteRegistro(planoComStatus('ATIVO'), entregaComSituacao(EntregaSituacao::FINALIZADA)))->toBeFalse();
    });
});

describe('RegistroExecucaoValidator::validarStatus', function () {
    test('aceita Plano Em Execução e Entrega não Finalizada', function () {
        $this->validator->validarStatus(planoComStatus('ATIVO'), entregaComSituacao(EntregaSituacao::EM_ANDAMENTO), OperacaoRegistroExecucao::INCLUIR);
    })->throwsNoExceptions();

    test('rejeita Plano fora de execução', function () {
        $this->validator->validarStatus(planoComStatus('INCLUIDO'), entregaComSituacao(EntregaSituacao::EM_ANDAMENTO), OperacaoRegistroExecucao::INCLUIR);
    })->throws(ValidateException::class, 'Só é possível registrar execução quando o Plano de Entregas está Em Execução.');

    test('rejeita Entrega Finalizada citando a operação', function (OperacaoRegistroExecucao $operacao) {
        $this->validator->validarStatus(planoComStatus('ATIVO'), entregaComSituacao(EntregaSituacao::FINALIZADA), $operacao);
    })->with([
        OperacaoRegistroExecucao::INCLUIR,
        OperacaoRegistroExecucao::EDITAR,
        OperacaoRegistroExecucao::EXCLUIR,
    ])->throws(ValidateException::class, 'Registros de Execução em uma Entrega Finalizada.');
});

describe('RegistroExecucaoValidator::validarRegistro - período', function () {
    test('período válido e sem sobreposição passa', function () {
        ($this->validar)(registroValidator('2026-01-21', '2026-01-31', 5.0), existentesValidator());
    })->throwsNoExceptions();

    test('interseção de 1 dia com outro registro é rejeitada', function () {
        ($this->validar)(registroValidator('2026-01-20', '2026-01-25', 5.0), existentesValidator());
    })->throws(ValidateException::class, RegistroExecucaoValidator::MSG_SOBREPOSICAO);

    test('período fora do prazo da Entrega é rejeitado', function () {
        ($this->validar)(registroValidator('2026-12-25', '2027-01-05', 5.0));
    })->throws(ValidateException::class, 'O período do registro deve estar dentro do período da Entrega.');

    test('início antes do início da Entrega é rejeitado', function () {
        ($this->validar)(registroValidator('2025-12-25', '2026-01-05', 5.0));
    })->throws(ValidateException::class, 'O período do registro deve estar dentro do período da Entrega.');

    test('início posterior ao fim do período é rejeitado', function () {
        ($this->validar)(registroValidator('2026-03-10', '2026-03-01', 5.0));
    })->throws(ValidateException::class, 'A data de início do período não pode ser posterior à data de fim.');

    test('Entrega sem data de fim não limita o fim do período', function () {
        ($this->validar)(registroValidator('2026-06-01', '2030-12-31', 1.0), [], null);
    })->throwsNoExceptions();

    test('Entrega sem data de fim ainda limita o início do período', function () {
        ($this->validar)(registroValidator('2025-12-01', '2026-01-10', 1.0), [], null);
    })->throws(ValidateException::class, 'O período do registro deve estar dentro do período da Entrega.');
});

describe('RegistroExecucaoValidator::validarRegistro - inclusão', function () {
    test('rejeita acumulado menor que o acumulado anterior', function () {
        ($this->validar)(registroValidator('2026-01-21', '2026-01-31', null, acumulado: 25.0), existentesValidator());
    })->throws(ValidateException::class, RegistroExecucaoValorValidator::MSG_ACUMULADO_MENOR);

    test('aceita acumulado maior que o anterior', function () {
        ($this->validar)(registroValidator('2026-01-21', '2026-01-31', null, acumulado: 35.0), existentesValidator());
    })->throwsNoExceptions();

    test('rejeita realizado 0 sem detalhamento', function () {
        ($this->validar)(registroValidator('2026-01-21', '2026-01-31', 0.0, detalhamento: null), existentesValidator());
    })->throws(ValidateException::class, 'O Detalhamento da Execução é obrigatório quando o realizado do período é 0.');

    test('rejeita acumulado igual ao anterior sem detalhamento (equivale a realizado 0)', function () {
        ($this->validar)(registroValidator('2026-01-21', '2026-01-31', null, acumulado: 30.0, detalhamento: '  '), existentesValidator());
    })->throws(ValidateException::class, 'O Detalhamento da Execução é obrigatório quando o realizado do período é 0.');
});

describe('RegistroExecucaoValidator::validarRegistro - edição', function () {
    test('aceita manter o mesmo período (ignora o próprio registro na sobreposição)', function () {
        ($this->validar)(registroValidator('2026-01-11', '2026-01-20', 25.0, id: 'r2'), existentesValidator());
    })->throwsNoExceptions();

    test('rejeita sobreposição com outro registro', function () {
        ($this->validar)(registroValidator('2026-01-10', '2026-01-20', 25.0, id: 'r2'), existentesValidator());
    })->throws(ValidateException::class, RegistroExecucaoValidator::MSG_SOBREPOSICAO);

    test('aceita edição que reduz o próprio acumulado (o próprio registro não entra no anterior)', function () {
        ($this->validar)(registroValidator('2026-01-11', '2026-01-20', null, acumulado: 15.0, id: 'r2'), existentesValidator());
    })->throwsNoExceptions();

    test('rejeita acumulado menor que o anterior dos demais registros', function () {
        ($this->validar)(registroValidator('2026-01-11', '2026-01-20', null, acumulado: 9.0, id: 'r2'), existentesValidator());
    })->throws(ValidateException::class, RegistroExecucaoValorValidator::MSG_ACUMULADO_MENOR);

    test('aceita realizado 0 com detalhamento', function () {
        ($this->validar)(registroValidator('2026-01-11', '2026-01-20', 0.0, id: 'r2', detalhamento: 'sem avanço no período'), existentesValidator());
    })->throwsNoExceptions();
});
