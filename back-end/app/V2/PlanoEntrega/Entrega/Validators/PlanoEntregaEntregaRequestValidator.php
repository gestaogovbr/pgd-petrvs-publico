<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Enums\RepeticaoUnidade;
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
            'iniciar_automaticamente' => ['sometimes', 'boolean'],
            'tipo_meta' => ['required', 'string', Rule::in(array_column(TipoMeta::cases(), 'value'))],
            'meta_valor' => ['required', 'numeric', 'gt:0', new MetaValorRule()],
            'progresso_inicio' => ['required', 'numeric', 'gte:0', 'decimal:0,1'],
            'descricao_meta' => ['required', 'string', 'max:200'],
            'repeticao_ativa' => ['sometimes', 'boolean'],
            'repeticao_valor' => ['required_if:repeticao_ativa,true', 'nullable', 'integer', 'min:1'],
            'repeticao_unidade' => ['required_if:repeticao_ativa,true', 'nullable', 'string', Rule::in(array_column(RepeticaoUnidade::cases(), 'value'))],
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
            'progresso_inicio.required' => 'O progresso ao início deste plano é obrigatório.',
            'progresso_inicio.numeric' => 'O progresso ao início deste plano deve ser um número.',
            'progresso_inicio.gte' => 'O progresso ao início deste plano não pode ser negativo.',
            'progresso_inicio.decimal' => 'O progresso ao início deste plano deve ter no máximo uma casa decimal.',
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
