<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio;

use App\Exceptions\ValidateException;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\CalculadoraRegistrosExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegistroExecucaoDominio;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoValorValidator;
use App\Enums\TipoMeta;
use Tests\TestCase;

uses(TestCase::class);

function registroRealizado(
    string $periodoInicio,
    string $periodoFim,
    float $realizado,
    ?string $id = null,
    ?string $detalhamento = 'execução',
): RegistroExecucaoDominio {
    return new RegistroExecucaoDominio(
        id: $id,
        periodoInicio: $periodoInicio,
        periodoFim: $periodoFim,
        realizadoInformado: $realizado,
        acumuladoInformado: null,
        detalhamento: $realizado == 0.0 ? ($detalhamento ?? 'detalhe') : $detalhamento,
    );
}

function registroAcumulado(
    string $periodoInicio,
    string $periodoFim,
    float $acumulado,
    ?string $id = null,
    ?string $detalhamento = 'execução',
): RegistroExecucaoDominio {
    return new RegistroExecucaoDominio(
        id: $id,
        periodoInicio: $periodoInicio,
        periodoFim: $periodoFim,
        realizadoInformado: null,
        acumuladoInformado: $acumulado,
        detalhamento: $detalhamento,
    );
}

describe('CalculadoraRegistrosExecucao - incluir em sequência', function () {
    test('4, 2, 4 produz acumulados 4, 6, 10', function () {
        $calculadora = new CalculadoraRegistrosExecucao();

        $registros = [
            registroRealizado('2026-02-01', '2026-02-28', 2),
            registroRealizado('2026-03-01', '2026-03-31', 4),
            registroRealizado('2026-01-01', '2026-01-31', 4),
        ];

        $resultado = $calculadora->recalcular($registros);

        expect($resultado)->toHaveCount(3)
            ->and($resultado[0]['acumulado'])->toBe(4.0)
            ->and($resultado[1]['acumulado'])->toBe(6.0)
            ->and($resultado[2]['acumulado'])->toBe(10.0)
            ->and($resultado[0]['realizado_periodo'])->toBe(4.0)
            ->and($resultado[1]['realizado_periodo'])->toBe(2.0)
            ->and($resultado[2]['realizado_periodo'])->toBe(4.0);
    });
});

describe('CalculadoraRegistrosExecucao - entrada por acumulado', function () {
    test('acumulado informado deriva realizado = acumulado - anterior', function () {
        $calculadora = new CalculadoraRegistrosExecucao();

        $registros = [
            registroRealizado('2026-01-01', '2026-01-31', 4),
            registroAcumulado('2026-02-01', '2026-02-28', 9.5),
        ];

        $resultado = $calculadora->recalcular($registros);

        expect($resultado[1]['realizado_periodo'])->toBe(5.5)
            ->and($resultado[1]['acumulado'])->toBe(9.5);
    });

    test('acumulado igual ao anterior produz realizado 0', function () {
        $calculadora = new CalculadoraRegistrosExecucao();

        $registros = [
            registroRealizado('2026-01-01', '2026-01-31', 4),
            registroAcumulado('2026-02-01', '2026-02-28', 4),
        ];

        $resultado = $calculadora->recalcular($registros);

        expect($resultado[1]['realizado_periodo'])->toBe(0.0)
            ->and($resultado[1]['acumulado'])->toBe(4.0);
    });
});

describe('CalculadoraRegistrosExecucao - editar e excluir no meio', function () {
    test('editar no meio recalcula posteriores', function () {
        $calculadora = new CalculadoraRegistrosExecucao();

        $registros = [
            registroRealizado('2026-01-01', '2026-01-31', 4, 'r1'),
            registroRealizado('2026-02-01', '2026-02-29', 2, 'r2'),
            registroRealizado('2026-03-01', '2026-03-31', 4, 'r3'),
        ];

        $registros[1] = registroRealizado('2026-02-01', '2026-02-29', 6, 'r2');

        $resultado = $calculadora->recalcular($registros);

        expect($resultado[1]['acumulado'])->toBe(10.0)
            ->and($resultado[2]['acumulado'])->toBe(14.0)
            ->and($resultado[2]['realizado_periodo'])->toBe(4.0);
    });

    test('excluir no meio recalcula posteriores', function () {
        $calculadora = new CalculadoraRegistrosExecucao();

        $registros = [
            registroRealizado('2026-01-01', '2026-01-31', 4, 'r1'),
            registroRealizado('2026-02-01', '2026-02-29', 2, 'r2'),
            registroRealizado('2026-03-01', '2026-03-31', 4, 'r3'),
        ];

        unset($registros[1]);

        $resultado = $calculadora->recalcular(array_values($registros));

        expect($resultado)->toHaveCount(2)
            ->and($resultado[1]['acumulado'])->toBe(8.0);
    });

});

