<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etapa\Validators;

use Illuminate\Http\Request;

/**
 * #2431 RN42-44: validação de input da sincronização das Etapas da Entrega.
 */
class EtapaRequestValidator
{
    /** @return array<string, mixed> */
    public static function sincronizar(Request $request): array
    {
        return $request->validate([
            'etapas' => ['present', 'array'],
            'etapas.*.id' => ['nullable', 'string', 'max:64'],
            'etapas.*.texto' => ['required', 'string', 'max:150'],
            'etapas.*.checked' => ['sometimes', 'boolean'],
        ], [
            'etapas.present' => 'A lista de etapas é obrigatória.',
            'etapas.array' => 'A lista de etapas deve ser um arranjo.',
            'etapas.*.texto.required' => 'Cada etapa deve possuir uma descrição.',
            'etapas.*.texto.max' => 'A descrição da etapa não pode exceder 150 caracteres.',
            'etapas.*.checked.boolean' => 'O estado de conclusão da etapa é inválido.',
        ]);
    }
}
