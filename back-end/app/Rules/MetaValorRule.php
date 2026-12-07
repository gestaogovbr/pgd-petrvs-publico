<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Valida o valor da meta da Entrega conforme o tipo de meta (RN24):
 *
 * - PORCENTAGEM: maior que 0 e menor que 1000, com no máximo 2 casas decimais.
 * - QUANTIDADE: até 999999, com no máximo 2 casas decimais.
 *
 * O tipo de meta é lido do campo irmão `tipo_meta` nos dados em validação.
 */
class MetaValorRule implements ValidationRule, DataAwareRule
{
    /** Máximo de casas decimais aceito para a meta (ambos os tipos). */
    private const CASAS_DECIMAIS = 2;

    /** Limite superior (exclusivo) da meta percentual. */
    private const MAXIMO_PERCENTUAL = 1000;

    /** Limite superior (inclusivo) da meta quantitativa. */
    private const MAXIMO_QUANTITATIVO = 999999;

    /** @var array<string, mixed> */
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $tipoMeta = Arr::get($this->data, 'tipo_meta');

        if ($tipoMeta === 'PORCENTAGEM') {
            $this->validarPercentual($value, $fail);

            return;
        }

        $this->validarQuantitativo($value, $fail);
    }

    /** @param Closure(string): void $fail */
    private function validarPercentual(mixed $value, Closure $fail): void
    {
        $valor = (float) $value;

        if ($valor <= 0 || $valor >= self::MAXIMO_PERCENTUAL) {
            $fail('Quando a meta é percentual, o valor deve ser maior que 0 e menor que 1000.');

            return;
        }

        if (!$this->temCasasDecimaisValidas($valor)) {
            $fail('Quando a meta é percentual, o valor deve ter no máximo 2 casas decimais.');
        }
    }

    /** @param Closure(string): void $fail */
    private function validarQuantitativo(mixed $value, Closure $fail): void
    {
        $valor = (float) $value;

        if ($valor > self::MAXIMO_QUANTITATIVO) {
            $fail('Quando a meta é quantitativa, o valor deve ser de até 999999.');

            return;
        }

        if (!$this->temCasasDecimaisValidas($valor)) {
            $fail('Quando a meta é quantitativa, o valor deve ter no máximo 2 casas decimais.');
        }
    }

    /**
     * Aceita valores com até 2 casas decimais, comparando a escala do número
     * sem depender de parse de string.
     */
    private function temCasasDecimaisValidas(float $valor): bool
    {
        $escala = self::CASAS_DECIMAIS;
        $arredondado = round($valor, $escala);

        return abs($valor - $arredondado) < PHP_FLOAT_EPSILON * max(1, abs($valor));
    }
}