describe('RegistroExecucaoValorValidator', function () {
    test('rejeita quando realizado e acumulado são informados juntos', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = new RegistroExecucaoDominio(
            id: null,
            periodoInicio: '2026-01-01',
            periodoFim: '2026-01-31',
            realizadoInformado: 5.0,
            acumuladoInformado: 5.0,
        );

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);
    })->throws(ValidateException::class);

    test('limite 999.999,99 para QUANTIDADE', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroRealizado('2026-01-01', '2026-01-31', 1000000.0);

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);
    })->throws(ValidateException::class, 'O valor inserido não pode ser maior que 999.999,99.');

    test('aceita valor no limite 999.999,99 para QUANTIDADE', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroRealizado('2026-01-01', '2026-01-31', 999999.99);

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);

        expect(true)->toBeTrue();
    });

    test('limite 999,99 para PORCENTAGEM', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroRealizado('2026-01-01', '2026-01-31', 1000.0);

        $validator->validar($registro, TipoMeta::PORCENTAGEM, null);
    })->throws(ValidateException::class, 'O valor inserido não pode ser maior que 999,99.');

    test('rejeita mais de 2 casas decimais', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroRealizado('2026-01-01', '2026-01-31', 1.999);

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);
    })->throws(ValidateException::class, 'O valor inserido deve ter no máximo 2 casas decimais.');

    test('rejeita realizado negativo em registro novo', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroRealizado('2026-01-01', '2026-01-31', -1.0);

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);
    })->throws(ValidateException::class, 'O valor inserido não pode ser negativo.');

    test('exige detalhamento quando realizado é 0', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = new RegistroExecucaoDominio(
            id: null,
            periodoInicio: '2026-01-01',
            periodoFim: '2026-01-31',
            realizadoInformado: 0.0,
            acumuladoInformado: null,
            detalhamento: null,
        );

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);
    })->throws(ValidateException::class, 'O Detalhamento da Execução é obrigatório quando o realizado do período é 0.');

    test('aceita realizado 0 com detalhamento', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = new RegistroExecucaoDominio(
            id: null,
            periodoInicio: '2026-01-01',
            periodoFim: '2026-01-31',
            realizadoInformado: 0.0,
            acumuladoInformado: null,
            detalhamento: 'sem execução no período',
        );

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);

        expect(true)->toBeTrue();
    });

    test('limita detalhamento a 1000 caracteres', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = new RegistroExecucaoDominio(
            id: null,
            periodoInicio: '2026-01-01',
            periodoFim: '2026-01-31',
            realizadoInformado: 1.0,
            acumuladoInformado: null,
            detalhamento: str_repeat('a', 1001),
        );

        $validator->validar($registro, TipoMeta::QUANTIDADE, null);
    })->throws(ValidateException::class, 'O Detalhamento da Execução não pode ter mais que 1000 caracteres.');

    test('acumulado menor que o anterior é rejeitado com mensagem específica', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroAcumulado('2026-02-01', '2026-02-28', 3.0);

        $validator->validar($registro, TipoMeta::QUANTIDADE, 5.0);
    })->throws(ValidateException::class, RegistroExecucaoValorValidator::MSG_ACUMULADO_MENOR);

    test('acumulado igual ao anterior equivale a realizado 0 e exige detalhamento', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroAcumulado('2026-02-01', '2026-02-28', 5.0, detalhamento: null);

        $validator->validar($registro, TipoMeta::QUANTIDADE, 5.0);
    })->throws(ValidateException::class, 'O Detalhamento da Execução é obrigatório quando o realizado do período é 0.');

    test('acumulado igual ao anterior passa com detalhamento', function () {
        $validator = new RegistroExecucaoValorValidator();

        $registro = registroAcumulado('2026-02-01', '2026-02-28', 5.0, detalhamento: 'sem alteração');

        $validator->validar($registro, TipoMeta::QUANTIDADE, 5.0);

        expect(true)->toBeTrue();
    });
});

describe('CalculadoraRegistrosExecucao - acumuladoAnterior', function () {
    beforeEach(function () {
        $this->calculadora = new CalculadoraRegistrosExecucao();
        $this->existentes = [
            registroRealizado('2026-01-01', '2026-01-10', 10.0, 'r1'),
            registroRealizado('2026-01-11', '2026-01-20', 20.0, 'r2'),
        ];
    });

    test('retorna null quando não há registro anterior', function () {
        expect($this->calculadora->acumuladoAnterior(registroRealizado('2026-01-01', '2026-01-05', 1.0), []))->toBeNull();
    });

    test('soma apenas os registros que terminam até o fim do período informado', function () {
        $novo = registroRealizado('2026-01-11', '2026-01-15', 1.0);

        expect($this->calculadora->acumuladoAnterior($novo, $this->existentes))->toBe(10.0);
    });

    test('ignora o próprio registro quando ele tem id', function () {
        $editado = registroRealizado('2026-01-11', '2026-01-20', 1.0, 'r2');

        expect($this->calculadora->acumuladoAnterior($editado, $this->existentes))->toBe(10.0);
    });
});

describe('CalculadoraRegistrosExecucao - recortes e acumulados', function () {
    beforeEach(function () {
        $this->calculadora = new CalculadoraRegistrosExecucao();
        $this->recalculados = $this->calculadora->recalcular([
            registroRealizado('2026-01-01', '2026-01-31', 4, 'r1'),
            registroRealizado('2026-02-01', '2026-02-28', 2),
            registroRealizado('2026-03-01', '2026-03-31', 4, 'r3'),
        ]);
    });

    test('recorteDe localiza o registro novo pelo id null', function () {
        expect($this->calculadora->recorteDe($this->recalculados, null)['acumulado'])->toBe(6.0);
    });

    test('recorteDe localiza um registro existente pelo id', function () {
        expect($this->calculadora->recorteDe($this->recalculados, 'r3')['acumulado'])->toBe(10.0);
    });

    test('recorteDe rejeita id ausente da cadeia', function () {
        $this->calculadora->recorteDe($this->recalculados, 'inexistente');
    })->throws(ValidateException::class);

    test('acumuladosPersistidos ignora o registro novo e o id informado', function () {
        expect($this->calculadora->acumuladosPersistidos($this->recalculados, 'r1'))->toBe(['r3' => '10']);
    });

    test('acumuladoFinal é o acumulado do último registro', function () {
        expect($this->calculadora->acumuladoFinal($this->recalculados))->toBe(10.0);
    });

    test('acumuladoFinal sem registros é 0', function () {
        expect($this->calculadora->acumuladoFinal([]))->toBe(0.0);
    });
});
