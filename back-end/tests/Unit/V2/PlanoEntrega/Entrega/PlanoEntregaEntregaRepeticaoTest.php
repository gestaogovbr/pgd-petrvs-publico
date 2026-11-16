<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\RepeticaoUnidade;
use App\Exceptions\ValidateException;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Testes das regras de Repetição da Meta.
 *
 * RN36-43: cálculo/validação dos períodos de repetição.
 * (RN35-A — apresentação da data da última repetição — é tratada no front-end.)
 *
 * Regra de conversão (RN36): DIA=1, SEMANA=7, MES=30 dias.
 * RN37: cada período inclui data inicial e final.
 */

describe('RN36-43 - Validação dos períodos de Repetição da Meta', function () {

    // Configuração válida: 6 repetições mensais em 180 dias inclusivos.
    // RN36: MES = 30 dias; RN37: contagem inclusiva → 01/01 a 29/06/2026 = 180 dias.
    test('config válida - 01/01/2026 a 29/06/2026 com 1+MES (180 dias) é VÁLIDO', function () {
        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            repeticaoAtiva: true,
            repeticaoValor: 1,
            repeticaoUnidade: RepeticaoUnidade::MES,
            dataInicio: '2026-01-01',
            dataFim: '2026-06-29',
        );

        expect(true)->toBeTrue();
    });

    // RN43: 01/01/2026 a 30/06/2026, 4+MES → INVÁLIDO (período residual).
    test('RN43 - 01/01/2026 a 30/06/2026 com 4+MES é INVÁLIDO', function () {
        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            repeticaoAtiva: true,
            repeticaoValor: 4,
            repeticaoUnidade: RepeticaoUnidade::MES,
            dataInicio: '2026-01-01',
            dataFim: '2026-06-30',
        );
    })->throws(
        ValidateException::class,
        'A última repetição da meta deve ter como limite a data prevista para o fim da Entrega.'
    );

    test('RN40/RN41 - período único que excede o fim é INVÁLIDO', function () {
        // 2 meses = 60 dias por período; entrega de 30 dias → período incompleto
        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            repeticaoAtiva: true,
            repeticaoValor: 2,
            repeticaoUnidade: RepeticaoUnidade::MES,
            dataInicio: '2026-01-01',
            dataFim: '2026-01-30',
        );
    })->throws(ValidateException::class);

    test('RN36/RN37 - DIA: 10 dias inclusivos com 5+DIA é VÁLIDO', function () {
        // 01 a 10 = 10 dias (inclusivo) / 5 = 2 períodos exatos
        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            repeticaoAtiva: true,
            repeticaoValor: 5,
            repeticaoUnidade: RepeticaoUnidade::DIA,
            dataInicio: '2026-01-01',
            dataFim: '2026-01-10',
        );

        expect(true)->toBeTrue();
    });

    test('RN36/RN37 - SEMANA: 28 dias inclusivos com 2+SEMANA é VÁLIDO', function () {
        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            repeticaoAtiva: true,
            repeticaoValor: 2,
            repeticaoUnidade: RepeticaoUnidade::SEMANA,
            dataInicio: '2026-01-01',
            dataFim: '2026-01-28',
        );

        expect(true)->toBeTrue();
    });
});

