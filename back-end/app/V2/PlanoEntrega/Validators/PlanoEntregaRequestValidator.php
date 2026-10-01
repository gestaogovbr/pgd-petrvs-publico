<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlanoEntregaRequestValidator
{
    public static function store(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:256'],
            'unidade_id' => ['required', 'uuid'],
            'programa_id' => ['required', 'uuid'],
            'data_inicio' => ['required', 'date'],
            'data_fim' => ['required', 'date', 'after_or_equal:data_inicio'],
            'planejamento_id' => ['nullable', 'uuid'],
            'cadeia_valor_id' => ['nullable', 'uuid'],
            // #2498 RN81-90: id do PE de origem quando a criação for uma clonagem.
            'clone_de' => ['nullable', 'uuid'],
        ], [
            'nome.required' => 'O nome do plano de entregas é obrigatório.',
            'nome.max' => 'O nome do plano de entregas não pode exceder 256 caracteres.',
            'unidade_id.required' => 'A unidade executora é obrigatória.',
            'unidade_id.uuid' => 'O valor informado para a unidade executora é inválido.',
            'programa_id.required' => 'O regramento é obrigatório.',
            'programa_id.uuid' => 'O valor informado para o regramento é inválido.',
            'data_inicio.required' => 'A data de início é obrigatória.',
            'data_fim.required' => 'A data de fim é obrigatória.',
            'data_fim.after_or_equal' => 'A data de fim deve ser igual ou posterior à data de início.',
        ]);
    }

    public static function update(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:256'],
            // Reversível: unidade e regramento editáveis (ver PlanoEntregaUpdateDTO).
            'unidade_id' => ['required', 'uuid'],
            'programa_id' => ['required', 'uuid'],
            'data_inicio' => ['required', 'date'],
            'data_fim' => ['required', 'date', 'after_or_equal:data_inicio'],
            'planejamento_id' => ['nullable', 'uuid'],
            'cadeia_valor_id' => ['nullable', 'uuid'],
        ], [
            'nome.required' => 'O nome do plano de entregas é obrigatório.',
            'nome.max' => 'O nome do plano de entregas não pode exceder 256 caracteres.',
            'unidade_id.required' => 'A unidade executora é obrigatória.',
            'unidade_id.uuid' => 'O valor informado para a unidade executora é inválido.',
            'programa_id.required' => 'O regramento é obrigatório.',
            'programa_id.uuid' => 'O valor informado para o regramento é inválido.',
            'data_inicio.required' => 'A data de início é obrigatória.',
            'data_fim.required' => 'A data de fim é obrigatória.',
            'data_fim.after_or_equal' => 'A data de fim deve ser igual ou posterior à data de início.',
        ]);
    }

    public static function buscarPorUnidade(Request $request): array
    {
        return $request->validate([
            'unidade_id' => ['required', 'uuid'],
            'data_inicio' => ['sometimes', 'date'],
            'data_fim' => ['sometimes', 'date'],
        ], [
            'unidade_id.required' => 'O id da unidade é obrigatório.',
            'unidade_id.uuid' => 'O valor informado para a unidade é inválido.',
        ]);
    }

    public static function buscarEntregasPorPlano(string $planoEntregaId): string
    {
        Validator::make(
            ['plano_entrega_id' => $planoEntregaId],
            ['plano_entrega_id' => ['required', 'uuid']],
            [
                'plano_entrega_id.required' => 'O id do plano de entrega é obrigatório.',
                'plano_entrega_id.uuid'     => 'O valor informado para o plano de entrega é inválido.',
            ]
        )->validate();

        return $planoEntregaId;
    }
}
