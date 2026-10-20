<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\Validators;

use Illuminate\Http\Request;

class PlanoEntregaContribuicaoRequestValidator
{
    /**
     * RN12/RN14: cada célula aceita apenas percentual numérico não-negativo
     * (pode ultrapassar 100). A matriz pode vir vazia (RN08/limpeza total).
     *
     * @return array<string, mixed>
     */
    public static function salvar(Request $request): array
    {
        return $request->validate([
            'contribuicoes' => ['present', 'array'],
            'contribuicoes.*.plano_entrega_entrega_id' => ['required', 'uuid'],
            'contribuicoes.*.usuario_id' => ['required', 'uuid'],
            'contribuicoes.*.percentual' => ['required', 'numeric', 'gte:0'],
        ], [
            'contribuicoes.present' => 'As contribuições devem ser informadas.',
            'contribuicoes.array' => 'As contribuições devem ser uma lista.',
            'contribuicoes.*.plano_entrega_entrega_id.required' => 'A entrega da contribuição é obrigatória.',
            'contribuicoes.*.plano_entrega_entrega_id.uuid' => 'A entrega da contribuição é inválida.',
            'contribuicoes.*.usuario_id.required' => 'O participante da contribuição é obrigatório.',
            'contribuicoes.*.usuario_id.uuid' => 'O participante da contribuição é inválido.',
            'contribuicoes.*.percentual.required' => 'O percentual da contribuição é obrigatório.',
            'contribuicoes.*.percentual.numeric' => 'O percentual da contribuição deve ser um número.',
            'contribuicoes.*.percentual.gte' => 'O percentual da contribuição não pode ser negativo.',
        ]);
    }
}
