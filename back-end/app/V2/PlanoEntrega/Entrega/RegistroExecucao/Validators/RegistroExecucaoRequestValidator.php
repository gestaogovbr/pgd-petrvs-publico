<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegraValorRegistroExecucao;
use Illuminate\Http\Request;

/**
 * Formato do input HTTP; a regra "realizado OU acumulado" fica no RegistroExecucaoValorValidator.
 */
class RegistroExecucaoRequestValidator
{
    /** @return array<string, mixed> */
    public static function store(Request $request): array
    {
        return $request->validate([
            'periodo_inicio' => ['required', 'date', 'before_or_equal:periodo_fim'],
            'periodo_fim' => ['required', 'date'],
            'realizado_periodo' => ['nullable', 'numeric', 'min:0'],
            'acumulado' => ['nullable', 'numeric', 'min:0'],
            'detalhamento' => ['nullable', 'string', 'max:' . RegraValorRegistroExecucao::DETALHAMENTO_MAX_CARACTERES],
        ], self::messages());
    }

    /** @return array<string, mixed> */
    public static function update(Request $request): array
    {
        return $request->validate([
            'periodo_inicio' => ['required', 'date', 'before_or_equal:periodo_fim'],
            'periodo_fim' => ['required', 'date'],
            'realizado_periodo' => ['nullable', 'numeric', 'min:0'],
            'acumulado' => ['nullable', 'numeric', 'min:0'],
            'detalhamento' => ['nullable', 'string', 'max:' . RegraValorRegistroExecucao::DETALHAMENTO_MAX_CARACTERES],
        ], self::messages());
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'periodo_inicio.required' => 'A data de início do período é obrigatória.',
            'periodo_inicio.date' => 'A data de início do período é inválida.',
            'periodo_inicio.before_or_equal' => 'A data de início do período não pode ser posterior à data de fim.',
            'periodo_fim.required' => 'A data de fim do período é obrigatória.',
            'periodo_fim.date' => 'A data de fim do período é inválida.',
            'realizado_periodo.numeric' => 'O realizado do período deve ser numérico.',
            'realizado_periodo.min' => 'O valor inserido não pode ser negativo.',
            'acumulado.numeric' => 'O acumulado deve ser numérico.',
            'acumulado.min' => 'O valor inserido não pode ser negativo.',
            'detalhamento.max' => sprintf(
                'O Detalhamento da Execução não pode exceder %s caracteres.',
                number_format(RegraValorRegistroExecucao::DETALHAMENTO_MAX_CARACTERES, 0, ',', '.'),
            ),
        ];
    }
}
