<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use Illuminate\Http\Request;

/**
 * Validação de input HTTP dos Registros de Execução.
 *
 * RN19: Valor Atingido ≥ 0, sem negativos, até uma casa decimal.
 * RN21: "Registro referente a..." é do tipo data.
 * RN30: Detalhamento em texto simples, até 1.000 caracteres.
 */
class RegistroExecucaoRequestValidator
{
    /** @return array<string, mixed> */
    public static function store(Request $request): array
    {
        return $request->validate([
            'valor_atingido' => ['required', 'numeric', 'min:0', 'regex:/^\d+(\.\d)?$/'],
            'data_referencia' => ['required', 'date'],
            'detalhamento' => ['nullable', 'string', 'max:1000'],
        ], self::messages());
    }

    /** @return array<string, mixed> */
    public static function update(Request $request): array
    {
        return $request->validate([
            'valor_atingido' => ['present', 'nullable', 'numeric', 'min:0', 'regex:/^\d+(\.\d)?$/'],
            'detalhamento' => ['present', 'nullable', 'string', 'max:1000'],
        ], self::messages());
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'valor_atingido.required' => 'O Valor Atingido é obrigatório.',
            'valor_atingido.numeric' => 'O Valor Atingido deve ser numérico.',
            'valor_atingido.min' => 'O Valor Atingido não pode ser negativo.',
            'valor_atingido.regex' => 'O Valor Atingido deve ter no máximo uma casa decimal.',
            'data_referencia.required' => 'A data do registro é obrigatória.',
            'data_referencia.date' => 'A data do registro é inválida.',
            'detalhamento.max' => 'O Detalhamento da Execução não pode exceder 1.000 caracteres.',
        ];
    }
}
