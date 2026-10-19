<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao\Validators;

use Illuminate\Http\Request;

class PlanoEntregaAvaliacaoRequestValidator
{
    /** @return array<string, mixed> */
    public static function store(Request $request): array
    {
        return $request->validate([
            'tipo_avaliacao_nota_id' => ['required', 'uuid'],
            'justificativa' => ['nullable', 'string', 'max:500'],
        ], [
            'tipo_avaliacao_nota_id.required' => 'A nota de avaliação é obrigatória.',
            'tipo_avaliacao_nota_id.uuid' => 'O valor informado para a nota de avaliação é inválido.',
            'justificativa.max' => 'A justificativa não pode exceder 500 caracteres.',
        ]);
    }

    /**
     * #2498 RN66: o cancelamento da avaliação exige justificativa.
     *
     * @return array<string, mixed>
     */
    public static function cancelar(Request $request): array
    {
        return $request->validate([
            'justificativa' => ['required', 'string', 'max:500'],
        ], [
            'justificativa.required' => 'A justificativa é obrigatória para cancelar a avaliação.',
            'justificativa.max' => 'A justificativa não pode exceder 500 caracteres.',
        ]);
    }
}
