<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Enums\EntregaSituacao;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoPolicy;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoStoreValidator;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoUpdateValidator;
use Carbon\Carbon;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(fn () => Mockery::close());

function entrega(bool $repeticaoAtiva = false, EntregaSituacao $situacao = EntregaSituacao::EM_ANDAMENTO): PlanoEntregaEntrega
{
    $e = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $e->repeticao_ativa = $repeticaoAtiva;
    $e->situacao = $situacao;

    return $e;
}

function progresso(string $id, string $ref, float $valor, string $createdAt, ?string $detalhe = null): PlanoEntregaEntregaProgresso
{
    $r = Mockery::mock(PlanoEntregaEntregaProgresso::class)->makePartial();
    $r->id = $id;
    $r->data_progresso = $ref;
    $r->realizado = ['quantitativo' => $valor];
    $r->registro_execucao = $detalhe;
    $r->created_at = Carbon::parse($createdAt);

    return $r;
}

describe('RegistroExecucaoStoreDTO', function () {
    test('normaliza campos (valor obrigatório) e detecta detalhamento', function () {
        $dto = RegistroExecucaoStoreDTO::fromArray(
            ['valor_atingido' => '12.5', 'data_referencia' => '2026-09-05', 'detalhamento' => 'ok'],
            'pe-1',
            'e-1',
        );

        expect($dto->valorAtingido)->toBe(12.5)
            ->and($dto->dataReferencia)->toBe('2026-09-05')
            ->and($dto->temDetalhamento())->toBeTrue();
    });

    test('detalhamento vazio é tratado como nulo (RN14)', function () {
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 5, 'data_referencia' => '2026-09-05', 'detalhamento' => ''], 'pe-1', 'e-1');

        expect($dto->valorAtingido)->toBe(5.0)
            ->and($dto->temDetalhamento())->toBeFalse();
    });
});

describe('RegistroExecucaoUpdateDTO', function () {
    test('carrega o estado final (valor + detalhamento)', function () {
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => 12, 'detalhamento' => 'novo'], 'pe-1', 'e-1', 'r-1');

        expect($dto->valorAtingido)->toBe(12.0)
            ->and($dto->temValorAtingido())->toBeTrue()
            ->and($dto->detalhamento)->toBe('novo')
            ->and($dto->temDetalhamento())->toBeTrue();
    });

    test('normaliza detalhamento vazio e valor nulo', function () {
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => null, 'detalhamento' => ''], 'pe-1', 'e-1', 'r-1');

        expect($dto->temValorAtingido())->toBeFalse()
            ->and($dto->temDetalhamento())->toBeFalse();
    });
});

describe('RegistroExecucaoStoreValidator', function () {
    test('bloqueia quando a Entrega está Finalizada (RN51)', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 5, 'data_referencia' => '2026-09-05'], 'pe-1', 'e-1');

        $validator->validar($dto, entrega(false, EntregaSituacao::FINALIZADA), [], 'QUANTIDADE');
    })->throws(ValidateException::class, 'Finalizada');

    test('recusa dois registros para a mesma data', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 20, 'data_referencia' => '2026-09-05', 'detalhamento' => 'x'], 'pe-1', 'e-1');
        $registros = [progresso('r1', '2026-09-05', 10.0, '2026-09-05 09:00:00')];

        $validator->validar($dto, entrega(false), $registros, 'QUANTIDADE');
    })->throws(ValidateException::class, 'Já existe um Registro de Execução para a data informada.');

    test('recusa valor menor que o último em meta cumulativa (RN17)', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 3, 'data_referencia' => '2026-09-06'], 'pe-1', 'e-1');
        $registros = [progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        $validator->validar($dto, entrega(false), $registros, 'QUANTIDADE');
    })->throws(ValidateException::class);

    test('aceita valor livre em meta com repetição (RN18)', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 3, 'data_referencia' => '2026-09-06'], 'pe-1', 'e-1');
        $registros = [progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        $validator->validar($dto, entrega(true), $registros, 'QUANTIDADE');
        expect(true)->toBeTrue();
    });

    test('sem detalhamento, recusa valor igual ao de referência (RN14/RN31)', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        // valor igual ao último (10), sem detalhamento → registro não agrega nada
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 10, 'data_referencia' => '2026-09-06'], 'pe-1', 'e-1');
        $registros = [progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        $validator->validar($dto, entrega(false), $registros, 'QUANTIDADE');
    })->throws(ValidateException::class, 'diferente do valor já registrado');

    test('com detalhamento, aceita valor igual ao de referência (RN14/RN31)', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 10, 'data_referencia' => '2026-09-06', 'detalhamento' => 'ajuste textual'], 'pe-1', 'e-1');
        $registros = [progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        $validator->validar($dto, entrega(false), $registros, 'QUANTIDADE');
        expect(true)->toBeTrue();
    });

    test('sem detalhamento, aceita valor diferente do de referência (RN14/RN31)', function () {
        $validator = new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy());
        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 15, 'data_referencia' => '2026-09-06'], 'pe-1', 'e-1');
        $registros = [progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00')];

        $validator->validar($dto, entrega(false), $registros, 'QUANTIDADE');
        expect(true)->toBeTrue();
    });
});

