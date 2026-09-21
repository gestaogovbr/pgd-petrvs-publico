<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Enums\RepeticaoUnidade;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanoEntregaEntregaRequestValidator
{
    public static function store(Request $request): array
    {
        return $request->validate(self::rules(), self::messages());
    }

    public static function update(Request $request): array
    {
        return $request->validate(self::rules(), self::messages());
    }

    /** @return array<string, mixed> */
    public static function pontoFocal(Request $request): array
    {
        return $request->validate([
            'ponto_focal_id' => ['present', 'nullable', 'uuid'],
        ], [
            'ponto_focal_id.uuid' => 'O valor informado para o Ponto Focal é inválido.',
        ]);
    }

    /** #2499 RN48: a ação Pausar exige justificativa. @return array<string, mixed> */
    public static function pausar(Request $request): array
    {
        return $request->validate([
            'justificativa' => ['required', 'string', 'max:500'],
        ], [
            'justificativa.required' => 'A justificativa é obrigatória para pausar a Entrega.',
            'justificativa.max' => 'A justificativa não pode exceder 500 caracteres.',
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    private static function rules(): array
    {
        return [
            'descricao_entrega' => ['required', 'string', 'max:200'],
            'descricao' => ['required', 'string', 'max:500'],
            'data_inicio' => ['required', 'date'],
            'data_fim' => ['required', 'date', 'after_or_equal:data_inicio'],
            'iniciar_automaticamente' => ['sometimes', 'boolean'],
            'meta_valor' => ['required', 'numeric', 'gt:0', 'regex:/^\d+(\.\d{1})?$/'],
            'descricao_meta' => ['required', 'string', 'max:200'],
            'repeticao_ativa' => ['sometimes', 'boolean'],
            'repeticao_valor' => ['required_if:repeticao_ativa,true', 'nullable', 'integer', 'min:1'],
            'repeticao_unidade' => ['required_if:repeticao_ativa,true', 'nullable', 'string', Rule::in(array_column(RepeticaoUnidade::cases(), 'value'))],
            'demandante_id' => ['required', 'uuid'],
            'destinatario' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'descricao_entrega.required' => 'O nome da entrega é obrigatório.',
            'descricao_entrega.max' => 'O nome da entrega não pode exceder 200 caracteres.',
            'descricao.required' => 'A descrição da entrega é obrigatória.',
            'descricao.max' => 'A descrição da entrega não pode exceder 500 caracteres.',
            'data_inicio.required' => 'A data de início previsto é obrigatória.',
            'data_fim.required' => 'A data de fim previsto é obrigatória.',
            'data_fim.after_or_equal' => 'A data de fim previsto deve ser igual ou posterior à data de início previsto.',
            'meta_valor.required' => 'O valor da meta é obrigatório.',
            'meta_valor.numeric' => 'O valor da meta deve ser numérico.',
            'meta_valor.gt' => 'O valor da meta deve ser positivo.',
            'meta_valor.regex' => 'O valor da meta deve ter no máximo uma casa decimal.',
            'descricao_meta.required' => 'A descrição da meta é obrigatória.',
            'descricao_meta.max' => 'A descrição da meta não pode exceder 200 caracteres.',
            'repeticao_valor.required_if' => 'O valor da repetição é obrigatório quando a repetição está ativa.',
            'repeticao_valor.integer' => 'O valor da repetição deve ser um número inteiro.',
            'repeticao_valor.min' => 'O valor da repetição deve ser no mínimo 1.',
            'repeticao_unidade.required_if' => 'A unidade de repetição é obrigatória quando a repetição está ativa.',
            'repeticao_unidade.in' => 'A unidade de repetição deve ser DIA, SEMANA ou MES.',
            'demandante_id.required' => 'O demandante é obrigatório.',
            'demandante_id.uuid' => 'O valor informado para o demandante é inválido.',
            'destinatario.required' => 'O destinatário é obrigatório.',
            'destinatario.max' => 'O destinatário não pode exceder 100 caracteres.',
        ];
    }
}
