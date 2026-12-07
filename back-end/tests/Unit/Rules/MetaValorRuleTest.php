<?php

declare(strict_types=1);

use App\Rules\MetaValorRule;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

/**
 * #2495 RN24: validação do valor da meta da Entrega conforme o tipo.
 * PORCENTAGEM → maior que 0 e menor que 1000, com no máximo 2 casas decimais;
 * QUANTIDADE → até 999999.
 */
function metaRuleDados(string $tipoMeta, mixed $valor): array
{
    return ['tipo_meta' => $tipoMeta, 'meta_valor' => $valor];
}

function metaRuleFalha(array $dados): array
{
    return Validator::make($dados, ['meta_valor' => ['required', 'numeric', 'gt:0', new MetaValorRule()]])
        ->messages()
        ->get('meta_valor') ?? [];
}

describe('MetaValorRule — meta percentual', function () {
    it('aceita valores maiores que 0 e menores que 1000, com até 2 casas decimais', function () {
        foreach ([0.01, 0.5, 20, 20.55, 999.99] as $valor) {
            expect(metaRuleFalha(metaRuleDados('PORCENTAGEM', $valor)))->toBeEmpty();
        }
    });

    it('rejeita valores maiores ou iguais a 1000', function () {
        foreach ([1000, 1000.01, 2500.55] as $valor) {
            expect(metaRuleFalha(metaRuleDados('PORCENTAGEM', $valor)))->toContain('Quando a meta é percentual, o valor deve ser maior que 0 e menor que 1000.');
        }
    });

    it('rejeita valores menores ou iguais a 0', function () {
        foreach ([0, 0.00, -5] as $valor) {
            expect(metaRuleFalha(metaRuleDados('PORCENTAGEM', $valor)))->toContain('Quando a meta é percentual, o valor deve ser maior que 0 e menor que 1000.');
        }
    });

    it('rejeita valores com mais de 2 casas decimais', function () {
        foreach ([20.555, 0.001, 999.999] as $valor) {
            expect(metaRuleFalha(metaRuleDados('PORCENTAGEM', $valor)))->toContain('Quando a meta é percentual, o valor deve ter no máximo 2 casas decimais.');
        }
    });
});

describe('MetaValorRule — meta quantitativa', function () {
    it('aceita valores de até 999999, com até 2 casas decimais', function () {
        foreach ([1, 20, 999999, 1500.5, 999.99] as $valor) {
            expect(metaRuleFalha(metaRuleDados('QUANTIDADE', $valor)))->toBeEmpty();
        }
    });

    it('rejeita valores acima de 999999', function () {
        foreach ([999999.01, 1000000, 2500000] as $valor) {
            expect(metaRuleFalha(metaRuleDados('QUANTIDADE', $valor)))->toContain('Quando a meta é quantitativa, o valor deve ser de até 999999.');
        }
    });

    it('rejeita valores com mais de 2 casas decimais', function () {
        foreach ([1500.555, 20.001] as $valor) {
            expect(metaRuleFalha(metaRuleDados('QUANTIDADE', $valor)))->toContain('Quando a meta é quantitativa, o valor deve ter no máximo 2 casas decimais.');
        }
    });
});

describe('MetaValorRule — leitura do tipo', function () {
    it('usa o campo irmão tipo_meta dos dados em validação', function () {
        // Mesmo valor, tipos diferentes → resultados diferentes.
        expect(metaRuleFalha(metaRuleDados('PORCENTAGEM', 1500)))->not->toBeEmpty()
            ->and(metaRuleFalha(metaRuleDados('QUANTIDADE', 1500)))->toBeEmpty();
    });
});
