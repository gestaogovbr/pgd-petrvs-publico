<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\Validators;

use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * #2495: validação de input da navegação e da sincronização de vínculos.
 */
class VinculoRequestValidator
{
    /** @return array<string, mixed> */
    public static function navegacao(Request $request): array
    {
        return $request->validate([
            'tipo' => ['required', 'string', Rule::in(TipoVinculo::values())],
            'planejamento_id' => ['nullable', 'uuid'],
            'parent_id' => ['nullable', 'uuid'],
            'unidade_id' => ['nullable', 'uuid'],
            'plano_entrega_selecionado_id' => ['nullable', 'uuid'],
        ], [
            'tipo.required' => 'O tipo de vínculo é obrigatório.',
            'tipo.in' => 'O tipo de vínculo informado é inválido.',
            'planejamento_id.uuid' => 'O identificador do Planejamento é inválido.',
            'parent_id.uuid' => 'O identificador do elemento é inválido.',
            'unidade_id.uuid' => 'O identificador da Unidade é inválido.',
            'plano_entrega_selecionado_id.uuid' => 'O identificador do Plano de Entregas é inválido.',
        ]);
    }

    /**
     * #2495 RN10/RN11: estado final desejado da seção (lista de ids de elementos).
     *
     * @return array<string, mixed>
     */
    public static function sincronizar(Request $request): array
    {
        return $request->validate([
            'ids' => ['present', 'array'],
            'ids.*' => ['uuid', 'distinct'],
        ], [
            'ids.present' => 'A lista de vínculos é obrigatória.',
            'ids.array' => 'A lista de vínculos deve ser um arranjo.',
            'ids.*.uuid' => 'Há um identificador de vínculo inválido na lista.',
            'ids.*.distinct' => 'Não é permitido repetir vínculos na lista.',
        ]);
    }
}
