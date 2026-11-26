<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Enums\TipoMeta;
use App\Rules\AfterOrEqualField;
use App\Rules\MetaValorRule;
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

    /** @return array<string, mixed> */
    public static function elegiveisPontoFocal(Request $request): array
    {
        return $request->validate([
            'size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'filters' => ['sometimes', 'array'],
            'filters.termo' => ['sometimes', 'nullable', 'string'],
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

    /**
     * Regras do cadastro da Entrega. Públicas para reuso na validação de
     * integridade dos dados já persistidos (ex.: envio para homologação).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'descricao' => ['required', 'string', 'max:200'],
            'descricao_entrega' => ['required', 'string', 'max:500'],
            'data_inicio' => ['required', 'date'],
            'data_fim' => ['required', 'date', new AfterOrEqualField('data_inicio', 'A data de fim previsto deve ser igual ou posterior à data de início previsto.')],
            'tipo_meta' => ['required', 'string', Rule::in(array_column(TipoMeta::cases(), 'value'))],
            'meta_valor' => ['required', 'numeric', 'gt:0', new MetaValorRule()],
            'descricao_meta' => ['nullable', 'string', 'max:500'],
            'demandante_id' => ['required', 'uuid'],
            'destinatario' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'descricao.required' => 'O nome da entrega é obrigatório.',
            'descricao.max' => 'O nome da entrega não pode exceder 200 caracteres.',
            'descricao_entrega.required' => 'A descrição da entrega é obrigatória.',
            'descricao_entrega.max' => 'A descrição da entrega não pode exceder 500 caracteres.',
            'data_inicio.required' => 'A data de início previsto é obrigatória.',
            'data_fim.required' => 'A data de fim previsto é obrigatória.',
            'tipo_meta.required' => 'O tipo de meta é obrigatório.',
            'tipo_meta.in' => 'O tipo de meta deve ser Quantidade ou Percentual.',
            'meta_valor.required' => 'O valor da meta é obrigatório.',
            'meta_valor.numeric' => 'O valor da meta deve ser um número.',
            'meta_valor.gt' => 'O valor da meta deve ser positivo.',
            'meta_valor.decimal' => 'O valor da meta deve ter no máximo uma casa decimal.',
            'descricao_meta.max' => 'A descrição da meta não pode exceder 500 caracteres.',
            'demandante_id.required' => 'O demandante é obrigatório.',
            'demandante_id.uuid' => 'O valor informado para o demandante é inválido.',
            'destinatario.required' => 'O destinatário é obrigatório.',
            'destinatario.max' => 'O destinatário não pode exceder 100 caracteres.',
        ];
    }
}
