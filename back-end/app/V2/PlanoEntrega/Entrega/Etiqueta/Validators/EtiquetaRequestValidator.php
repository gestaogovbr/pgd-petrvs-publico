<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etiqueta\Validators;

use Illuminate\Http\Request;

/**
 * #2431 RN41: validação de input da sincronização de etiquetas da Entrega.
 */
class EtiquetaRequestValidator
{
    /** @return array<string, mixed> */
    public static function sincronizar(Request $request): array
    {
        return $request->validate([
            'etiquetas' => ['present', 'array'],
            'etiquetas.*.key' => ['required', 'string', 'max:64'],
            'etiquetas.*.value' => ['required', 'string', 'max:150'],
            'etiquetas.*.color' => ['nullable', 'string', 'max:32'],
            'etiquetas.*.icon' => ['nullable', 'string', 'max:100'],
        ], [
            'etiquetas.present' => 'A lista de etiquetas é obrigatória.',
            'etiquetas.array' => 'A lista de etiquetas deve ser um arranjo.',
            'etiquetas.*.key.required' => 'Cada etiqueta deve possuir uma chave.',
            'etiquetas.*.value.required' => 'Cada etiqueta deve possuir um texto.',
            'etiquetas.*.value.max' => 'O texto da etiqueta não pode exceder 150 caracteres.',
        ]);
    }
}