describe('RegistroExecucaoUpdateValidator', function () {
    test('recusa mudança de valor em registro que não é o último (RN44-46)', function () {
        $validator = new RegistroExecucaoUpdateValidator(new RegistroExecucaoPolicy());
        $r1 = progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00');
        $r2 = progresso('r2', '2026-09-10', 20.0, '2026-09-10 09:00:00');
        // muda o valor de r1 (10 → 15); r1 não é o último → bloqueia
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => 15, 'detalhamento' => 'x'], 'pe-1', 'e-1', 'r1');

        $validator->validar($dto, entrega(false), $r1, [$r1, $r2], 'QUANTIDADE');
    })->throws(ValidateException::class, 'último Registro');

    test('permite editar detalhamento em qualquer registro mantendo o valor (RN43)', function () {
        $validator = new RegistroExecucaoUpdateValidator(new RegistroExecucaoPolicy());
        $r1 = progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00');
        $r2 = progresso('r2', '2026-09-10', 20.0, '2026-09-10 09:00:00');
        // valor final igual ao salvo (10) → não é mudança de valor; só detalhamento
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => 10, 'detalhamento' => 'ajuste'], 'pe-1', 'e-1', 'r1');

        $validator->validar($dto, entrega(false), $r1, [$r1, $r2], 'QUANTIDADE');
        expect(true)->toBeTrue();
    });

    test('permite mudar o valor no último registro (RN44-46)', function () {
        $validator = new RegistroExecucaoUpdateValidator(new RegistroExecucaoPolicy());
        $r1 = progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00');
        $r2 = progresso('r2', '2026-09-10', 20.0, '2026-09-10 09:00:00');
        // muda o valor de r2 (último) para 30, cumulativo → válido
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => 30, 'detalhamento' => null], 'pe-1', 'e-1', 'r2');

        $validator->validar($dto, entrega(false), $r2, [$r1, $r2], 'QUANTIDADE');
        expect(true)->toBeTrue();
    });

    test('sem detalhamento, recusa valor final igual ao de referência (RN14/RN31)', function () {
        $validator = new RegistroExecucaoUpdateValidator(new RegistroExecucaoPolicy());
        $r1 = progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00');
        $r2 = progresso('r2', '2026-09-10', 20.0, '2026-09-10 09:00:00', 'tinha texto');
        // edita r2 removendo o detalhamento e mantendo valor 20 = vizinho? referência é r1(10);
        // aqui valor 10 igual à referência e sem detalhamento → inválido
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => 10, 'detalhamento' => null], 'pe-1', 'e-1', 'r2');

        $validator->validar($dto, entrega(false), $r2, [$r1, $r2], 'QUANTIDADE');
    })->throws(ValidateException::class, 'diferente do valor já registrado');

    test('recusa registro final sem valor e sem detalhamento (RN14)', function () {
        $validator = new RegistroExecucaoUpdateValidator(new RegistroExecucaoPolicy());
        $r1 = progresso('r1', '2026-09-01', 10.0, '2026-09-01 09:00:00', 'texto');
        $dto = RegistroExecucaoUpdateDTO::fromArray(['valor_atingido' => null, 'detalhamento' => null], 'pe-1', 'e-1', 'r1');

        $validator->validar($dto, entrega(false), $r1, [$r1], 'QUANTIDADE');
    })->throws(ValidateException::class);
});
