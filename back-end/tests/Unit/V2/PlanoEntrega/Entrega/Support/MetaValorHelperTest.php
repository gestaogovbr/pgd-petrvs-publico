<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\Support;

use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;
use Tests\TestCase;

uses(TestCase::class);

describe('MetaValorHelper::valorAbsoluto', function () {
    test('lê a chave conforme o tipo_indicador', function () {
        expect(MetaValorHelper::valorAbsoluto(['quantitativo' => 30], 'QUANTIDADE'))->toBe(30.0)
            ->and(MetaValorHelper::valorAbsoluto(['porcentagem' => 80], 'PORCENTAGEM'))->toBe(80.0)
            ->and(MetaValorHelper::valorAbsoluto(['valor' => 12.5], 'VALOR'))->toBe(12.5);
    });

    test('tipo nulo/desconhecido usa quantitativo (padrão v2)', function () {
        expect(MetaValorHelper::valorAbsoluto(['quantitativo' => 5], null))->toBe(5.0)
            ->and(MetaValorHelper::valorAbsoluto(['quantitativo' => 5], 'OUTRO'))->toBe(5.0);
    });

    test('retorna 0 quando dados nulos ou chave ausente', function () {
        expect(MetaValorHelper::valorAbsoluto(null, 'QUANTIDADE'))->toBe(0.0)
            ->and(MetaValorHelper::valorAbsoluto(['porcentagem' => 80], 'QUANTIDADE'))->toBe(0.0);
    });
});

describe('MetaValorHelper::chaveValor', function () {
    test('mapeia o tipo_indicador para a chave do JSON', function () {
        expect(MetaValorHelper::chaveValor('QUANTIDADE'))->toBe('quantitativo')
            ->and(MetaValorHelper::chaveValor('PORCENTAGEM'))->toBe('porcentagem')
            ->and(MetaValorHelper::chaveValor('VALOR'))->toBe('valor')
            ->and(MetaValorHelper::chaveValor(null))->toBe('quantitativo');
    });
});
